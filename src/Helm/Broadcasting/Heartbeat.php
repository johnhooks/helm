<?php

declare(strict_types=1);

namespace Helm\Broadcasting;

/** Heartbeat adapter over the shared, authorized event stream. */
final class Heartbeat
{
    public function __construct(private readonly EventStream $stream)
    {
    }

    /** @param array<string, mixed> $response
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function handle(array $response, array $data): array
    {
        if (
            get_current_user_id() === 0 || !isset($data['helm_broadcast'])
            || !is_array($data['helm_broadcast'])
        ) {
            return $response;
        }
        $channels = $data['helm_broadcast']['channels'] ?? [];
        $response['helm_broadcast'] = $this->stream->read(is_array($channels) ? $channels : []);
        return $response;
    }
}
