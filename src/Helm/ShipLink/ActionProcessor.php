<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Logging\Diagnostics;
use Helm\Database\LockUnavailableException;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SplPriorityQueue;
use Throwable;

/**
 * Processes ready actions from the queue.
 */
final class ActionProcessor
{
    public const BATCH_SIZE = 50;
    public const MAX_PHASES_PER_ACTION = 250;
    private const MAX_BATCHES_PER_RUN = 4;

    public function __construct(
        private readonly GameClock $gameClock,
        private readonly ActionRepository $actionRepository,
        private readonly ActionResolver $actionResolver,
        private readonly LoggerInterface $logger,
        private readonly Diagnostics $diagnostics,
    ) {
    }

    /**
     * Poll the queue once, catching up a bounded number of full batches.
     */
    public function run(): void
    {
        for ($batch = 0; $batch < self::MAX_BATCHES_PER_RUN; $batch++) {
            $claims = $this->actionRepository->claimReady(self::BATCH_SIZE);
            $this->processClaims($claims);
            if ($claims->count() < self::BATCH_SIZE) {
                break;
            }
        }
    }

    /**
     * Process one set of claims for diagnostics and simulation.
     */
    public function processReady(int $limit = self::BATCH_SIZE): ProcessingResult
    {
        return $this->processClaims($this->actionRepository->claimReady($limit));
    }

    private function processClaims(ActionClaims $claims): ProcessingResult
    {
        foreach ($claims->unreadable as $id => $error) {
            $this->logger->error('Cannot decode ship action {action_id}', [
                'event' => 'action.blocked',
                'action_id' => $id,
                'exception' => $error,
            ]);
        }

        // Interleave competing ships by logical checkpoint time, then by action ID.
        $queue = new SplPriorityQueue();
        foreach ($claims->actions as $action) {
            $queue->insert($action, $this->priority($action));
        }

        $processed = 0;
        $failed = count($claims->unreadable);
        $retried = 0;
        $writeFailure = null;
        $phases = [];
        while (!$queue->isEmpty()) {
            $action = $queue->extract();
            try {
                $resolved = $this->processCheckpoint($action);
                if ($resolved === null) {
                    $retried++;
                    continue;
                }

                $action = $resolved;
                $phases[$action->id] = ($phases[$action->id] ?? 0) + 1;
                if ($action->status->isFinalState()) {
                    $this->logger->info('Action {action_id} finished with status {status}', [
                        'event' => 'action.finished',
                        'action_id' => $action->id,
                        'ship_id' => $action->ship_post_id,
                        'status' => $action->status->value,
                        'stop_reason' => $action->result['stop_reason'] ?? null,
                        'error' => $action->result['error'] ?? null,
                    ]);
                } elseif (
                    $phases[$action->id] < self::MAX_PHASES_PER_ACTION
                    && ($action->deferred_until === null || $action->deferred_until <= $this->gameClock->now())
                ) {
                    $queue->insert($action, $this->priority($action));
                    continue;
                } elseif (!$this->actionRepository->release($action)) {
                    $writeFailure = new RuntimeException('Unable to release a ship action claim.');
                    $this->logger->error('Unable to release claim for action {action_id}', [
                        'action_id' => $action->id,
                    ]);
                }

                $processed++;
            } catch (ClaimLostException) {
                $this->logger->debug('Skipped superseded action {action_id}', [
                    'action_id' => $action->id,
                ]);
            } catch (ActionException $exception) {
                // The resolver committed a terminal gameplay outcome.
                $this->logger->warning('Action {action_id} could not be processed', [
                    'event' => 'action.processing_failed',
                    'action_id' => $action->id,
                    'ship_id' => $action->ship_post_id,
                    'reason' => $exception->errorCode->value,
                ]);
                $failed++;
            } catch (Throwable $failure) {
                // Finish the other claims, then signal a failed poll to the supervisor.
                $writeFailure = $failure;
                $this->logger->error('Unable to save queue changes for action {action_id}', [
                    'event' => 'action.retry_unsaved',
                    'action_id' => $action->id,
                    'exception' => $failure,
                ]);
            }
        }

        if ($writeFailure !== null) {
            throw new RuntimeException('Unable to save ship queue changes.', 0, $writeFailure);
        }

        if ($claims->count() > 0 && $this->diagnostics->enabled) {
            $this->diagnostics->record('worker.batch', [
                'claimed' => $claims->count(),
                'phases' => array_sum($phases),
                'processed' => $processed,
                'failed' => $failed,
                'retried' => $retried,
            ]);
        }
        return new ProcessingResult($processed, $failed, $retried);
    }

    /**
     * Return the resolved checkpoint or null when a retry was scheduled.
     */
    private function processCheckpoint(Action $action): ?Action
    {
        if ($action->attempts < Action::MAX_ATTEMPTS) {
            try {
                return $this->actionResolver->resolve($action->id, $action);
            } catch (ClaimLostException | ActionException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $delay = Action::RETRY_DELAYS[$action->attempts] ?? null;
                $this->logger->error('Action {action_id} checkpoint failed', [
                    'event' => $delay === null ? 'action.retries_exhausted' : 'action.retry',
                    'action_id' => $action->id,
                    'ship_id' => $action->ship_post_id,
                    'attempts' => $action->attempts + 1,
                    'retry_seconds' => $delay,
                    'exception' => $exception,
                ]);

                if ($delay !== null) {
                    $this->scheduleRetry($action, $delay);
                    return null;
                }
            }
        }

        try {
            $this->actionResolver->failAfterRetries($action);
        } catch (LockUnavailableException $exception) {
            $this->logger->warning('Lock busy during cleanup for action {action_id}', [
                'event' => 'action.cleanup_retry',
                'action_id' => $action->id,
                'exception' => $exception,
            ]);
            $this->scheduleRetry($action, Action::RETRY_DELAYS[0]);
            return null;
        }
    }

    private function scheduleRetry(Action $action, int $delay): void
    {
        $retryAt = Date::addSeconds(Date::now(), $delay);
        $saved = $this->actionRepository->releaseForRetry($action, $retryAt);
        $this->diagnostics->record('action.retry_scheduled', [
            'ship_id' => $action->ship_post_id,
            'action_id' => $action->id,
            'retry_at' => $retryAt->format(DATE_ATOM),
            'checkpoint_at' => $action->deferred_until?->format(DATE_ATOM),
            'retry_seconds' => $delay,
            'saved' => $saved,
        ]);
        if (!$saved) {
            throw new ClaimLostException('The ship checkpoint has changed ownership.');
        }
    }

    /**
     * @return array{int,int} Highest priority is the earliest deadline.
     */
    private function priority(Action $action): array
    {
        return [-($action->deferred_until?->getTimestamp() ?? 0), -$action->id];
    }
}
