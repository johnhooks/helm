<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Lib\Date;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Actions\ScanRoute\RuntimeState;
use Helm\ShipLink\Actions\ScanRoute\StopReason;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\Ships\ShipPost;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Abilities\Player\PreviewRouteScan
 * @property WpunitTester $tester
 */
class PreviewRouteScanTest extends WPTestCase
{
    private int $owner;
    private int $other;
    private int $origin;
    private int $target;
    private ShipPost $ship;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $this->owner = self::factory()->user->create(['role' => 'subscriber']);
        $this->other = self::factory()->user->create(['role' => 'subscriber']);
        $from = $this->tester->haveStar(['id' => 'ABILITY_FROM', 'distanceLy' => 0.0]);
        $this->origin = $this->tester->getNodeForStar($from)->id;
        $to = $this->tester->haveStar(['id' => 'ABILITY_TO', 'distanceLy' => 1.0]);
        $this->target = $this->tester->getNodeForStar($to)->id;
        $this->ship = $this->tester->haveShip([
            'ownerId' => $this->owner, 'node_id' => $this->origin, 'core_life' => 1000.0,
        ]);
        wp_set_current_user($this->owner);
    }

    public function test_forecast_matches_bridge_and_leaves_the_ship_untouched(): void
    {
        Date::withTestNow('2026-10-01 09:00:00', function (): void {
            $id = $this->ship->postId();
            $state = helm(ShipStateRepository::class)->find($id);
            foreach (['economy', 'normal', 'fast'] as $intensity) {
                $params = ['target_node_id' => $this->target, 'intensity' => $intensity];
                $request = new WP_REST_Request('GET', '/wp-abilities/v1/abilities/helm/preview-route-scan/run');
                $request->set_param('input', ['ship_id' => $id] + $params);
                $forecast = rest_do_request($request);
                $this->assertSame(200, $forecast->get_status());
                $bridge = new WP_REST_Request('GET', "/helm/v1/ships/{$id}/actions/scan-preview");
                $bridge->set_query_params($params);
                $this->assertEquals(rest_do_request($bridge)->get_data(), $forecast->get_data());
                $this->assertEquals(0, $forecast->get_data()['retained_work']);
                $this->assertArrayNotHasKey('runtime_state', $forecast->get_data());
            }
            $this->assertEquals($state, helm(ShipStateRepository::class)->find($id));
            $this->assertNull(helm(ActionRepository::class)->findLatestScan($id, $this->origin, $this->target));
        });
    }

    public function test_retains_work_after_power_loss_and_resets_it_after_a_manual_stop(): void
    {
        $id = $this->ship->postId();
        $actions = helm(ActionRepository::class);
        $params = ['source_node_id' => $this->origin, 'target_node_id' => $this->target];
        foreach ([StopReason::Resources, StopReason::PlayerStopped] as $stop) {
            $action = new Action([
                'ship_post_id' => $id,
                'type' => ActionType::ScanRoute,
                'params' => $params,
                'status' => ActionStatus::Failed,
                'runtime_state' => (new RuntimeState(work: 12.5))->toArray(),
                'result' => ['stop_reason' => $stop->value],
            ]);
            $this->assertTrue($actions->insert($action));
            $preview = wp_get_ability('helm/preview-route-scan')->execute(['ship_id' => $id] + $params);
            $this->assertSame($stop === StopReason::Resources ? 12.5 : 0.0, $preview['retained_work']);
            $this->assertSame(12.5, $actions->find($action->id)->runtime_state['work']);
        }
        $submitted = wp_get_ability('helm/scan-route')->execute(['ship_id' => $id] + $params);
        $this->assertEquals($preview['retained_work'], $actions->find($submitted['id'])->runtime_state['work']);
    }

    public function test_rejects_a_stale_origin_unknown_target_and_foreign_ship(): void
    {
        $ability = wp_get_ability('helm/preview-route-scan');
        $input = ['ship_id' => $this->ship->postId(), 'target_node_id' => $this->target];
        $this->assertWPError($ability->execute($input + ['source_node_id' => $this->target]));
        $this->assertWPError($ability->execute(['target_node_id' => 9999999] + $input));
        wp_set_current_user($this->other);
        $this->setExpectedIncorrectUsage('WP_Ability::execute');
        $this->assertWPError($ability->execute($input));
    }
}
