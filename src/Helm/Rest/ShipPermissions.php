<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\ShipLink\ShipAccess;
use WP_Error;
use WP_REST_Request;

/** Check the IDs in the route before handlers consume merged WordPress parameters. */
final readonly class ShipPermissions
{
    public function __construct(private ShipAccess $access)
    {
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function ship(WP_REST_Request $request): true|WP_Error
    {
        $params = $request->get_url_params();
        $id = (int) $params['id'];
        if ($id !== (int) $request->get_param('id') && is_user_logged_in()) {
            return new WP_Error('rest_invalid_param', __('Invalid ship ID.', 'helm'), ['status' => 400]);
        }
        if (isset($params['actionId']) && $this->actionIdConflicts($request)) {
            return new WP_Error('rest_invalid_param', __('Invalid action ID.', 'helm'), ['status' => 400]);
        }

        return $this->access->ship($id);
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function action(WP_REST_Request $request): true|WP_Error
    {
        if ($this->actionIdConflicts($request)) {
            return new WP_Error('rest_invalid_param', __('Invalid action ID.', 'helm'), ['status' => 400]);
        }

        return $this->access->action((int) $request->get_url_params()['actionId']);
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    private function actionIdConflicts(WP_REST_Request $request): bool
    {
        return (int) $request->get_url_params()['actionId'] !== (int) $request->get_param('actionId')
            && is_user_logged_in();
    }
}
