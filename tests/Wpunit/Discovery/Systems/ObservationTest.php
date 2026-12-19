<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use DateTimeImmutable;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\Observation;
use InvalidArgumentException;
use lucatume\WPBrowser\TestCase\WPTestCase;

class ObservationTest extends WPTestCase
{
    public function test_observation_round_trips_with_the_original_finding_and_utc_time(): void
    {
        $observation = new Observation(
            'planet-1',
            DiscoveryKind::Planet,
            'First planet',
            ['orbit_au' => 1.25],
            new DateTimeImmutable('2026-10-01 08:30:00.123456-07:00'),
        );
        $finding = [
            'key' => 'planet-1',
            'kind' => 'planet',
            'label' => 'First planet',
            'details' => ['orbit_au' => 1.25],
        ];
        $this->assertSame($finding, $observation->toFinding());
        $this->assertSame([
            ...$finding,
            'discovered_at' => '2026-10-01 15:30:00',
            'last_observed_at' => '2026-10-01 15:30:00',
        ], $observation->toArray());
        $this->assertEquals($observation, Observation::fromArray($observation->toArray()));
    }

    /** @dataProvider invalidFields */
    public function test_rejects_invalid_observations(string $field, mixed $value): void
    {
        $data = [
            'key' => 'belt-1',
            'kind' => 'belt',
            'label' => 'Asteroid belt',
            'details' => [],
            'last_observed_at' => '2026-10-01 15:30:00',
            'discovered_at' => '2026-10-01 15:30:00',
        ];
        $data[$field] = $value;
        $this->expectException(InvalidArgumentException::class);
        Observation::fromArray($data);
    }

    /** @return array<string, array{string, mixed}> */
    public static function invalidFields(): array
    {
        return [
            'empty key' => ['key', ''],
            'unknown kind' => ['kind', 'station'],
            'empty label' => ['label', ''],
            'invalid details' => ['details', null],
            'invalid update' => ['last_observed_at', 'invalid'],
            'invalid date' => ['discovered_at', '2026-02-30 15:30:00'],
            'null byte' => ['discovered_at', "2026-10-01 15:30:00\0"],
        ];
    }
}
