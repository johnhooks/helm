<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Lib\GameClock;
use Helm\Logging\Diagnostics;
use Helm\Core\ErrorCode;
use Helm\Database\Contracts\Transactions;
use Helm\Database\LockUnavailableException;
use Helm\Database\WriteFailure;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Exceptions\HelmException;
use Helm\lucatume\DI52\Container;
use Helm\ShipLink\Broadcasting\ShipActionUpdated;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\Action;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Serialize cancellation against queue claims and delegate action-specific behavior.
 */
final class ActionCancellation
{
    public function __construct(
        private readonly GameClock $gameClock,
        private readonly ActionRepository $actions,
        private readonly ShipStateRepository $states,
        private readonly ShipFactory $ships,
        private readonly Container $container,
        private readonly EventDispatcher $events,
        private readonly LoggerInterface $logger,
        private readonly Diagnostics $diagnostics,
        private readonly Transactions $transactions,
    ) {
    }

    public function cancel(int $actionId): Action
    {
        try {
            [$action, $ship] = $this->transactions->run(fn () => $this->cancelLocked($actionId));
        } catch (ActionException $error) {
            throw $error;
        } catch (HelmException $error) {
            throw new ActionException($error->errorCode, $error->getMessage(), $error->getPrevious());
        } catch (LockUnavailableException $error) {
            throw new ActionException(ErrorCode::ActionInProgress, __('Ship busy. Try again.', 'helm'), $error);
        } catch (RuntimeException $error) {
            $this->logger->error('Failed to cancel action {action_id}', [
                'action_id' => $actionId,
                'exception' => $error,
            ]);
            if ($error instanceof WriteFailure) {
                throw new ActionException(
                    ErrorCode::ActionFailed,
                    __('Could not save cancellation. Inspect the action before retrying.', 'helm'),
                    $error
                );
            }
            throw new ActionException(ErrorCode::ActionReadFailed, __('Unable to verify cancellation. Check the current action.', 'helm'), $error);
        }
        if ($ship !== null) {
            $this->logger->info('Action {action_id} canceled by player request', [
                'event' => 'action.canceled',
                'action_id' => $action->id,
                'ship_id' => $action->ship_post_id,
            ]);
            $this->diagnostics->record('action.stopped', ['ship' => $ship, 'action' => $action]);
        }
        return $action;
    }

    /** @return array{Action, ?Ship} */
    private function cancelLocked(int $actionId): array
    {
        $action = $this->actions->findForUpdate($actionId);
        if ($action === null) {
            throw new ActionException(ErrorCode::ActionNotFound, __('Action not found.', 'helm'));
        }
        if ($action->status->isFinalState()) {
            return [$action, null];
        }
        $handlerClass = $action->type->getCancellationHandlerClass();
        if ($handlerClass === null) {
            throw new ActionException(ErrorCode::ActionCancellationUnsupported, __('This action does not support cancellation.', 'helm'));
        }
        if ($action->isProcessing()) {
            throw new ActionException(ErrorCode::ActionInProgress, __('An action update is being processed. Retry cancellation after the update.', 'helm'));
        }
        $this->states->lockForUpdate($action->ship_post_id);
        $ship = $this->ships->build($action->ship_post_id);
        /** @var ActionHandler $handler */
        $handler = $this->container->get($handlerClass);
        $handler->handle($action, $ship);
        $state = $ship->getState();
        if ($action->status->isFinalState() && $state->current_action_id === $action->id) {
            $state->current_action_id = null;
        }
        if (!$this->actions->update($action) || !$this->states->update($state)) {
            throw new WriteFailure("Unable to save cancellation of action {$actionId}.");
        }

        // Persist the cleared slot before a replacement order can publish a newer state.
        $this->events->dispatch(new ShipStateUpdated($state));
        $this->events->dispatch(new ShipActionUpdated($action, $this->gameClock->sample()));
        return [$action, $ship];
    }
}
