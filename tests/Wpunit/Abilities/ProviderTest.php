<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities;

use lucatume\WPBrowser\TestCase\WPTestCase;

/** @covers \Helm\Abilities\Provider */
class ProviderTest extends WPTestCase
{
    public function test_registers_discoverable_abilities_with_correct_annotations(): void
    {
        $reads = [
            'get-action',
            'get-product',
            'inspect-cargo',
            'inspect-loadout',
            'inspect-ship',
            'inspect-system',
            'list-actions',
            'list-known-edges',
            'list-known-nodes',
            'list-observations',
            'list-products',
            'list-scan-targets',
            'list-ships',
            'plan-route',
            'preview-jump',
            'preview-route-scan',
            'search-stars',
            'simulate-scan',
            'system-discoveries',
        ];
        $writes = [
            'cancel-action',
            'configure-ship',
            'jump',
            'mine-deposit',
            'salvage-wreck',
            'scan-route',
            'survey-system',
            'swap-component',
        ];
        foreach (array_merge($reads, $writes) as $name) {
            $ability = wp_get_ability('helm/' . $name);
            $this->assertNotNull($ability);
            $this->assertSame('helm', $ability->get_category());
            $this->assertTrue($ability->get_meta_item('show_in_rest'));
            $this->assertTrue($ability->get_meta_item('mcp')['public']);
            $annotations = $ability->get_meta_item('annotations');
            $readonly = in_array($name, $reads, true);
            $this->assertSame($readonly, $annotations['readonly'], $name);
            $this->assertSame(!$readonly && $name !== 'configure-ship', $annotations['destructive'], $name);
            $this->assertSame(
                $readonly || in_array($name, ['cancel-action', 'configure-ship'], true),
                $annotations['idempotent'],
                $name
            );
        }
    }
}
