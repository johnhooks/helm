<?php

declare(strict_types=1);

namespace Helm\Broadcasting;

/** Optional relay configuration, shared by web and background PHP. */
final class ReverbSettings
{
    public function __construct(
        public readonly string $appId = '',
        public readonly string $key = '',
        public readonly string $secret = '',
        public readonly string $host = '',
        public readonly int $port = 443,
        public readonly bool $tls = true,
        public readonly string $browserHost = '',
        public readonly int $browserPort = 443,
        public readonly ?string $caBundle = null,
        public readonly bool $allowed = true,
        public readonly ?bool $browserTls = null,
        public readonly float $connectTimeoutSeconds = 1.0,
        public readonly float $timeoutSeconds = 2.0,
        public readonly float $publishBudgetSeconds = 5.0,
    ) {
    }

    public static function current(): self
    {
        $scheme = self::setting('SCHEME', 'https');
        $tls = $scheme === 'https';
        $browserScheme = self::setting('BROWSER_SCHEME', $scheme);
        $host = self::setting('HOST');
        $port = (int) filter_var(self::setting('PORT', $tls ? '443' : '80'), FILTER_VALIDATE_INT);
        return new self(
            appId: self::setting('APP_ID'),
            key: self::setting('APP_KEY'),
            secret: self::setting('APP_SECRET'),
            host: $host,
            port: $port,
            tls: $tls,
            browserHost: self::setting('BROWSER_HOST', $host),
            browserPort: (int) filter_var(self::setting(
                'BROWSER_PORT',
                $browserScheme === $scheme ? (string) $port : ($browserScheme === 'https' ? '443' : '80'),
            ), FILTER_VALIDATE_INT),
            caBundle: self::setting('CA_BUNDLE') === '' ? null : self::setting('CA_BUNDLE'),
            allowed: filter_var(self::setting('ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN)
                && in_array($scheme, ['http', 'https'], true)
                && in_array($browserScheme, ['http', 'https'], true),
            browserTls: $browserScheme === 'https',
            connectTimeoutSeconds: self::positiveSeconds('CONNECT_TIMEOUT_SECONDS', 1.0),
            timeoutSeconds: self::positiveSeconds('TIMEOUT_SECONDS', 2.0),
            publishBudgetSeconds: self::positiveSeconds('PUBLISH_BUDGET_SECONDS', 5.0),
        );
    }

    public function enabled(): bool
    {
        return $this->allowed && $this->appId !== '' && $this->key !== '' && $this->secret !== '' && $this->host !== ''
            && $this->port >= 1 && $this->port <= 65535
            && $this->browserPort >= 1 && $this->browserPort <= 65535;
    }

    /** @return array{key: string, host: string, port: int, tls: bool}|null */
    public function browser(): ?array
    {
        return $this->enabled() ? [
            'key' => $this->key,
            'host' => $this->browserHost !== '' ? $this->browserHost : $this->host,
            'port' => $this->browserPort,
            'tls' => $this->browserTls ?? $this->tls,
        ] : null;
    }

    private static function positiveSeconds(string $name, float $default): float
    {
        $configured = self::setting($name, (string) $default);
        $value = is_numeric($configured) ? (float) $configured : 0.0;
        return is_finite($value) && $value > 0 ? $value : $default;
    }

    private static function setting(string $name, string $default = ''): string
    {
        $key = 'HELM_REVERB_' . $name;
        if (defined($key)) {
            return (string) constant($key);
        }
        $value = getenv($key);
        return $value === false ? $default : $value;
    }
}
