<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Core\ErrorCode;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionType;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
final class PlayerPermissionsTest extends WPTestCase
{
    public function test_ownership_is_checked_on_each_call_even_for_administrators(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $admin = self::factory()->user->create(['role' => 'administrator']);
        $star = $this->tester->haveStar(['id' => 'PERMISSIONS']);
        $node = $this->tester->getNodeForStar($star);
        $ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $node->id]);
        wp_set_current_user($owner);
        $this->tester->fakeEventDispatcher([ActionFactory::class]);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $node->id]);

        $checks = [
            'ship_id' => [
                $ship->postId(),
                ['inspect-ship', 'list-scan-targets', 'plan-route', 'jump', 'scan-route', 'list-actions',
                    'system-discoveries', 'survey-system', 'mine-deposit', 'salvage-wreck'],
            ],
            'action_id' => [$action->id, ['get-action', 'cancel-action']],
        ];
        foreach ($checks as $key => [$id, $names]) {
            foreach ($names as $name) {
                $ability = wp_get_ability('helm/' . $name);
                $input = [$key => $id];
                wp_set_current_user($owner);
                self::assertTrue($ability->check_permissions($input), $name);
                wp_set_current_user($admin);
                self::assertSame('rest_forbidden', $ability->check_permissions($input)->get_error_code(), $name);
                wp_set_current_user(0);
                self::assertSame('rest_not_logged_in', $ability->check_permissions($input)->get_error_code(), $name);
            }
        }
    }

    public function test_permission_checks_report_missing_ids_before_execution(): void
    {
        self::assertSame(
            ErrorCode::InputShipIdRequired->code(),
            wp_get_ability('helm/inspect-ship')->check_permissions()->get_error_code()
        );
        self::assertSame(
            ErrorCode::InputActionIdRequired->code(),
            wp_get_ability('helm/cancel-action')->check_permissions([])->get_error_code()
        );
    }
}
