<?php

declare(strict_types=1);

namespace Tests\Wpunit\Core;

use Helm\Core\ErrorCode;
use lucatume\WPBrowser\TestCase\WPTestCase;

/** @covers \Helm\Core\ErrorCode */
final class ErrorCodeTest extends WPTestCase
{
    public function test_typescript_server_codes_match_every_php_name_and_wire_value(): void
    {
        $expected = [];
        foreach (ErrorCode::cases() as $case) {
            $expected[$case->name] = $case->code();
        }

        $path = dirname(__DIR__, 3) . '/resources/packages/errors/src/server-error-code.ts';
        $source = file_get_contents($path);
        $this->assertIsString($source);
        preg_match_all('/^\s*(\w+)\s*=\s*([^,\r\n]+)/m', $source, $entries, PREG_SET_ORDER);
        $actual = [];
        foreach ($entries as [, $name, $value]) {
            $this->assertArrayNotHasKey($name, $actual);
            $actual[$name] = trim($value, " \t'\"");
        }

        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }
}
