<?php

declare(strict_types=1);

namespace Tests\Wpunit\Database;

use Helm\Database\Transaction;
use lucatume\WPBrowser\TestCase\WPTestCase;
use RuntimeException;
use wpdb;

class TransactionTest extends WPTestCase
{
    public function test_savepoint_fallback_detects_the_external_test_transaction(): void
    {
        global $wpdb;
        $original = $wpdb;
        $database = $this->database();
        $database->expects($this->exactly(2))->method('query')
            ->willReturnCallback(static fn (string $sql): int|bool => $original->query($sql));
        $this->withDatabase($database, fn () => $this->assertTrue(Transaction::isActive()));
    }

    public function test_savepoint_fallback_detects_an_inactive_connection_and_restores_error_suppression(): void
    {
        $database = $this->database();
        $database->method('query')->willReturnCallback(
            static fn (string $sql): int|bool => str_starts_with($sql, 'RELEASE') ? false : 0
        );
        $database->suppress_errors(true);
        $this->withDatabase($database, fn () => $this->assertFalse(Transaction::isActive()));
        $this->assertTrue($database->suppress_errors);
    }

    public function test_failed_detection_never_assumes_that_a_transaction_is_committed(): void
    {
        $database = $this->database();
        $database->method('query')->willReturn(false);
        $this->expectException(RuntimeException::class);
        $this->withDatabase($database, static fn () => Transaction::isActive());
    }

    private function database(): wpdb
    {
        $database = $this->getMockBuilder(wpdb::class)->disableOriginalConstructor()
            ->onlyMethods(['get_var', 'query'])->getMock();
        $database->method('get_var')->willReturn(null);
        return $database;
    }

    private function withDatabase(wpdb $database, callable $callback): void
    {
        global $wpdb;
        $original = $wpdb;
        $wpdb = $database;
        try {
            $callback();
        } finally {
            $wpdb = $original;
        }
    }
}
