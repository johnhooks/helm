<?php

declare(strict_types=1);

namespace Tests\Wpunit\Ships;

use Helm\Ships\ShipPost;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/**
 * @covers \Helm\Ships\ShipPost
 *
 * @property WpunitTester $tester
 */
class ShipPostTest extends WPTestCase
{
    public function test_find_for_user_returns_ship(): void
    {
        $userId = $this->factory()->user->create();
        $shipPost = $this->tester->haveShipPost(['ownerId' => $userId]);

        $found = ShipPost::findForUser($userId);

        $this->assertNotNull($found);
        $this->assertSame($shipPost->postId(), $found->postId());
    }

    public function test_find_for_user_returns_null_for_user_without_ship(): void
    {
        $userId = $this->factory()->user->create();

        $found = ShipPost::findForUser($userId);

        $this->assertNull($found);
    }

    public function test_find_for_user_filters_owners_before_selecting_the_latest_ship(): void
    {
        $firstUser = $this->factory()->user->create();
        $secondUser = $this->factory()->user->create();
        $emptyUser = $this->factory()->user->create();
        $this->tester->haveShipPost(['ownerId' => $firstUser]);
        $firstShip = $this->tester->haveShipPost(['ownerId' => $firstUser]);
        $secondShip = $this->tester->haveShipPost(['ownerId' => $secondUser]);
        $this->tester->haveShipPost(['ownerId' => 0]);

        $this->assertSame($firstShip->postId(), ShipPost::findForUser($firstUser)?->postId());
        $this->assertSame($secondShip->postId(), ShipPost::findForUser($secondUser)?->postId());
        $this->assertNull(ShipPost::findForUser($emptyUser));
    }
}
