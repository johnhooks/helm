<?php

declare(strict_types=1);

namespace Helm\CLI;

use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Resources\DiagnosticActionResource;
use InvalidArgumentException;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ValueError;
use WP_CLI;
use WP_CLI\Formatter;

use function WP_CLI\Utils\format_items;

/**
 * Action queue management commands.
 */
class ActionCommand
{
    public function __construct(
        private readonly GameClock $gameClock,
        private readonly ActionProcessor $processor,
        private readonly ActionRepository $repository,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Get a complete action record, including private execution state.
     *
     * ## OPTIONS
     *
     * <id>
     * : ID of the action to inspect.
     *
     * [--field=<field>]
     * : Print a single field.
     *
     * [--fields=<fields>]
     * : Comma-separated fields to display. Defaults to all fields.
     *
     * [--format=<format>]
     * : Render output in a particular format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     * ---
     *
     * ## EXAMPLES
     *
     *     wp helm action get 39
     *     wp helm action get 39 --format=json
     *     wp helm action get 39 --field=status
     *     wp helm action get 39 --fields=id,status,result --format=json
     *
     * @when after_wp_load
     *
     * @param array<string> $args
     * @param array<string, string> $assoc_args
     */
    public function get(array $args, array $assoc_args): void
    {
        $id = filter_var($args[0] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            WP_CLI::error('Action ID must be a positive integer.');
        }

        try {
            $action = $this->repository->find($id);
        } catch (ValueError | JsonException | InvalidArgumentException $error) {
            WP_CLI::error("Cannot decode action {$id}. Check its stored action type and JSON before resuming.");
            return;
        } catch (RuntimeException $error) {
            WP_CLI::error($error->getMessage());
            return;
        }
        if ($action === null) {
            WP_CLI::error(sprintf('Action %d not found.', $id));
        }

        $data = (new DiagnosticActionResource($action))->resolve();
        $formatter = new Formatter($assoc_args, array_keys($data));
        $formatter->display_item($data);
    }

    /**
     * Process due ship actions in one bounded poll.
     */
    public function run(): void
    {
        try {
            $this->processor->run();
        } catch (RuntimeException $error) {
            WP_CLI::error($error->getMessage());
        }
    }

    /**
     * List ship action IDs awaiting operator intervention.
     */
    public function blocked(): void
    {
        try {
            foreach ($this->repository->blockedIds() as $id) {
                WP_CLI::log((string) $id);
            }
        } catch (RuntimeException $error) {
            WP_CLI::error($error->getMessage());
        }
    }

    /**
     * Resume a blocked checkpoint after repairing the underlying problem.
     *
     * ## OPTIONS
     *
     * <id>
     * : ID of the blocked action.
     *
     * @param array<string> $args
     */
    public function resume(array $args): void
    {
        $id = filter_var($args[0] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            if ($id === false || !$this->repository->resume($id)) {
                WP_CLI::error('Expected the ID of a blocked, unclaimed ship action.');
                return;
            }
        } catch (RuntimeException $error) {
            WP_CLI::error($error->getMessage());
            return;
        }

        WP_CLI::success("Action {$id} is eligible for the next poll.");
    }

    /**
     * Process ready actions from the queue.
     *
     * ## OPTIONS
     *
     * [--limit=<number>]
     * : Maximum actions to process.
     * ---
     * default: 50
     * ---
     *
     * ## EXAMPLES
     *
     *     # Process ready actions (default batch size)
     *     wp helm action process
     *
     *     # Process up to 10 actions
     *     wp helm action process --limit=10
     *
     * @when after_wp_load
     *
     * @param array<string> $args
     * @param array<string, string> $assoc_args
     */
    public function process(array $args, array $assoc_args): void
    {
        $limit = (int) ($assoc_args['limit'] ?? ActionProcessor::BATCH_SIZE);

        if ($limit <= 0) {
            WP_CLI::error('Limit must be a positive integer');
        }

        WP_CLI::log(sprintf('Processing up to %d ready actions...', $limit));

        $result = $this->processor->processReady($limit);

        if ($result->total() === 0) {
            WP_CLI::log('No actions ready for processing.');
            return;
        }

        if ($result->failed > 0 || $result->retried > 0) {
            WP_CLI::warning(sprintf(
                '%d succeeded, %d failed, %d scheduled for retry.',
                $result->succeeded(),
                $result->failed,
                $result->retried
            ));
        } else {
            WP_CLI::success(sprintf('Processed %d actions successfully.', $result->processed));
        }
    }

    /**
     * Show queue statistics.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format. Options: table, json. Default: table.
     *
     * ## EXAMPLES
     *
     *     # Show queue stats
     *     wp helm action stats
     *
     *     # Get stats as JSON
     *     wp helm action stats --format=json
     *
     * @when after_wp_load
     *
     * @param array<string> $args
     * @param array<string, string> $assoc_args
     */
    public function stats(array $args, array $assoc_args): void
    {
        $format = $assoc_args['format'] ?? 'table';

        $counts = $this->repository->countByStatus();
        $total = array_sum($counts);

        // Ensure all statuses are represented
        foreach (ActionStatus::cases() as $status) {
            if (!isset($counts[$status->value])) {
                $counts[$status->value] = 0;
            }
        }

        if ($format === 'json') {
            $data = [
                'total' => $total,
                'by_status' => $counts,
            ];
            WP_CLI::log(json_encode($data, JSON_PRETTY_PRINT));
            return;
        }

        WP_CLI::log('');
        WP_CLI::log(WP_CLI::colorize('%G═══════════════════════════════════════%n'));
        WP_CLI::log(WP_CLI::colorize('%G  ACTION QUEUE STATISTICS%n'));
        WP_CLI::log(WP_CLI::colorize('%G═══════════════════════════════════════%n'));
        WP_CLI::log('');
        WP_CLI::log(sprintf('  Total:     %d', $total));
        WP_CLI::log('');
        WP_CLI::log(WP_CLI::colorize('%Y▸ BY STATUS%n'));

        foreach (ActionStatus::cases() as $status) {
            $count = $counts[$status->value] ?? 0;
            $color = match ($status) {
                ActionStatus::Pending => '%Y',
                ActionStatus::Running => '%C',
                ActionStatus::Fulfilled => '%G',
                ActionStatus::Partial => '%B',
                ActionStatus::Failed => '%R',
            };
            WP_CLI::log(WP_CLI::colorize(sprintf('  %s%-10s%s %d', $color, ucfirst($status->value), '%n', $count)));
        }

        WP_CLI::log('');
        WP_CLI::log(WP_CLI::colorize('%G═══════════════════════════════════════%n'));
    }

    /**
     * Prune old completed actions.
     *
     * ## OPTIONS
     *
     * [--days=<number>]
     * : Delete completed actions older than this many days.
     * ---
     * default: 30
     * ---
     *
     * ## EXAMPLES
     *
     *     # Prune completed actions older than 30 days
     *     wp helm action prune
     *
     *     # Prune completed actions older than 7 days
     *     wp helm action prune --days=7
     *
     * @when after_wp_load
     *
     * @param array<string> $args
     * @param array<string, string> $assoc_args
     */
    public function prune(array $args, array $assoc_args): void
    {
        try {
            $days = $this->parsePruneDays($assoc_args);
        } catch (InvalidArgumentException $e) {
            $this->logger->warning('Operation {event} failed', [
                'event' => 'cli.action_invalid',
                'command' => __FUNCTION__,
                'reason' => $e->getMessage(),
            ]);
            WP_CLI::error($e->getMessage());
            return;
        }

        $olderThan = Date::now()->modify(sprintf('-%d days', $days));

        // This delete-based cleanup is acceptable while the actions table is
        // small, but it is not the production-scale retention strategy. See
        // docs/plans/queue.md#table-partitioning for the intended approach:
        // date partitions with old history removed by dropping partitions.
        $deleted = $this->repository->deleteOldCompleted($olderThan);

        WP_CLI::success(sprintf(
            'Pruned %d completed action%s older than %d day%s.',
            $deleted,
            $deleted === 1 ? '' : 's',
            $days,
            $days === 1 ? '' : 's'
        ));
    }

    /**
     * @param array<string, string> $assocArgs
     */
    private function parsePruneDays(array $assocArgs): int
    {
        $days = (int) ($assocArgs['days'] ?? 30);

        if ($days <= 0) {
            throw new InvalidArgumentException('Days must be a positive integer');
        }

        return $days;
    }

    /**
     * List pending actions ready for processing.
     *
     * ## OPTIONS
     *
     * [--limit=<number>]
     * : Maximum actions to list.
     * ---
     * default: 20
     * ---
     *
     * [--format=<format>]
     * : Output format. Options: table, json, ids. Default: table.
     *
     * ## EXAMPLES
     *
     *     # List pending actions
     *     wp helm action list
     *
     *     # List as JSON
     *     wp helm action list --format=json
     *
     * @when after_wp_load
     *
     * @param array<string> $args
     * @param array<string, string> $assoc_args
     */
    public function list(array $args, array $assoc_args): void
    {
        $limit = (int) ($assoc_args['limit'] ?? 20);
        $format = $assoc_args['format'] ?? 'table';

        $actions = $this->repository->findPending();
        $actions = array_slice($actions, 0, $limit);

        if ($actions === []) {
            WP_CLI::log('No pending actions.');
            return;
        }

        if ($format === 'ids') {
            $ids = array_map(fn($a) => $a->id, $actions);
            WP_CLI::log(implode(' ', $ids));
            return;
        }

        $rows = [];
        foreach ($actions as $action) {
            $now = Date::now();
            $ready = $action->isReady($now, $this->gameClock->at($now)) ? 'Yes' : 'No';
            $deferredUntil = $action->deferred_until?->format('Y-m-d H:i:s') ?? '-';

            $rows[] = [
                'ID' => $action->id,
                'Ship' => $action->ship_post_id,
                'Type' => $action->type->value,
                'Status' => $action->status->value,
                'Ready' => $ready,
                'Deferred Until' => $deferredUntil,
            ];
        }

        if ($format === 'json') {
            WP_CLI::log(json_encode($rows, JSON_PRETTY_PRINT));
            return;
        }

        format_items('table', $rows, ['ID', 'Ship', 'Type', 'Status', 'Ready', 'Deferred Until']);
    }
}
