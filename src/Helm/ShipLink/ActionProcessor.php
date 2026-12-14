<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Lib\Date;
use Helm\Database\LockUnavailableException;
use Psr\Log\LoggerInterface;
use Throwable;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;

/**
 * Processes ready actions from the queue.
 *
 * Runs via cron to sweep the helm_ship_actions table and resolve
 * any actions that are ready for processing.
 */
final class ActionProcessor
{
    public const HOOK = 'helm_process_ready_actions';
    public const BATCH_SIZE = 50;
    public const INTERVAL_SECONDS = 60;
    public const MAX_PHASES_PER_ACTION = 250;

    public function __construct(
        private readonly ActionRepository $actionRepository,
        private readonly ActionResolver $actionResolver,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Process all ready actions.
     */
    public function processReady(int $limit = self::BATCH_SIZE): ProcessingResult
    {
        $actions = $this->actionRepository->claimReady($limit);

        $processed = 0;
        $failed = 0;

        foreach ($actions as $action) {
            try {
                $this->processClaimedAction($action);
                $processed++;
            } catch (LockUnavailableException $exception) {
                if (!$this->actionRepository->release($action)) {
                    $this->logger->error('Unable to release claim for action {action_id}', ['action_id' => $action->id]);
                }
                $this->logger->debug('Action {action_id} will retry after database lock contention', [
                    'event' => 'action.lock_contended', 'action_id' => $action->id, 'db_errno' => $exception->getCode(),
                ]);
            } catch (Throwable $exception) {
                $context = [
                    'event' => 'action.processing_failed',
                    'action_id' => $action->id,
                    'ship_id' => $action->ship_post_id,
                ];
                if ($exception instanceof ActionException && $exception->getPrevious() === null) {
                    $this->logger->warning('Action {action_id} could not be processed', $context + [
                        'reason' => $exception->errorCode->value,
                    ]);
                } else {
                    $this->logger->error('Action {action_id} processing failed', $context + [
                        'exception' => $exception,
                    ]);
                }
                // Action already marked as failed by resolver
                $failed++;
            }
        }

        return new ProcessingResult($processed, $failed);
    }

    /**
     * Drain due phases for a claimed action.
     */
    private function processClaimedAction(Action $claim): void
    {
        for ($phaseCount = 0; $phaseCount < self::MAX_PHASES_PER_ACTION; $phaseCount++) {
            $action = $this->actionResolver->resolve($claim->id);

            if ($action->status->isFinalState()) {
                $this->logger->info('Action {action_id} finished with status {status}', [
                    'event' => 'action.finished',
                    'action_id' => $action->id,
                    'ship_id' => $action->ship_post_id,
                    'status' => $action->status->value,
                    'stop_reason' => $action->result['stop_reason'] ?? null,
                    'error' => $action->result['error'] ?? null,
                ]);
                return;
            }

            if (! $this->isDueForImmediateProcessing($action)) {
                $this->actionRepository->release($claim);
                return;
            }
        }

        $this->actionRepository->release($claim);
    }

    private function isDueForImmediateProcessing(Action $action): bool
    {
        if ($action->status->isFinalState()) {
            return false;
        }

        if ($action->deferred_until === null) {
            return true;
        }

        return $action->deferred_until <= Date::now();
    }

    /**
     * Ensure recurring cron is scheduled.
     */
    public function ensureScheduled(): void
    {
        if (! function_exists('as_has_scheduled_action') || ! function_exists('as_schedule_recurring_action')) {
            return;
        }

        // Check if already scheduled
        if (as_has_scheduled_action(self::HOOK, [], 'helm')) {
            return;
        }

        // Schedule recurring action
        as_schedule_recurring_action(
            time(),
            self::INTERVAL_SECONDS,
            self::HOOK,
            [],
            'helm'
        );
    }
}
