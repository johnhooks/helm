<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Broadcasting\EventStream;
use Helm\Broadcasting\ReverbTransport;
use Helm\Core\ErrorCode;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** Private subscription authorization and durable event catch-up. */
final class BroadcastController
{
    public function __construct(
        private readonly EventStream $stream,
        private readonly ReverbTransport $transport,
    ) {
    }

    public function register(): void
    {
        register_rest_route(Provider::REST_NAMESPACE, '/broadcast/auth', [
            'methods' => 'POST',
            'callback' => [$this, 'authorize'],
            'permission_callback' => [$this, 'permissions'],
            'args' => [
                'socket_id' => ['type' => 'string', 'required' => true, 'pattern' => '^\d+\.\d+$'],
                'channel_name' => ['type' => 'string', 'required' => true, 'maxLength' => 160],
            ],
        ]);
        register_rest_route(Provider::REST_NAMESPACE, '/broadcast/events', [
            'methods' => 'POST',
            'callback' => [$this, 'events'],
            'permission_callback' => [$this, 'permissions'],
            'args' => ['channels' => ['type' => 'object', 'required' => true]],
        ]);
    }

    public function permissions(): bool|WP_Error
    {
        return is_user_logged_in() ? true : new WP_Error(
            'rest_not_logged_in',
            __('You must be logged in.', 'helm'),
            ['status' => 401]
        );
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function authorize(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $channel = (string) $request->get_param('channel_name');
        if (!$this->stream->canListen($channel, get_current_user_id())) {
            return ErrorCode::BroadcastChannelForbidden->error(
                __('You do not own this ship.', 'helm'),
                ['status' => 403]
            );
        }
        if (!$this->transport->enabled()) {
            return ErrorCode::BroadcastUnavailable->error(__('Realtime delivery is unavailable.', 'helm'), [
                'status' => 503,
            ]);
        }
        return new WP_REST_Response($this->transport->authorize($channel, (string) $request->get_param('socket_id')));
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function events(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response($this->stream->read((array) $request->get_param('channels')));
    }
}
