<?php

declare(strict_types=1);

namespace Helm\Broadcasting;

use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Core\ErrorCode;
use Helm\Database\QueryFailure;
use Helm\Ships\ShipPost;
use Psr\Log\LoggerInterface;
use WP_Error;

/**
 * Reads the authorized, durable stream for Heartbeat and WebSocket recovery.
 */
final class EventStream
{
    private const MAX_CHANNELS = 16;

    public function __construct(
        private readonly EventRepository $events,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, mixed> $channels
     * @return array<string, mixed>
     */
    public function read(array $channels): array
    {
        if ($this->hasTooManyChannels($channels)) {
            return [
                'channels' => [],
                'error' => $this->serializeError(ErrorCode::BroadcastTooManyChannels->error(
                    __('You may listen to at most 16 channels per request.', 'helm'),
                    ['status' => ErrorCode::BroadcastTooManyChannels->httpStatus()],
                )),
            ];
        }
        return ['channels' => $this->channelResponses($channels, get_current_user_id())];
    }

    /** @param array<string, mixed> $channels */
    private function hasTooManyChannels(array $channels): bool
    {

        $count = 0;
        foreach ($channels as $channel => $_cursor) {
            if (! is_string($channel)) {
                continue;
            }

            $count++;
            if ($count > self::MAX_CHANNELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $channels
     * @return array<string, array<string, mixed>>
     */
    private function channelResponses(array $channels, int $userId): array
    {

        $responses = [];
        foreach ($channels as $channel => $cursor) {
            if (! is_string($channel)) {
                continue;
            }

            try {
                $responses[$channel] = $this->channelResponse($channel, $cursor, $userId);
            } catch (QueryFailure $error) {
                $this->logger->error('Failed to read broadcast channel {channel}', [
                    'event' => 'broadcast.read_failed',
                    'channel' => $channel,
                    'cursor' => is_numeric($cursor) ? (int) $cursor : null,
                    'exception' => $error,
                ]);
                // Omit the cursor so the next request retries from the last confirmed event.
                $responses[$channel] = [
                    'events' => [],
                    'error' => $this->serializeError(ErrorCode::BroadcastUnavailable->error(
                        __('Ship updates are temporarily unavailable.', 'helm'),
                        ['status' => ErrorCode::BroadcastUnavailable->httpStatus()]
                    )),
                ];
            }
        }

        return $responses;
    }

    /**
     * @return array<string, mixed>
     */
    private function channelResponse(string $channel, mixed $cursor, int $userId): array
    {
        if (! $this->canListen($channel, $userId)) {
            return [
                'events' => [],
                'cursor' => 0,
                'error'  => $this->serializeError(ErrorCode::BroadcastChannelForbidden->error(
                    __('You are not allowed to listen to this channel.', 'helm'),
                    ['status' => ErrorCode::BroadcastChannelForbidden->httpStatus()],
                )),
            ];
        }

        if (! is_numeric($cursor)) {
            return [
                'events' => [],
                'cursor' => $this->events->latestCursorForChannel($channel),
            ];
        }

        $cursor = max(0, (int) $cursor);
        $events = $this->events->findAfterCursorForChannel($channel, $cursor);
        $nextCursor = $cursor;

        foreach ($events as $event) {
            $nextCursor = max($nextCursor, $event->id ?? 0);
        }

        return [
            'events' => array_map(static fn (Event $event): array => $event->toPayload(), $events),
            'has_more' => count($events) === EventRepository::DEFAULT_LIMIT,
            'cursor' => $nextCursor,
        ];
    }

    public function canListen(string $channel, int $userId): bool
    {
        if (! preg_match('/^private-ship\.(\d+)$/', $channel, $matches)) {
            return false;
        }

        $ship = ShipPost::fromId((int) $matches[1]);
        return $ship !== null && $ship->ownerId() === $userId;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeError(WP_Error $error): array
    {
        return rest_convert_error_to_response($error)->get_data();
    }
}
