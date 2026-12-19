<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Generation;

use Helm\Discovery\Systems\SearchKind;
use Helm\Generation\ResourceType;
use Helm\Generation\SystemGenerator;
use Helm\Origin\SeededRandom;
use Helm\Stars\Star;
use InvalidArgumentException;

/** Versioned starting contents. No persistence or consumption state. */
final class CandidateGenerator
{
    public const VERSION = 1;
    private const FIND_VERSION = 1;
    private const ORES = [ResourceType::IronOre, ResourceType::CopperOre, ResourceType::NickelOre];
    private const SENSORS = ['acu_mk1', 'dsc_mk1', 'vrs_mk1'];

    public function __construct(private readonly SystemGenerator $generator)
    {
    }

    /** @return list<SurveyCandidate> */
    public function generate(Star $star, string $seed): array
    {
        $system = $this->generator->generate($star, $seed);
        $finds = [];
        $version = 'v' . self::VERSION;
        foreach ($system->planets as $planet) {
            $finds[] = new SurveyCandidate(
                key: $version . ':planet:' . $planet->id,
                label: 'Planet ' . ($planet->orbitIndex + 1),
                body: $planet,
                surveyIndex: count($finds),
            );
        }
        foreach ($system->asteroidBelts as $index => $belt) {
            $finds[] = new SurveyCandidate(
                key: $version . ':belt:' . $belt->id,
                label: 'Asteroid belt ' . ($index + 1),
                body: $belt,
                surveyIndex: count($finds),
            );
        }

        return $finds;
    }

    /**
     * A find has its own random stream, independent of structure and pilot effort.
     */
    public function focusedCandidate(
        Star $star,
        string $seed,
        SearchKind $focus,
        int $index,
    ): DepositCandidate|WreckCandidate {
        if ($index < 1) {
            throw new InvalidArgumentException('Find indices start at one.');
        }

        $version = 'v' . self::FIND_VERSION;
        $input = json_encode(['find', $version, $seed, $star->id, $focus->value, $index], JSON_THROW_ON_ERROR);
        $id = substr(hash('sha256', 'key:' . $input), 0, 32);
        $random = new SeededRandom($input);

        return match ($focus) {
            SearchKind::Resources => new DepositCandidate(
                $version . ':deposit:' . $id,
                $random->pick(self::ORES),
                $random->between(30, 80),
            ),
            SearchKind::Salvage => new WreckCandidate($version . ':wreck:' . $id, $random->pick(self::SENSORS)),
        };
    }
}
