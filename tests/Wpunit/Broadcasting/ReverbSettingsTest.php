<?php

declare(strict_types=1);

namespace Tests\Wpunit\Broadcasting;

use Helm\Broadcasting\ReverbSettings;
use lucatume\WPBrowser\TestCase\WPTestCase;

class ReverbSettingsTest extends WPTestCase
{
    /** @var array<string, string|false> */
    private array $environment = [];

    public function tear_down(): void
    {
        foreach ($this->environment as $key => $value) {
            putenv($value === false ? $key : $key . '=' . $value);
        }
        parent::tear_down();
    }

    private function setting(string $key, string $value): void
    {
        $name = 'HELM_REVERB_' . $key;
        if (!array_key_exists($name, $this->environment)) {
            $this->environment[$name] = getenv($name);
        }
        putenv($name . '=' . $value);
    }

    public function test_private_http_publisher_and_public_tls_browser_can_use_separate_addresses(): void
    {
        foreach (
            ['APP_ID' => 'app', 'APP_KEY' => 'public', 'APP_SECRET' => 'secret', 'HOST' => '127.0.0.1',
            'SCHEME' => 'http', 'PORT' => '8080', 'BROWSER_HOST' => 'relay.example.test',
            'BROWSER_SCHEME' => 'https'] as $key => $value
        ) {
            $this->setting($key, $value);
        }
        $settings = ReverbSettings::current();
        $this->assertTrue($settings->enabled());
        $this->assertFalse($settings->tls);
        $this->assertSame(8080, $settings->port);
        $this->assertSame(
            ['key' => 'public', 'host' => 'relay.example.test', 'port' => 443, 'tls' => true],
            $settings->browser()
        );
        $this->setting('BROWSER_PORT', '8443');
        $this->assertSame(8443, ReverbSettings::current()->browser()['port']);
    }

    public function test_invalid_timeouts_use_defaults_instead_of_unbounded_requests(): void
    {
        $this->setting('CONNECT_TIMEOUT_SECONDS', '0');
        $this->setting('TIMEOUT_SECONDS', '-1');
        $this->setting('PUBLISH_BUDGET_SECONDS', 'invalid');
        $settings = ReverbSettings::current();
        $this->assertSame(1.0, $settings->connectTimeoutSeconds);
        $this->assertSame(2.0, $settings->timeoutSeconds);
        $this->assertSame(5.0, $settings->publishBudgetSeconds);
        $this->setting('TIMEOUT_SECONDS', '3.5');
        $this->assertSame(3.5, ReverbSettings::current()->timeoutSeconds);
    }

    public function test_explicit_disable_and_invalid_ports_or_schemes_fall_back_to_heartbeat(): void
    {
        $this->assertFalse((new ReverbSettings('app', 'key', 'secret', 'relay.test', port: 0))->enabled());
        $this->assertFalse((new ReverbSettings('app', 'key', 'secret', 'relay.test', browserPort: 65536))->enabled());
        foreach (
            ['APP_ID' => 'app', 'APP_KEY' => 'public', 'APP_SECRET' => 'secret', 'HOST' => 'relay.test'] as $key => $value
        ) {
            $this->setting($key, $value);
        }
        $this->assertTrue(ReverbSettings::current()->enabled());
        $this->setting('ENABLED', 'false');
        $this->assertNull(ReverbSettings::current()->browser());
        $this->setting('ENABLED', 'true');
        $this->setting('SCHEME', 'invalid');
        $this->assertFalse(ReverbSettings::current()->enabled());
        $this->setting('SCHEME', 'https');
        $this->setting('PORT', '443invalid');
        $this->assertFalse(ReverbSettings::current()->enabled());
    }
}
