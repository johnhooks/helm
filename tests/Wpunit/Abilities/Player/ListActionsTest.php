<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Lib\Date;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Abilities\Player\ListActions
 * @property WpunitTester $tester
 */
class ListActionsTest extends WPTestCase
{
    private int $owner;
    private int $other;
    private int $shipId;

    public function tear_down(): void
    {
        Date::setTestNow();
        parent::tear_down();
    }

    public function set_up(): void
    {
        parent::set_up();
        Date::setTestNow('2030-01-01 00:00:00');
        $this->tester->haveOrigin();
        $this->owner = self::factory()->user->create(['role' => 'subscriber']);
        $this->other = self::factory()->user->create(['role' => 'subscriber']);
        $this->shipId = $this->tester->haveShip(['ownerId' => $this->owner])->postId();
        wp_set_current_user($this->owner);
    }

    private function record(int $shipId): Action
    {
        $action = new Action([
            'ship_post_id' => $shipId,
            'type' => ActionType::Jump,
            'status' => ActionStatus::Fulfilled,
            'params' => ['from_node_id' => 10, 'target_node_id' => 20, 'route' => [5]],
            'result' => ['current_node_id' => 20],
            'runtime_state' => ['private' => 'not public'],
        ]);
        $this->assertTrue(helm(ActionRepository::class)->insert($action));
        return $action;
    }

    public function test_paginates_only_this_ships_public_history_without_advancing_actions(): void
    {
        $first = $this->record($this->shipId);
        $second = $this->record($this->shipId);
        $third = $this->record($this->shipId);
        $otherShip = $this->tester->haveShip(['ownerId' => $this->other])->postId();
        $this->record($otherShip);
        $ability = wp_get_ability('helm/list-actions');
        $input = ['ship_id' => $this->shipId, 'per_page' => 2];
        $page = $ability->execute($input);
        $this->assertSame([$third->id, $second->id], array_column($page['actions'], 'id'));
        $this->assertTrue($page['has_more']);
        $this->assertSame($second->id, $page['next_before']);

        $history = new WP_REST_Request('GET', "/helm/v1/ships/{$this->shipId}/actions");
        $history->set_query_params(['per_page' => 2]);
        $rest = rest_do_request($history);
        $this->assertSame($page['actions'], $rest->get_data());
        $this->assertStringContainsString('before=' . $page['next_before'], $rest->get_headers()['Link']);
        foreach ($page['actions'] as $action) {
            $this->assertArrayNotHasKey('runtime_state', $action);
            $this->assertSame('fulfilled', $action['status']);
            $this->assertSame(20, $action['params']['target_node_id']);
        }
        $next = $ability->execute($input + ['before' => $page['next_before']]);
        $this->assertSame([$first->id], array_column($next['actions'], 'id'));
        $this->assertFalse($next['has_more']);
        $this->assertNull($next['next_before']);
        $empty = $ability->execute($input + ['before' => $first->id]);
        $this->assertSame([], $empty['actions']);
        $this->assertFalse($empty['has_more']);
        $this->assertNull($empty['next_before']);
        $stored = helm(ActionRepository::class)->find($third->id);
        $this->assertSame(['private' => 'not public'], $stored->runtime_state);
        $request = new WP_REST_Request('GET', '/wp-abilities/v1/abilities/helm/list-actions/run');
        $request->set_param('input', $input);
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $this->assertSame($page, $response->get_data());
    }

    public function test_rejects_invalid_input_and_unauthorized_ship_history(): void
    {
        $ability = wp_get_ability('helm/list-actions');
        foreach ([[], ['ship_id' => $this->shipId, 'per_page' => 101], ['ship_id' => $this->shipId, 'before' => 0]] as $input) {
            $this->assertWPError($ability->execute($input));
        }
        $this->setExpectedIncorrectUsage('WP_Ability::execute');
        foreach ([$this->other, 0] as $user) {
            wp_set_current_user($user);
            $this->assertWPError($ability->execute(['ship_id' => $this->shipId]));
        }
    }
}
