<?php

declare(strict_types=1);

namespace Helm\Broadcasting;

use Helm\GuzzleHttp\Client;
use Helm\Pusher\Pusher;
use LogicException;

/** Pusher-compatible publishing and subscription signatures, owned by Helm. */
final class ReverbTransport
{
    private const MAX_REQUEST_BYTES = 8000;

    public function __construct(
        private readonly ReverbSettings $settings,
        private ?Pusher $pusher = null,
    ) {
    }

    public function enabled(): bool
    {
        return $this->settings->enabled();
    }

    public function publishBudgetSeconds(): float
    {
        return $this->settings->publishBudgetSeconds;
    }

    public function publish(Event $event): void
    {
        $payload = $event->toPayload();
        // Pusher wraps the payload as a JSON string, so quotes are escaped twice.
        $body = json_encode([
            'name' => 'helm.broadcast',
            'channel' => $event->channel,
            'data' => json_encode($payload, JSON_THROW_ON_ERROR),
        ], JSON_THROW_ON_ERROR);
        if (strlen($body) > self::MAX_REQUEST_BYTES) {
            $this->client()->trigger($event->channel, 'helm.broadcast.available', ['cursor' => $event->id]);
            return;
        }
        $this->client()->trigger($event->channel, 'helm.broadcast', $payload);
    }

    /** @return array<string, mixed> */
    public function authorize(string $channel, string $socket): array
    {
        return json_decode($this->client()->authorizeChannel($channel, $socket), true, flags: JSON_THROW_ON_ERROR);
    }

    private function client(): Pusher
    {
        if (!$this->enabled()) {
            throw new LogicException('Reverb is not configured.');
        }
        return $this->pusher ??= new Pusher(
            $this->settings->key,
            $this->settings->secret,
            $this->settings->appId,
            [
                'host' => $this->settings->host,
                'port' => $this->settings->port,
                'scheme' => $this->settings->tls ? 'https' : 'http',
                'useTLS' => $this->settings->tls,
                'timeout' => $this->settings->timeoutSeconds,
            ],
            new Client([
                'verify' => $this->settings->caBundle ?? true,
                'connect_timeout' => $this->settings->connectTimeoutSeconds,
                'timeout' => $this->settings->timeoutSeconds,
            ]),
        );
    }
}
