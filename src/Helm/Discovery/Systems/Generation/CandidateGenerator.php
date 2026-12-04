<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Generation;

use Helm\Generation\SystemGenerator;
use Helm\Stars\Star;

/** Versioned starting contents. No persistence or consumption state. */
final class CandidateGenerator
{
    public const VERSION = 1;

    public function __construct(private readonly SystemGenerator $generator)
    {
    }

    /** @return list<array<string, mixed>> */
    public function generate(Star $star, string $seed): array
    {
        $system = $this->generator->generate($star, $seed);
        $finds = [];
        $version = 'v' . self::VERSION;
        foreach ($system->planets as $planet) {
            $finds[] = [
                'key' => $version . ':planet:' . $planet->id,
                'kind' => 'planet', 'label' => 'Planet ' . ($planet->orbitIndex + 1),
                'details' => [
                    'type' => $planet->type->value, 'orbit_au' => $planet->orbitAu,
                    ...($planet->ringed || $planet->type->alwaysRinged() ? ['ringed' => 1] : []),
                ],
            ];
        }
        foreach ($system->asteroidBelts as $index => $belt) {
            $finds[] = [
                'key' => $version . ':belt:' . $belt->id,
                'kind' => 'belt', 'label' => 'Asteroid belt ' . ($index + 1),
                'details' => ['type' => $belt->type->value, 'inner_au' => $belt->innerAu, 'outer_au' => $belt->outerAu],
            ];
        }
        // Independent category seeds preserve structural identities when POIs change.
        // Every prototype system has something to try. Occurrence tuning is deferred.
        $resources = ['iron_ore', 'copper_ore', 'nickel_ore'];
        $resourceSeed = hash('sha256', $seed . ':' . $star->id . ':resources:' . $version);
        $resource = $resources[hexdec(substr($resourceSeed, 0, 4)) % count($resources)];
        $units = 30 + hexdec(substr($resourceSeed, 4, 4)) % 51;
        $finds[] = [
            'key' => $version . ':deposit:1', 'kind' => 'deposit',
            'label' => ucwords(str_replace('_', ' ', $resource)) . ' pocket',
            'details' => ['resource' => $resource, 'initial_units' => $units],
        ];
        $finds[] = [
            'key' => $version . ':wreck:1', 'kind' => 'wreck', 'label' => 'Abandoned survey ship',
            'details' => ['module_slug' => 'acu_mk1'],
        ];
        $structural = 0;
        foreach ($finds as &$find) {
            $find['scan_work'] = match ($find['kind']) {
                'deposit' => ['resources' => 2.0],
                'wreck' => ['salvage' => 3.0],
                default => ['survey' => 1.0 + 0.25 * $structural++],
            };
        }
        unset($find);
        return $finds;
    }
}
