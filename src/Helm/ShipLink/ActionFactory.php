<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Lib\GameClock;
use Helm\Logging\Diagnostics;
use Helm\Core\ErrorCode;
use Psr\Log\LoggerInterface;
use Helm\Database\Contracts\Transactions;
use Helm\Database\LockUnavailableException;
use Helm\Database\QueryFailure;
use Helm\Database\WriteFailure;
use Helm\Navigation\EdgeReadFailure;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Exceptions\HelmException;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\ShipLink\Broadcasting\ShipActionUpdated;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ActionValidator;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Models\ShipState;
use Helm\lucatume\DI52\Container;
use Throwable;

/**
 * Creates and schedules ship actions.
 *
 * Entry point for dispatching new actions. Uses Validator to check preconditions,
 * Handler to set up the action (calculate values, set deferred_until).
 */
final class ActionFactory
{
    public function __construct(
        private readonly GameClock $gameClock,
        private readonly Container $container,
        private readonly ActionRepository $actionRepository,
        private readonly ShipStateRepository $stateRepository,
        private readonly InventoryRepository $inventoryRepository,
        private readonly ShipFactory $shipFactory,
        private readonly EventDispatcher $events,
        private readonly LoggerInterface $logger,
        private readonly Diagnostics $diagnostics,
        private readonly Transactions $transactions,
    ) {
    }

    /**
     * Create and schedule an action.
     *
     * @param array<string, mixed> $params
     * @throws ActionException If creation fails
     */
    public function create(int $shipPostId, ActionType $type, array $params): Action
    {
        // Get validator and handler classes
        $validatorClass = $type->getValidatorClass();
        $handlerClass = $type->getHandlerClass();

        if ($validatorClass === null || $handlerClass === null) {
            throw new ActionException(
                ErrorCode::ActionNoHandler,
                __('This action type is not available', 'helm')
            );
        }

        // Build action model
        $action = new Action([
            'ship_post_id' => $shipPostId,
            'type' => $type,
            'params' => $params,
        ]);

        // Resolve lifecycle services; validation and charging happen under the ship lock.
        /** @var ActionValidator $validator */
        $validator = $this->container->get($validatorClass);

        // Handle (sets status, deferred_until, result)
        /** @var ActionHandler $handler */
        $handler = $this->container->get($handlerClass);

        $this->transactions->begin();

        try {
            // Lock the ship state row first - fails fast if another transaction has it
            try {
                $currentActionId = $this->stateRepository->lockForUpdate($shipPostId);
            } catch (LockUnavailableException $e) {
                $this->logger->debug('Operation {event} failed', [
                    'event' => 'action.lock_failed',
                    'ship_id' => $shipPostId,
                    'reason' => $e->getMessage(),
                ]);
                throw new ActionException(
                    ErrorCode::ActionInProgress,
                    __('Ship is busy with another action', 'helm')
                );
            }

            if ($currentActionId !== null) {
                throw new ActionException(
                    ErrorCode::ActionInProgress,
                    __('Ship is busy with another action', 'helm')
                );
            }

            // Build from the locked state so quotes and charges use the same snapshot.
            // Busy submissions must not mutate a memory-backed ship before rejection.
            $ship = $this->shipFactory->build($shipPostId);
            $action->created_at = $ship->now();
            $validator->validate($action, $ship);
            $initialPower = $this->diagnostics->initialPower($ship, $action);
            $handler->handle($action, $ship);

            // Slot is free and locked - safe to insert
            if (!$this->actionRepository->insert($action)) {
                throw new WriteFailure('Unable to insert ship action.');
            }

            $state = $ship->getState();
            $state->current_action_id = $action->id;
            if (!$this->stateRepository->update($state)) {
                throw new WriteFailure('Unable to assign ship action.');
            }

            // Deferred actions stay in DB - cron will pick them up when ready
            // Immediate actions are resolved inline
            if ($action->deferred_until === null) {
                $action = $this->resolveImmediate($action, $type, $ship);
            }

            $this->dispatchUpdates($action, $ship->getState());

            $this->transactions->commit();
            if ($this->diagnostics->enabled) {
                $this->diagnostics->record('action.started', [
                    'ship' => $ship,
                    'action' => $action,
                    'checkpoint_at' => $action->created_at,
                    'power_before_mj' => $initialPower,
                ]);
            }
            $this->logger->info('Action {action_id} queued for ship {ship_id}', [
                'event' => 'action.queued',
                'action_id' => $action->id,
                'ship_id' => $shipPostId,
                'action_type' => $type->value,
                'deferred_until' => $action->deferred_until?->format('c'),
            ]);

            return $action;
        } catch (Throwable $e) {
            $this->logger->warning('Operation {event} failed', [
                'event' => 'action.creation_failed',
                'action_id' => $action->id,
                'exception' => $e->getPrevious() ?? $e,
                'ship_id' => $shipPostId,
                'action_type' => $type->value,
                'reason' => $e->getMessage(),
            ]);
            // Rollback undoes everything: insert, current_action_id update, etc.
            // Ship is left in clean state as if action was never attempted.
            $this->transactions->rollback();
            if ($e instanceof HelmException && !$e instanceof ActionException) {
                throw new ActionException($e->errorCode, $e->getMessage(), $e->getPrevious());
            }
            if ($e instanceof EdgeReadFailure) {
                throw new ActionException(ErrorCode::NavigationEdgeReadFailed, __('Could not load your discovered routes.', 'helm'), $e);
            }
            if ($e instanceof WriteFailure) {
                throw new ActionException(ErrorCode::ActionInsertFailed, __('Ship link failed to save the order', 'helm'), $e);
            }
            if ($e instanceof QueryFailure) {
                throw new ActionException(ErrorCode::ShipReadFailed, __('Unable to load your ship. Try again later.', 'helm'), $e);
            }
            throw $e;
        }
    }

    /**
     * Resolve an immediate (non-deferred) action.
     *
     * Runs inside the create() transaction. On success, all changes commit together.
     * On failure, everything rolls back - as if the action was never attempted.
     */
    private function resolveImmediate(Action $action, ActionType $type, Ship $ship): Action
    {
        $resolverClass = $type->getResolverClass();
        if ($resolverClass === null) {
            throw new ActionException(
                ErrorCode::ActionNoResolver,
                __('This action type is not available', 'helm')
            );
        }

        $resolver = $this->container->get($resolverClass);
        $resolver->handle($action, $ship);

        $action->fulfill();
        if (!$this->actionRepository->update($action)) {
            throw new WriteFailure('Unable to save immediate action.');
        }

        $state = $ship->getState();
        $state->current_action_id = null;
        if (!$this->stateRepository->update($state)) {
            throw new WriteFailure('Unable to clear ship action.');
        }

        foreach ($ship->getLoadout()->dirtyComponents() as $component) {
            if (!$this->inventoryRepository->update($component)) {
                throw new WriteFailure('Unable to save fitted component.');
            }
        }

        return $action;
    }

    private function dispatchUpdates(Action $action, ShipState $state): void
    {
        $this->events->dispatch(new ShipActionUpdated($action, $this->gameClock->sample()));
        $this->events->dispatch(new ShipStateUpdated($state));
    }
}
