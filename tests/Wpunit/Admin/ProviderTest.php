<?php

declare(strict_types=1);

namespace Tests\Wpunit\Admin;

use Helm\Admin\Provider;
use lucatume\WPBrowser\TestCase\WPTestCase;
use RuntimeException;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class ProviderTest extends WPTestCase
{
    public function test_bridge_stops_before_preloading_ship_state_if_the_initial_cursor_fails(): void
    {
        global $wpdb;

        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $this->tester->haveShip(['ownerId' => $owner]);
        wp_set_current_user($owner);

        $fail = static fn (string $sql): string => str_contains($sql, 'WHERE channel =')
            ? 'SELECT missing_cursor_column'
            : $sql;
        $die = static fn () => static function (string $message, string $title, array $args): never {
            throw new RuntimeException($message, $args['response']);
        };
        $preloads = did_filter('rest_pre_dispatch');
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        add_filter('wp_die_handler', $die);
        try {
            helm(Provider::class)->enqueueBridge();
            $this->fail('Expected the Bridge to stop before loading a snapshot without a cursor.');
        } catch (RuntimeException $error) {
            $this->assertSame(503, $error->getCode());
            $this->assertStringNotContainsString('missing_cursor_column', $error->getMessage());
            $this->assertSame($preloads, did_filter('rest_pre_dispatch'));
        } finally {
            remove_filter('wp_die_handler', $die);
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
    }
}
