<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink;

use Helm\Database\LockUnavailableException;
use Helm\Database\QueryFailure;
use Helm\ShipLink\WpdbShipStateRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use RuntimeException;

class ShipStateLockTest extends WPTestCase
{
    /** @dataProvider lockErrors */
    public function test_lock_errors_preserve_suppression_and_distinguish_retryable_contention(int $errno, string $exceptionClass): void
    {
        global $wpdb;
        $fail = static fn (string $sql): string => str_contains($sql, 'FOR UPDATE NOWAIT')
            ? "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = {$errno}, MESSAGE_TEXT = 'Injected locking query failure'"
            : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            (new WpdbShipStateRepository())->lockForUpdate(1);
            $this->fail('A failed locking read must throw.');
        } catch (RuntimeException $error) {
            $this->assertSame($exceptionClass, $error::class);
            $this->assertSame($errno, $error->getCode());
            $this->assertTrue($wpdb->suppress_errors);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
    }

    /** @return array<string, array{int, class-string<RuntimeException>}> */
    public static function lockErrors(): array
    {
        return [
            'lock wait timeout' => [1205, LockUnavailableException::class],
            'deadlock' => [1213, LockUnavailableException::class],
            'nowait' => [3572, LockUnavailableException::class],
            'unknown column' => [1054, QueryFailure::class],
        ];
    }
}
