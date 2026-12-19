<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Discovery\Systems\Generation\CandidateGenerator;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Discovery\Systems\SearchKind;
use Helm\Generation\ResourceType;
use Helm\Stars\Star;
use InvalidArgumentException;
use lucatume\WPBrowser\TestCase\WPTestCase;

class CandidateGeneratorTest extends WPTestCase
{
    public function test_each_find_can_be_reproduced_directly_in_any_order(): void
    {
        $generator = helm(CandidateGenerator::class);
        $star = new Star('SOL', 'Sol', 'G2V', 0.0, 0.0, 0.0);
        $seed = 'system-discovery-review';
        $deposit = $generator->focusedCandidate($star, $seed, SearchKind::Resources, 10_000);
        $wreck = $generator->focusedCandidate($star, $seed, SearchKind::Salvage, 10_000);

        $this->assertInstanceOf(DepositCandidate::class, $deposit);
        $this->assertSame('v1:deposit:259b4c42e59a8247a75d7882b85a59ac', $deposit->key);
        $this->assertSame(ResourceType::NickelOre, $deposit->resource);
        $this->assertSame(30, $deposit->initialUnits);
        $this->assertInstanceOf(WreckCandidate::class, $wreck);
        $this->assertSame('v1:wreck:74d9cc20abc2e731a001575f9f15a53f', $wreck->key);
        $this->assertSame('dsc_mk1', $wreck->moduleSlug);

        $other = new Star('OTHER', null, 'G2V', 0.0, 0.0, 0.0);
        $this->assertNotSame($deposit->key, $generator->focusedCandidate($other, $seed, SearchKind::Resources, 10_000)->key);
        $this->assertNotSame($wreck->key, $generator->focusedCandidate($star, $seed, SearchKind::Salvage, 1)->key);
        $this->assertNotSame($deposit->key, $generator->focusedCandidate($star, $seed, SearchKind::Resources, 9_999)->key);
        $this->assertEquals($wreck, $generator->focusedCandidate($star, $seed, SearchKind::Salvage, 10_000));
        $this->assertEquals($deposit, $generator->focusedCandidate($star, $seed, SearchKind::Resources, 10_000));
    }

    public function test_master_seed_varies_ore_quantity_and_equipment(): void
    {
        $generator = helm(CandidateGenerator::class);
        $star = new Star('SOL', 'Sol', 'G2V', 0.0, 0.0, 0.0);
        $ores = $quantities = $modules = [];
        for ($i = 1; $i <= 32; $i++) {
            $deposit = $generator->focusedCandidate($star, 'seed-' . $i, SearchKind::Resources, 1);
            $wreck = $generator->focusedCandidate($star, 'seed-' . $i, SearchKind::Salvage, 1);
            $ores[] = $deposit->resource->value;
            $quantities[] = $deposit->initialUnits;
            $modules[] = $wreck->moduleSlug;
        }

        $this->assertEqualsCanonicalizing(['iron_ore', 'nickel_ore', 'copper_ore'], array_unique($ores));
        $this->assertEqualsCanonicalizing(['acu_mk1', 'dsc_mk1', 'vrs_mk1'], array_unique($modules));
        $this->assertGreaterThan(1, count(array_unique($quantities)));
        $this->assertGreaterThanOrEqual(30, min($quantities));
        $this->assertLessThanOrEqual(80, max($quantities));
    }

    public function test_world_indices_start_at_one(): void
    {
        $star = new Star('SOL', 'Sol', 'G2V', 0.0, 0.0, 0.0);
        $this->expectException(InvalidArgumentException::class);
        helm(CandidateGenerator::class)->focusedCandidate($star, 'seed', SearchKind::Resources, 0);
    }
}
