<?php

declare(strict_types=1);

namespace Helm\Abilities\Support;

use Helm\Core\ErrorCode;
use Helm\ShipLink\ShipAccess;
use WP_Error;

final readonly class PlayerPermissions
{
    public function __construct(private ShipAccess $access)
    {
    }

    /** @param array<string, mixed>|null $input */
    public function ship(?array $input): true|WP_Error
    {
        if (! isset($input['ship_id'])) {
            return ErrorCode::InputShipIdRequired->error(
                __('ship_id is required. Use helm/list-ships to find your ship ID.', 'helm'),
                ['status' => ErrorCode::InputShipIdRequired->httpStatus()]
            );
        }

        return $this->access->ship((int) $input['ship_id']);
    }

    /** @param array<string, mixed>|null $input */
    public function action(?array $input): true|WP_Error
    {
        if (! isset($input['action_id'])) {
            return ErrorCode::InputActionIdRequired->error(
                __('action_id is required. Inspect your ship to find its current_action_id.', 'helm'),
                ['status' => ErrorCode::InputActionIdRequired->httpStatus()]
            );
        }

        return $this->access->action((int) $input['action_id']);
    }
}
