<?php

declare(strict_types=1);

namespace Helm\Logging;

use Helm\lucatume\DI52\ServiceProvider;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\FingersCrossedHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\WhatFailureGroupHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Monolog\Processor\PsrLogMessageProcessor;
use Psr\Log\LoggerInterface;

/**
 * Structured application diagnostics, separate from persisted game state.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Diagnostics::class, fn (): Diagnostics => new Diagnostics(
            $this->container->get(LoggerInterface::class),
            self::diagnosticsEnabled(),
        ));
        $this->container->singleton(LoggerInterface::class, static function (): LoggerInterface {
            $local = wp_get_environment_type() === 'local';
            $directory = self::setting('HELM_LOG_DIR', $local ? dirname(__DIR__, 3) . '/tmp/logs' : '');
            $level = strtoupper(self::setting('HELM_LOG_LEVEL', 'warning'));
            $triggerLevel = in_array($level, Level::NAMES, true) ? Level::fromName($level) : Level::Warning;
            $bufferSize = max(1, min(10000, (int) self::setting('HELM_LOG_BUFFER_SIZE', '200')));
            $handler = $directory !== ''
                ? new RotatingFileHandler($directory . '/helm.log', 7, Level::Debug, true, 0600)
                : new StreamHandler('php://stderr', Level::Debug);
            $formatter = new JsonFormatter();
            $formatter->includeStacktraces();
            $handler->setFormatter($formatter);

            // A logging destination failure must not fail or retry a game action.
            $buffer = new FingersCrossedHandler(
                new WhatFailureGroupHandler([$handler]),
                $triggerLevel,
                $bufferSize,
            );
            $detailed = self::diagnosticsEnabled();
            $processors = [
                new ShipProcessor($detailed),
                new ActionProcessor($detailed),
                new PsrLogMessageProcessor(),
            ];
            $run = self::setting('HELM_LOG_RUN_ID', '');
            if ($detailed && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $run) === 1) {
                $processors[] = static fn (LogRecord $record): LogRecord => $record->with(
                    context: ['run_id' => $run] + $record->context,
                );
            }
            return new Logger('helm', [$buffer], $processors);
        });
    }

    public static function diagnosticsEnabled(): bool
    {
        return filter_var(self::setting('HELM_LOG_DIAGNOSTICS', 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    private static function setting(string $name, string $default): string
    {
        $value = defined($name) ? constant($name) : getenv($name);
        return is_scalar($value) && (string) $value !== '' ? (string) $value : $default;
    }
}
