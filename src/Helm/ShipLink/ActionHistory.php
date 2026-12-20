<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Lib\GameClock;
use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Resources\ActionResource;
use InvalidArgumentException;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ValueError;
use WP_Error;

/** Action lookups for permissions and public projections for authorized callers. */
final readonly class ActionHistory
{
    public function __construct(
        private readonly GameClock $gameClock,
        private ActionRepository $actions,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Load the action for ownership checks or an authorized history read.
     */
    public function lookup(int $actionId, ?int $shipId = null): Action|WP_Error
    {
        try {
            $action = $this->actions->find($actionId);
        } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $error) {
            $this->logger->error('Operation {event} failed', [
                'event' => 'action.read_failed',
                'action_id' => $actionId,
                'exception' => $error,
            ]);
            return ErrorCode::ActionReadFailed->error(
                __('Unable to load this action. Try again later.', 'helm'),
                ['status' => ErrorCode::ActionReadFailed->httpStatus()]
            );
        }

        if ($action === null || ($shipId !== null && $action->ship_post_id !== $shipId)) {
            return ErrorCode::ActionNotFound->error(
                __('Action not found.', 'helm'),
                ['status' => ErrorCode::ActionNotFound->httpStatus()]
            );
        }

        return $action;
    }

    /** @return array<string, mixed>|WP_Error */
    public function get(int $actionId, ?int $shipId = null): array|WP_Error
    {
        $action = $this->lookup($actionId, $shipId);
        if (is_wp_error($action)) {
            return $action;
        }
        try {
            return (new ActionResource($action, $this->gameClock->sample()))->resolve();
        } catch (HelmException $error) {
            return $error->toRestError();
        }
    }

    /** @return array{actions: array<array<string, mixed>>, has_more: bool, next_before: int|null}|WP_Error */
    public function page(int $shipId, int $perPage, ?int $before): array|WP_Error
    {
        try {
            $page = $this->actions->findForShipPaginated($shipId, $perPage, $before);
            $sample = $this->gameClock->sample();
        } catch (HelmException $error) {
            return $error->toRestError();
        } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $error) {
            $this->logger->error('Failed to read history for ship {ship_id}', [
                'event' => 'action.history_read_failed',
                'ship_id' => $shipId,
                'before' => $before,
                'per_page' => $perPage,
                'exception' => $error,
            ]);
            return ErrorCode::ActionReadFailed->error(
                __('Unable to load action history. Try again later.', 'helm'),
                ['status' => ErrorCode::ActionReadFailed->httpStatus()]
            );
        }

        return [
            'actions' => array_map(
                static fn (Action $action): array => (new ActionResource($action, $sample))->resolve(),
                $page['actions']
            ),
            'has_more' => $page['has_more'],
            'next_before' => $page['has_more'] ? array_last($page['actions'])?->id : null,
        ];
    }
}
