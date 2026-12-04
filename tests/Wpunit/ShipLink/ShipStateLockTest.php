<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink;

use Helm\Database\LockUnavailableException;
use Helm\ShipLink\WpdbShipStateRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use RuntimeException;
use wpdb;

class ShipStateLockTest extends WPTestCase
{
    /** @dataProvider lockErrors */
    public function test_lock_errors_preserve_suppression_and_distinguish_retryable_contention(string $message, string $exceptionClass): void
    {
        global $wpdb;
        $original = $wpdb;
        $database = $this->getMockBuilder(wpdb::class)->disableOriginalConstructor()->onlyMethods(['get_var'])->getMock();
        $database->suppress_errors(true);
        $database->method('get_var')->willReturnCallback(static function () use ($database, $message) {
            $database->last_error = $message;
            return null;
        });
        $wpdb = $database;
        try {
            (new WpdbShipStateRepository())->lockForUpdate(1);
            $this->fail('A failed locking read must throw.');
        } catch (RuntimeException $error) {
            $this->assertSame($exceptionClass, $error::class);
            $this->assertTrue($database->suppress_errors);
        } finally {
            $wpdb = $original;
        }
    }

    /** @return array<string, array{string, class-string<RuntimeException>}> */
    public static function lockErrors(): array
    {
        return [
            'contention' => ['Lock wait timeout exceeded; try restarting transaction', LockUnavailableException::class],
            'storage error' => ['Unknown column current_action_id', RuntimeException::class],
        ];
    }
}
