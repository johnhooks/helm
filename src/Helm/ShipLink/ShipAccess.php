<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Core\ErrorCode;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\Ships\ShipPost;
use WP_Error;

/** Ship operations require ownership, including for administrators. */
final readonly class ShipAccess
{
    public function __construct(private ActionRepository $actions)
    {
    }

    public function ship(int $shipId): true|WP_Error
    {
        if (! is_user_logged_in()) {
            return $this->loginRequired();
        }

        $ship = ShipPost::fromId($shipId);
        if ($ship === null) {
            return ErrorCode::ShipNotFound->error(
                __('Ship not found.', 'helm'),
                ['status' => ErrorCode::ShipNotFound->httpStatus()]
            );
        }

        return $this->checkOwner($ship);
    }

    public function action(int $actionId): true|WP_Error
    {
        if (! is_user_logged_in()) {
            return $this->loginRequired();
        }

        $action = $this->actions->find($actionId);
        if ($action === null) {
            return ErrorCode::ActionNotFound->error(
                __('Action not found.', 'helm'),
                ['status' => ErrorCode::ActionNotFound->httpStatus()]
            );
        }

        // An action whose ship was removed remains inaccessible.
        return $this->checkOwner(ShipPost::fromId($action->ship_post_id));
    }

    private function checkOwner(?ShipPost $ship): true|WP_Error
    {
        if ($ship?->ownerId() !== get_current_user_id()) {
            return new WP_Error('rest_forbidden', __('You do not own this ship.', 'helm'), ['status' => 403]);
        }

        return true;
    }

    private function loginRequired(): WP_Error
    {
        return new WP_Error('rest_not_logged_in', __('You must be logged in.', 'helm'), ['status' => 401]);
    }
}
