<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities;

use Helm\Abilities\McpServer;
use lucatume\WPBrowser\TestCase\WPTestCase;
use WP_Error;

/** @covers \Helm\Abilities\McpServer */
class McpServerTest extends WPTestCase
{
    public function test_dedicated_server_lists_the_mcp_enabled_helm_abilities(): void
    {
        $adapter = new class {
            public array $tools = [];

            public function create_server(...$arguments): void
            {
                $this->tools = $arguments[9];
            }
        };
        (new McpServer())->register($adapter);

        $expected = [];
        foreach (wp_get_abilities() as $ability) {
            if ($ability->get_category() === 'helm' && ($ability->get_meta_item('mcp')['public'] ?? false)) {
                $expected[] = $ability->get_name();
            }
        }
        $this->assertContains('helm/configure-ship', $expected);
        $this->assertEqualsCanonicalizing($expected, $adapter->tools);
    }

    public function test_preserves_error_codes_causes_and_diagnostics(): void
    {
        $error = new WP_Error('helm.action.failed', 'Cannot submit.', ['status' => 409, 'ship_id' => 42]);
        $error->add('helm.ship.busy', 'Read the current action first.');
        $result = (new McpServer())->formatError($error, [], 'helm-scan-route');
        $this->assertWPError($result);
        $details = json_decode($result->get_error_message(), true);
        $this->assertSame('helm-scan-route', $details['tool']);
        $this->assertSame('helm.action.failed', $details['errors'][0]['code']);
        $this->assertSame(42, $details['errors'][0]['data']['ship_id']);
        $this->assertSame('helm.ship.busy', $details['errors'][1]['code']);
        $this->assertSame($error->get_error_data(), $result->get_error_data());
    }

    public function test_leaves_success_and_other_plugins_errors_unchanged(): void
    {
        $server = new McpServer();
        $value = ['ships' => []];
        $this->assertSame($value, $server->formatError($value, [], 'helm-list-ships'));
        $error = new WP_Error('other.error', 'Other plugin.');
        $this->assertSame($error, $server->formatError($error, [], 'other-tool'));
    }
}
