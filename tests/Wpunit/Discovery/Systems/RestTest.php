<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Abilities\Support\Schemas;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionType;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Lib\Date;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Contracts\ActionRepository;
use WP_Error;

/** @property WpunitTester $tester */
class RestTest extends WPRestApiTestCase
{
    public function test_discoveries_endpoint_requires_ownership_and_does_not_reveal_another_pilots_knowledge(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $star = $this->tester->haveStar(['id' => 'REST_PROTO']);
        $nodeId = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $nodeId]);
        $otherShip = $this->tester->haveShip(['ownerId' => $other, 'node_id' => $nodeId]);
        $this->tester->fakeEventDispatcher([ActionFactory::class, ActionResolver::class]);
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $ability = wp_get_ability('helm/system-discoveries');
        $input = ['ship_id' => $ship->postId(), 'node_id' => $nodeId];
        wp_set_current_user(0);
        $this->assertSame('rest_not_logged_in', $ability->check_permissions($input)->get_error_code());
        $this->assertSame(401, rest_do_request($request)->get_status());
        wp_set_current_user($other);
        $this->assertSame(403, rest_do_request($request)->get_status());
        $this->assertSame('rest_forbidden', $ability->check_permissions($input)->get_error_code());
        wp_set_current_user($owner);
        $response = rest_do_request($request);
        $this->assertSame([], $response->get_data()['discoveries']);
        $this->assertSame('private, no-store', $response->get_headers()['Cache-Control']);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $nodeId]);
        helm(DiscoveryRepository::class)->addScanWork($owner, $nodeId, 'survey', 1.0);
        Date::withTestNow($action->deferred_until, fn () => helm(ActionResolver::class)->resolve($action->id));
        $data = rest_do_request($request)->get_data();
        $this->assertNotEmpty($data['discoveries']);
        $this->assertSame($data, $ability->execute($input));
        $this->assertTrue(rest_validate_value_from_schema($data, Schemas::systemExploration()));
        wp_set_current_user($other);
        $otherRequest = new WP_REST_Request('GET', '/helm/v1/ships/' . $otherShip->postId() . '/exploration');
        $this->assertSame([], rest_do_request($otherRequest)->get_data()['discoveries']);
        $this->assertSame([], $ability->execute(['ship_id' => $otherShip->postId()])['discoveries']);
    }

    public function test_read_only_quotes_match_action_launch_without_creating_state_or_actions(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'QUOTE_REVIEW']);
        $nodeId = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['node_id' => $nodeId]);
        wp_set_current_user($ship->ownerId());
        $stateRepository = helm(ShipStateRepository::class);
        $stateBefore = $stateRepository->find($ship->postId())->toArray();
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $data = rest_do_request($request)->get_data();
        $this->assertEquals($stateBefore, $stateRepository->find($ship->postId())->toArray());
        $this->assertSame([], $data['discoveries']);
        $this->assertSame(10, $data['operations']['mine']['max_quantity']);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $nodeId]);
        foreach ($data['operations']['survey'] as $key => $value) {
            $this->assertSame($value, $action->result[$key]);
        }
        $this->assertCount(3, $data['scans']);
        $this->assertArrayNotHasKey('duration_seconds', $data['scans']['survey']);
    }

    public function test_survey_completion_is_private_and_does_not_reveal_hidden_points_of_interest(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $star = $this->tester->haveStar(['id' => 'REST_SURVEY_COMPLETE']);
        $node = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $node]);
        $otherShip = $this->tester->haveShip(['ownerId' => $other, 'node_id' => $node]);
        wp_set_current_user($owner);
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $this->assertFalse(rest_do_request($request)->get_data()['survey_complete']);
        helm(DiscoveryRepository::class)->addScanWork($owner, $node, 'survey', 20.0);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $node]);
        Date::withTestNow($action->deferred_until, fn () => helm(ActionResolver::class)->resolve($action->id));
        $data = rest_do_request($request)->get_data();
        $this->assertTrue($data['survey_complete']);
        foreach ($data['discoveries'] as $find) {
            $this->assertContains($find['kind'], ['planet', 'belt']);
        }
        wp_set_current_user($other);
        $otherRequest = new WP_REST_Request('GET', '/helm/v1/ships/' . $otherShip->postId() . '/exploration');
        $this->assertFalse(rest_do_request($otherRequest)->get_data()['survey_complete']);
    }

    public function test_scan_preview_matches_launch_and_does_not_create_or_mutate_an_action(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'SYSTEM_PREVIEW']);
        $node = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        helm(DiscoveryRepository::class)->addScanWork($ship->ownerId(), $node, 'resources', 4.0);
        $states = helm(ShipStateRepository::class);
        $before = $states->find($ship->postId())->toArray();
        $actions = helm(ActionRepository::class);
        $count = $actions->count();
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/actions/system-scan-preview');
        $request->set_param('node_id', $node);
        $request->set_param('focus', 'resources');
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $this->assertSame('private, no-store', $response->get_headers()['Cache-Control']);
        $preview = $response->get_data();
        $this->assertSame($count, $actions->count());
        $this->assertEquals($before, $states->find($ship->postId())->toArray());
        $this->assertEquals(4.0, $preview['retained_work']);
        $this->assertEquals(100.0, $preview['initial_power']);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $node, 'focus' => 'resources']);
        foreach (['continuous', 'cycle_seconds', 'work_per_hour', 'power_per_hour'] as $field) {
            $this->assertSame($preview[$field], $action->result[$field]);
        }
    }

    public function test_scan_preview_requires_owner_and_the_actual_system(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $star = $this->tester->haveStar(['id' => 'SYSTEM_PREVIEW_PERMISSIONS']);
        $node = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $node]);
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/actions/system-scan-preview');
        $request->set_param('node_id', $node + 1);
        wp_set_current_user($other);
        $this->assertSame(403, rest_do_request($request)->get_status());
        wp_set_current_user($owner);
        $this->assertSame(422, rest_do_request($request)->get_status());
        $request->set_param('node_id', $node);
        $request->set_param('focus', 'mine');
        $this->assertSame(400, rest_do_request($request)->get_status());
    }

    public function test_ability_submission_uses_real_ship_actions_and_rejects_busy_ship(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'ABILITY_PROTO']);
        $nodeId = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['node_id' => $nodeId]);
        wp_set_current_user($ship->ownerId());
        $ability = wp_get_ability('helm/survey-system');
        $input = ['ship_id' => $ship->postId(), 'node_id' => $nodeId];
        $this->assertTrue($ability->check_permissions($input));
        $action = $ability->execute($input);
        $this->assertIsArray($action);
        $this->assertSame('survey', $action['type']);
        $this->assertSame('pending', $action['status']);
        $this->assertArrayNotHasKey('runtime_state', $action);
        $this->assertInstanceOf(WP_Error::class, $ability->execute($input));
    }
}
