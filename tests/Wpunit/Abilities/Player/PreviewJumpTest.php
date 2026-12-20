<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Lib\Date;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ShipFactory;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/**
 * @covers \Helm\Abilities\Player\PreviewJump
 * @property WpunitTester $tester
 */
class PreviewJumpTest extends WPTestCase
{
    private int $owner;
    private int $origin;
    private int $via;
    private int $target;
    private int $first;
    private int $second;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $this->owner = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($this->owner);
        $this->origin = $this->star('START', 0.0);
        $this->via = $this->star('VIA', 1.2);
        $this->target = $this->star('END', 2.5);
        $edges = helm(EdgeRepository::class);
        $this->first = $edges->create($this->origin, $this->via, 1.2)->id;
        $this->second = $edges->create($this->target, $this->via, 1.3)->id;
        helm(UserEdgeRepository::class)->upsert($this->owner, $this->first);
        helm(UserEdgeRepository::class)->upsert($this->owner, $this->second);
    }

    private function star(string $id, float $distance): int
    {
        $star = $this->tester->haveStar(['id' => $id, 'distanceLy' => $distance]);
        return $this->tester->getNodeForStar($star)->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function input(int $life = 100, float $capacity = 7.0): array
    {
        $ship = $this->tester->haveShip([
            'ownerId' => $this->owner,
            'node_id' => $this->origin,
            'core_life' => $life,
            'power_max' => $capacity,
        ]);
        return [
            'ship_id' => $ship->postId(),
            'from_node_id' => $this->origin,
            'target_node_id' => $this->target,
            'route' => [$this->first, $this->second],
        ];
    }

    public function test_forecast_matches_both_departures_and_arrivals_with_recharge(): void
    {
        Date::withTestNow('2030-01-01 00:00:00', function (): void {
            $input = $this->input();
            $id = $input['ship_id'];
            $preview = wp_get_ability('helm/preview-jump')->execute($input);
            $this->assertIsArray($preview);
            $this->assertNull($preview['first_infeasible_leg']);
            $this->assertSame([$this->via, $this->target], array_column($preview['legs'], 'to_node_id'));
            $this->assertEquals(12.5, $preview['total_power_mj']);
            $this->assertEquals(2.5, $preview['total_core_cost']);
            $this->assertSame(4, $preview['total_core_wear']);
            $state = helm(ShipStateRepository::class)->find($id);
            $this->assertNull($state->current_action_id);
            $this->assertSame($this->origin, $state->node_id);
            $factory = helm(ShipFactory::class);
            $this->assertEquals(7, $factory->existing($id)->power()->getCurrentPower());
            $this->assertEquals(100, $factory->existing($id)->power()->getCoreLife());

            $submitted = wp_get_ability('helm/jump')->execute($input);
            $action = helm(ActionRepository::class)->find($submitted['id']);
            $start = Date::now();
            foreach ($preview['legs'] as $leg) {
                $this->assertSame($leg['duration_seconds'], $action->deferred_until->getTimestamp() - Date::now()->getTimestamp());
                $this->assertEqualsWithDelta(7 - $leg['power_mj'], $factory->existing($id)->power()->getCurrentPower(), 0.003);
                Date::setTestNow($action->deferred_until);
                $action = helm(ActionResolver::class)->resolve($action->id);
                $this->assertSame($leg['to_node_id'], $factory->existing($id)->getState()->node_id);
            }
            $this->assertSame($preview['total_duration_seconds'], Date::now()->getTimestamp() - $start->getTimestamp());
            $this->assertEquals(96, $factory->existing($id)->power()->getCoreLife());
        });
    }

    public function test_first_shortfall_includes_per_leg_rounding(): void
    {
        $preview = wp_get_ability('helm/preview-jump')->execute($this->input(3));
        $this->assertSame(2, $preview['first_infeasible_leg']);
        $this->assertSame('insufficient_core', $preview['reason']);
        $this->assertFalse($preview['sufficient_core']);
    }

    public function test_direct_route_can_fall_short_of_power(): void
    {
        $input = $this->input(capacity: 5);
        $input['route'] = [$this->first];
        $input['target_node_id'] = $this->via;
        $preview = wp_get_ability('helm/preview-jump')->execute($input);
        $this->assertSame(1, $preview['first_infeasible_leg']);
        $this->assertSame('insufficient_power', $preview['reason']);
        $this->assertEquals(6, $preview['total_power_mj']);
        $this->assertWPError(wp_get_ability('helm/jump')->execute($input));
    }

    public function test_rejects_stale_disconnected_private_and_foreign_routes(): void
    {
        $input = $this->input();
        $ability = wp_get_ability('helm/preview-jump');
        $private = helm(EdgeRepository::class)->create($this->origin, $this->target, 2.5);
        $this->assertWPError($ability->execute(['route' => [$private->id]] + $input));
        $this->assertWPError($ability->execute(['from_node_id' => $this->via] + $input));
        $this->assertWPError($ability->execute(['route' => [$this->second, $this->first]] + $input));
        $this->setExpectedIncorrectUsage('WP_Ability::execute');
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->assertWPError($ability->execute($input));
    }
}
