<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions\Jump;

use Helm\Lib\Date;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\RandomSource;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\ShipLink\Actions\Jump\DriveWatch;
use Helm\ShipLink\Actions\Jump\Resolver;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\ShipFactory;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class DriveWatchTest extends WPTestCase
{
    public function test_transfer_sample_is_private_and_sealed(): void
    {
        $this->tester->haveOrigin();
        $start = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'START']))->id;
        $finish = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'END']))->id;
        $edge = helm(EdgeRepository::class)->create($start, $finish, 3);
        helm(UserEdgeRepository::class)->upsert(1, $edge->id);

        $ship = $this->tester->haveShip(['node_id' => $start, 'core_life' => 1000]);
        $sister = $this->tester->haveShip(['node_id' => $start]);
        $pilot = self::factory()->user->create();
        $origin = $this->tester->haveShip(['node_id' => $start, 'ownerId' => $pilot])->postId();
        $arrival = $this->tester->haveShip(['node_id' => $finish, 'ownerId' => 3])->postId();
        $miss = $this->tester->haveShip(['node_id' => $finish, 'ownerId' => 4])->postId();
        $random = new class implements RandomSource {
            public int $calls = 0;

            public function next(): float
            {
                return ++$this->calls <= 4 ? 0.1 : 1;
            }
        };
        $watch = new DriveWatch($random);
        $resolver = new Resolver($watch);
        $action = new Action([
            'id' => 914,
            'ship_post_id' => $ship->postId(),
            'type' => ActionType::Jump,
            'deferred_until' => Date::fromString('2026-04-04 02:00:00'),
            'params' => ['from_node_id' => $start, 'target_node_id' => $finish, 'route' => [$edge->id]],
        ]);

        $jumper = helm(ShipFactory::class)->build($ship->postId());
        Date::withTestNow('2026-04-04 01:59:59', static fn () => $resolver->handle($action, $jumper));
        $this->assertSame(0, $random->calls);
        $core = $jumper->getLoadout()->core()->component();
        $core->life = 0;
        try {
            Date::withTestNow('2026-04-04 03:00:00', static fn () => $resolver->handle($action, $jumper));
            $this->fail('Expected insufficient core.');
        } catch (ActionException) {
            $this->assertSame(0, $random->calls);
        }
        $core->life = 1000;
        Date::withTestNow('2026-04-04 03:00:00', static fn () => $resolver->handle($action, $jumper));
        $watch->record(914, 0, 1, $start, $finish);
        $this->assertSame(6, $random->calls);
        $this->assertSame([], DriveWatch::history(1, $sister->postId()));
        $this->assertSame([], DriveWatch::history(4, $miss));
        $this->assertSame([], DriveWatch::history(1, $origin));
        $this->assertSame([['local_node' => $finish, 'observed_at' => '2026-04-04T03:00:00+00:00']], DriveWatch::history(3, $arrival));

        wp_set_current_user($pilot);
        $response = rest_do_request('/helm/v1/ships/' . $origin . '/observations');
        $this->assertSame([['local_node' => $start, 'observed_at' => '2026-04-04T03:00:00+00:00']], $response->get_data());
        $this->assertSame(403, rest_do_request('/helm/v1/ships/' . $ship->postId() . '/observations')->get_status());
    }

    public function test_pulse_and_release(): void
    {
        $this->assertSame(0.0, DriveWatch::chance(true, 120));
        $this->assertGreaterThan(0, DriveWatch::chance(true, 0));
        $this->assertGreaterThan(DriveWatch::chance(false, 240), DriveWatch::chance(false, 30));
        $this->assertLessThan(1, DriveWatch::chance(false, 0));
    }
}
