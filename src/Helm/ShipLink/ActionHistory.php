<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Core\ErrorCode;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Resources\ActionResource;
use WP_Error;

/** Read-only public projections for callers that have checked ship ownership. */
final readonly class ActionHistory
{
    public function __construct(private ActionRepository $actions)
    {
    }

    /** @return array<string, mixed>|WP_Error */
    public function get(int $actionId, ?int $shipId = null): array|WP_Error
    {
        $action = $this->actions->find($actionId);
        if ($action === null || ($shipId !== null && $action->ship_post_id !== $shipId)) {
            return ErrorCode::ActionNotFound->error(
                __('Action not found.', 'helm'),
                ['status' => ErrorCode::ActionNotFound->httpStatus()]
            );
        }

        return (new ActionResource($action))->resolve();
    }

    /** @return array{actions: array<array<string, mixed>>, has_more: bool, next_before: int|null} */
    public function page(int $shipId, int $perPage, ?int $before): array
    {
        $page = $this->actions->findForShipPaginated($shipId, $perPage, $before);
        return [
            'actions' => array_map(
                static fn (Action $action): array => (new ActionResource($action))->resolve(),
                $page['actions']
            ),
            'has_more' => $page['has_more'],
            'next_before' => $page['has_more'] ? array_last($page['actions'])?->id : null,
        ];
    }
}
