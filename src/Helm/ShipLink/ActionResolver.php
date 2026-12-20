<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Logging\Checkpoint;
use Helm\Logging\Diagnostics;
use Helm\Core\ErrorCode;
use Helm\Database\Contracts\Transactions;
use Helm\Database\LockUnavailableException;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\lucatume\DI52\Container;
use Helm\ShipLink\Broadcasting\ShipActionUpdated;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Models\ShipState;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Resolves scheduled ship actions.
 *
 * Called by the processor when a checkpoint is due.
 * Delegates to type-specific resolver classes for execution.
 */
final class ActionResolver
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
     * Resolve a scheduled action.
     *
     * @throws ActionException If resolution fails
     * @throws ClaimLostException If the claim has changed ownership
     * @throws LockUnavailableException If another operation holds a required lock
     */
    public function resolve(int $actionId, ?Action $claim = null): Action
    {
        $action = $claim ?? $this->actionRepository->find($actionId);
        if ($action === null) {
            throw new ActionException(ErrorCode::ActionNotFound, __('Action no longer exists', 'helm'));
        }

        // Handle based on current status
        if ($action->status->isFinalState()) {
            // Action is in a terminal state (fulfilled, failed, partial)
            throw new ActionException(ErrorCode::ActionNotReady, __('Action has already been processed', 'helm'));
        }

        if ($action->attempts >= Action::MAX_ATTEMPTS) {
            throw new ActionException(ErrorCode::ActionNotReady, __('Action cannot be retried', 'helm'));
        }

        // Get resolver class
        $resolverClass = $action->type->getResolverClass();
        if ($resolverClass === null) {
            $error = new ActionException(
                ErrorCode::ActionNoResolver,
                __('This action type is not available', 'helm')
            );
            $this->failAndDispatch($action, $error);
            throw $error;
        }

        /** @var ActionHandler $resolver */
        $resolver = $this->container->get($resolverClass);

        try {
            return $this->resolveAndDispatch($action, $resolver);
        } catch (LockUnavailableException | ClaimLostException $e) {
            throw $e;
        } catch (ActionException $e) {
            $this->logger->warning('Operation {event} failed', [
                'event' => 'action.rejected',
                'action_id' => $actionId,
                'ship_id' => $action->ship_post_id,
                'reason' => $e->getMessage(),
            ]);
            $this->failAndDispatch($action, $e);
            throw $e;
        } catch (Throwable $e) {
            if ($claim !== null) {
                // Let the queue retry this checkpoint after the transaction rolled back.
                throw $e;
            }
            $this->logger->error('Operation {event} failed', [
                'event' => 'action.resolution_failed',
                'action_id' => $actionId,
                'ship_id' => $action->ship_post_id,
                'exception' => $e,
            ]);
            $error = new ActionException(ErrorCode::ActionFailed, __('Action failed unexpectedly', 'helm'), $e);
            $this->failAndDispatch($action, $error);
            throw $error;
        }
    }

    private function resolveAndDispatch(Action $action, ActionHandler $resolver): Action
    {
        $trace = $this->diagnostics->begin($action, $this->gameClock);
        try {
            $result = $this->applyCheckpoint($action, $resolver, $trace);
        } catch (Throwable $error) {
            $trace?->finish($error);
            throw $error;
        }
        $trace?->finish();
        return $result;
    }

    private function applyCheckpoint(Action $action, ActionHandler $resolver, ?Checkpoint $trace): Action
    {
        return $this->transactions->run(function () use ($action, $resolver, $trace): Action {
            // Build only after locking, so calculations and writes share one snapshot.
            $action = $this->lockCheckpoint($action);
            $ship = $this->shipFactory->build($action->ship_post_id);

            $trace?->before($action, $ship);

            // Resolver mutates action.result and ship state/systems
            $resolver->handle($action, $ship);
            $action->attempts = 0;
            $action->retry_at = null;

            if (! $action->type->isMultiphase() && ! $action->status->isFinalState()) {
                $action->fulfill();
            }

            if (! $action->status->isFinalState()) {
                $action->status = ActionStatus::Running;
            }

            if (!$this->actionRepository->update($action)) {
                throw new RuntimeException('Unable to persist action lifecycle state.');
            }

            $state = $ship->getState();
            if ($action->status->isFinalState()) {
                $state->current_action_id = null;
            }

            if (!$this->stateRepository->update($state)) {
                throw new RuntimeException('Unable to persist action lifecycle state.');
            }

            foreach ($ship->getLoadout()->dirtyComponents() as $component) {
                if (!$this->inventoryRepository->update($component)) {
                    throw new RuntimeException('Unable to persist action lifecycle state.');
                }
            }

            $this->dispatchUpdates($action, $state);
            $trace?->after($action, $ship);

            return $action;
        });
    }

    /**
     * Lock the existing action before its ship, including during failure cleanup.
     * A superseded worker must not contend for the replacement's ship lock.
     */
    private function lockClaim(Action $expected): Action
    {
        $action = $this->actionRepository->findForUpdate($expected->id);
        if (
            $action === null
            || $action->status->isFinalState()
            || $action->ship_post_id !== $expected->ship_post_id
            || $action->type !== $expected->type
            || $action->attempts !== $expected->attempts
            || $action->processing_at?->getTimestamp() !== $expected->processing_at?->getTimestamp()
            || $action->deferred_until?->getTimestamp() !== $expected->deferred_until?->getTimestamp()
        ) {
            throw new ClaimLostException('The ship checkpoint has changed ownership.');
        }

        return $action;
    }

    private function lockCheckpoint(Action $expected): Action
    {
        $action = $this->lockClaim($expected);
        $currentId = $this->stateRepository->lockForUpdate($action->ship_post_id);
        if ($currentId !== $action->id && ($currentId !== null || $action->processing_at !== null)) {
            // A matching lease with a missing ship slot needs backoff and operator visibility.
            throw new RuntimeException('The ship no longer points to its claimed action.');
        }
        return $action;
    }

    /**
     * Commit exhaustion before taking the ship lock. A replacement worker
     * can then only finish cleanup, even if this worker loses its lease.
     *
     * @throws ActionException After the terminal result commits.
     * @throws ClaimLostException If the claim has changed ownership.
     * @throws LockUnavailableException If the failure cannot yet be committed.
     */
    public function failAfterRetries(Action $claim): never
    {
        if ($claim->attempts < Action::MAX_ATTEMPTS) {
            $claim = $this->transactions->run(function () use ($claim): Action {
                $action = $this->lockClaim($claim);
                $action->attempts = Action::MAX_ATTEMPTS;
                $action->retry_at = Date::now();
                if (!$this->actionRepository->update($action)) {
                    throw new RuntimeException('Unable to record exhausted ship action retries.');
                }

                return $action;
            });
        }

        $error = new ActionException(
            ErrorCode::ActionFailed,
            __('Something went wrong. Your ship stopped this action.', 'helm')
        );
        $this->failAndDispatch($claim, $error);
        throw $error;
    }

    private function failAndDispatch(Action $expected, ActionException $error): void
    {
        $this->transactions->run(function () use ($expected, $error): void {
            $action = $this->lockClaim($expected);
            $currentId = $this->stateRepository->lockForUpdate($action->ship_post_id);

            $action->fail($error->toWpError());
            if (!$this->actionRepository->update($action)) {
                throw new RuntimeException('Unable to persist action lifecycle state.');
            }

            // A broken slot may already belong to a different action.
            $state = $currentId === $action->id ? $this->clearCurrentAction($action->ship_post_id) : null;
            $this->dispatchUpdates($action, $state);
        });
        $this->diagnostics->record('action.failed', [
            'action_id' => $expected->id,
            'ship_id' => $expected->ship_post_id,
            'error_code' => $error->errorCode->value,
        ]);
    }

    private function clearCurrentAction(int $shipPostId): ShipState
    {
        $state = $this->stateRepository->find($shipPostId);
        if ($state === null) {
            throw new RuntimeException('Unable to read the locked ship state.');
        }

        $state->current_action_id = null;
        if (!$this->stateRepository->update($state)) {
            throw new RuntimeException('Unable to persist action lifecycle state.');
        }

        return $state;
    }

    private function dispatchUpdates(?Action $action, ?ShipState $state): void
    {
        if ($action !== null) {
            $this->events->dispatch(new ShipActionUpdated($action, $this->gameClock->sample()));
        }

        if ($state !== null) {
            $this->events->dispatch(new ShipStateUpdated($state));
        }
    }
}
