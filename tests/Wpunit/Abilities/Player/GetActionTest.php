<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Ships\ShipPost;
use Helm\ShipLink\Contracts\ActionRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/**
 * @covers \Helm\Abilities\Player\GetAction
 * @property WpunitTester $tester
 */
class GetActionTest extends WPTestCase
{
    private int $owner;
    private int $other;
    private int $origin;
    private int $target;
    private ShipPost $ship;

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
        $from = $this->tester->haveStar(['id' => 'ABILITY_FROM', 'distanceLy' => 0.0]);
        $this->origin = $this->tester->getNodeForStar($from)->id;
        $to = $this->tester->haveStar(['id' => 'ABILITY_TO', 'distanceLy' => 1.0]);
        $this->target = $this->tester->getNodeForStar($to)->id;
        $this->ship = $this->tester->haveShip([
            'ownerId' => $this->owner, 'node_id' => $this->origin, 'core_life' => 1000.0,
        ]);
        wp_set_current_user($this->owner);
    }

    public function test_projects_progress_after_persistence_without_persisting_diagnostics(): void
    {
        $created = wp_get_ability('helm/scan-route')->execute([
            'ship_id' => $this->ship->postId(), 'target_node_id' => $this->target,
        ]);
        $repository = helm(ActionRepository::class);
        $action = $repository->find($created['id']);
        $state = $action->runtime_state;
        $state['completed'] = 1;
        $state['spent'] = 1;
        $state['work'] = 0.5;
        $action->runtime_state = $state;
        $repository->update($action);
        $stored = $repository->find($action->id);
        $this->assertArrayNotHasKey('history', $stored->runtime_state);
        $this->assertArrayNotHasKey('stop', $stored->runtime_state);
        $this->assertArrayNotHasKey('progress', $stored->result);
        $this->assertArrayNotHasKey('history', $stored->result);

        $read = wp_get_ability('helm/get-action')->execute(['action_id' => $action->id]);
        $this->assertArrayNotHasKey('history', $read['result']['progress']);
        $this->assertSame(1, $read['result']['progress']['completed_cycles']);
        $this->assertSame(0.5, $read['result']['progress']['accumulated_work']);
        $this->assertArrayNotHasKey('runtime_state', $read);
        $this->assertArrayNotHasKey('history', $read['result']);
        $afterRead = $repository->find($action->id);
        $this->assertSame($stored->runtime_state, $afterRead->runtime_state);
        $this->assertSame($stored->result, $afterRead->result);
    }

    public function test_read_recalculates_the_real_wait_without_advancing_an_overdue_action(): void
    {
        $clock = helm(GameClock::class);
        $created = wp_get_ability('helm/scan-route')->execute([
            'ship_id' => $this->ship->postId(), 'target_node_id' => $this->target,
        ]);
        $this->assertSame(300, $created['real_seconds_until_checkpoint']);
        $read = wp_get_ability('helm/get-action');
        $input = ['action_id' => $created['id']];
        $clock->changeSpeed(60);
        try {
            $fast = $read->execute($input);
            $this->assertSame(5, $fast['real_seconds_until_checkpoint']);
            $this->assertSame(60, $fast['clock']['speed']);
            Date::advanceTestNow(5);
            $due = $read->execute($input);
            $rest = rest_do_request('/helm/v1/actions/' . $created['id'])->get_data();
            $this->assertSame($due, $rest);
            $this->assertSame('2030-01-01T00:00:05.000+00:00', $due['clock']['server_time']);
            $this->assertSame('2030-01-01T00:05:00.000+00:00', $due['clock']['game_time']);
            $this->assertSame(0, $due['real_seconds_until_checkpoint']);
            $this->assertSame($created['deferred_until'], $due['deferred_until']);
            $this->assertSame($created['status'], $due['status']);
            $this->assertSame(0, $due['result']['progress']['completed_cycles']);
        } finally {
            Date::setTestNow('2030-01-01 00:00:00');
            $clock->changeSpeed(1);
        }
    }

    public function test_reads_public_action_and_rejects_other_players(): void
    {
        $this->setExpectedIncorrectUsage('WP_Ability::execute');
        $action = wp_get_ability('helm/scan-route')->execute(['ship_id' => $this->ship->postId(), 'target_node_id' => $this->target]);
        $read = wp_get_ability('helm/get-action');
        $this->assertEquals($action, $read->execute(['action_id' => $action['id']]));
        wp_set_current_user($this->other);
        $this->assertWPError($read->execute(['action_id' => $action['id']]));
        wp_set_current_user(0);
        $this->assertWPError($read->execute(['action_id' => $action['id']]));
    }
}
