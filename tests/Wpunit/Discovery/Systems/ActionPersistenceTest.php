<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Database\Schema;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Lib\Date;
use Helm\ShipLink\ActionCancellation;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ShipFactory;
use Helm\ShipLink\Components\PowerMode;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class ActionPersistenceTest extends WPTestCase
{
    public function tear_down(): void
    {
        Date::setTestNow();
        parent::tear_down();
    }

    public function test_checkpoint_rebuilds_the_ship_after_acquiring_its_state_lock(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'LOCKED_SNAPSHOT']);
        $node = $this->tester->getNodeForStar($star);
        $ship = $this->tester->haveShip(['node_id' => $node->id]);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $node->id]);
        $initialRate = $action->result['work_per_hour'];
        $states = helm(ShipStateRepository::class);
        $changed = false;
        // Model a mode change committed after the action was loaded, before its state lock.
        $changeMode = static function (string $sql) use ($states, $ship, &$changed): string {
            if (!$changed && str_contains($sql, 'SELECT current_action_id') && str_contains($sql, 'FOR UPDATE NOWAIT')) {
                $changed = true;
                $state = $states->find($ship->postId());
                $state->power_mode = PowerMode::Overdrive;
                $states->update($state);
            }
            return $sql;
        };
        add_filter('query', $changeMode);
        try {
            $resolved = Date::withTestNow($action->deferred_until, fn () => helm(ActionResolver::class)->resolve($action->id));
        } finally {
            remove_filter('query', $changeMode);
        }
        $this->assertTrue($changed);
        $this->assertEqualsWithDelta($initialRate * 1.3, $resolved->result['work_per_hour'], 0.000001);
        $this->assertSame(PowerMode::Overdrive, $states->find($ship->postId())->power_mode);
    }

    /** @dataProvider failedWrites */
    public function test_failed_checkpoint_write_rolls_back_awards_and_depletion(string $tableName): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'WRITE_REVIEW', 'name' => 'Write review']);
        $node = $this->tester->getNodeForStar($star);
        $post = $this->tester->haveShip(['node_id' => $node->id]);
        $repo = helm(DiscoveryRepository::class);
        $repo->addScanWork($post->ownerId(), $node->id, 'resources', 20);
        $factory = helm(ActionFactory::class);
        $resolver = helm(ActionResolver::class);
        $scan = $factory->create($post->postId(), ActionType::Survey, ['node_id' => $node->id, 'focus' => 'system']);
        Date::setTestNow($scan->deferred_until);
        $scan = $resolver->resolve($scan->id);
        helm(ActionCancellation::class)->cancel($scan->id);
        $before = $repo->deposit($node->id, $scan->result['discoveries'][0]['key']);
        $action = $factory->create($post->postId(), ActionType::Mine, ['node_id' => $node->id, 'discovery_key' => $scan->result['discoveries'][0]['key']]);
        Date::setTestNow($action->deferred_until);
        $table = Schema::table($tableName);
        $failed = false;
        $breakWrite = static function (string $sql) use ($table, &$failed): string {
            if (!$failed && str_starts_with($sql, "UPDATE `{$table}`")) {
                $failed = true;
                return 'INVALID INJECTED CHECKPOINT WRITE';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $breakWrite);
        try {
            $resolver->resolve($action->id);
            $this->fail('A failed write must reject the checkpoint.');
        } catch (ActionException $expected) {
            $this->assertNotNull($expected->getPrevious());
        } finally {
            remove_filter('query', $breakWrite);
            $wpdb->suppress_errors($previous);
        }
        $this->assertTrue($failed);
        $stored = helm(ActionRepository::class)->find($action->id);
        $this->assertSame(ActionStatus::Failed, $stored->status);
        $this->assertSame(0, $stored->result['quantity'] ?? 0);
        $ship = helm(ShipFactory::class)->build($post->postId());
        $this->assertSame(0, $ship->cargo()->total());
        $this->assertSame($before, $repo->deposit($node->id, $scan->result['discoveries'][0]['key']));
        $this->assertNull(helm(ShipStateRepository::class)->find($post->postId())->current_action_id);
    }

    /** @return array<string, array{string}> */
    public static function failedWrites(): array
    {
        return [
            'action result' => [Schema::TABLE_SHIP_ACTIONS],
            'ship state after award' => [Schema::TABLE_SHIP_STATE],
        ];
    }
}
