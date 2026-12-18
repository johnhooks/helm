<?php

declare(strict_types=1);

namespace Tests\Wpunit\Rest;

use DateTimeImmutable;
use DateTimeZone;
use Helm\Core\ErrorCode;
use Helm\Database\Schema;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Navigation\NodeType;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use WP_REST_Request;

/**
 * @covers \Helm\Rest\EdgesController
 */
class EdgesControllerTest extends WPRestApiTestCase
{
    private UserEdgeRepository $userEdgeRepository;
    private EdgeRepository $edgeRepository;
    private NodeRepository $nodeRepository;
    private int $userId;

    public function set_up(): void
    {
        parent::set_up();

        $this->userEdgeRepository = helm(UserEdgeRepository::class);
        $this->edgeRepository = helm(EdgeRepository::class);
        $this->nodeRepository = helm(NodeRepository::class);

        $this->userId = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($this->userId);
    }

    public function tear_down(): void
    {
        Date::setTestNow(null);
        parent::tear_down();
    }

    private function createEdge(): int
    {
        $nodeA = $this->nodeRepository->create(0.0, 0.0, 0.0, NodeType::System);
        $nodeB = $this->nodeRepository->create(1.0, 0.0, 0.0, NodeType::System);
        return $this->edgeRepository->create($nodeA->id, $nodeB->id, 1.0)->id;
    }

    public function test_returns_401_when_not_logged_in(): void
    {
        wp_set_current_user(0);

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $response = rest_do_request($request);

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }

    public function test_failed_edge_read_returns_a_safe_error_instead_of_an_empty_collection(): void
    {
        global $wpdb;

        $table = Schema::table(Schema::TABLE_USER_EDGE);
        $fail = static fn (string $sql): string => str_replace($table, $table . '_missing', $sql);
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            $response = rest_do_request(new WP_REST_Request('GET', '/helm/v1/edges'));
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }

        $this->assertErrorResponse(ErrorCode::NavigationEdgeReadFailed->code(), $response, 500);
        $this->assertSame(__('Could not load your discovered routes.', 'helm'), $response->get_data()['message']);
        $this->assertArrayNotHasKey('X-WP-Total', $response->get_headers());
    }

    public function test_empty_list_still_carries_freshness_headers(): void
    {
        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertSame([], $response->get_data());
        $this->assertSame('0', $response->get_headers()['X-WP-Total']);
        $this->assertSame('0', $response->get_headers()['X-WP-TotalPages']);
        $this->assertSame('', $response->get_headers()['X-Helm-Edge-Last-Discovered']);
    }

    public function test_populated_list_returns_edges_and_headers(): void
    {
        $edgeA = $this->createEdge();
        $edgeB = $this->createEdge();

        Date::setTestNow(new DateTimeImmutable('2026-04-01 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edgeA);

        Date::setTestNow(new DateTimeImmutable('2026-04-19 12:34:56', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edgeB);

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $this->assertCount(2, $data);

        $first = $data[0];
        $this->assertArrayHasKey('id', $first);
        $this->assertArrayHasKey('node_a_id', $first);
        $this->assertArrayHasKey('node_b_id', $first);
        $this->assertArrayHasKey('distance', $first);
        $this->assertArrayHasKey('discovered_at', $first);

        $this->assertSame('2', $response->get_headers()['X-WP-Total']);
        $this->assertSame('1', $response->get_headers()['X-WP-TotalPages']);
        $this->assertSame(
            '2026-04-19T12:34:56+00:00',
            $response->get_headers()['X-Helm-Edge-Last-Discovered'],
        );
    }

    public function test_user_a_does_not_see_user_b_discoveries(): void
    {
        $edge = $this->createEdge();

        $otherUser = self::factory()->user->create(['role' => 'subscriber']);
        $this->userEdgeRepository->upsert($otherUser, $edge);

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertSame([], $response->get_data());
        $this->assertSame('0', $response->get_headers()['X-WP-Total']);
    }

    public function test_freshness_headers_only_count_current_user_discoveries(): void
    {
        $currentUserEdge = $this->createEdge();
        $otherUserEdgeA = $this->createEdge();
        $otherUserEdgeB = $this->createEdge();

        Date::setTestNow(new DateTimeImmutable('2026-04-01 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $currentUserEdge);

        $otherUser = self::factory()->user->create(['role' => 'subscriber']);

        Date::setTestNow(new DateTimeImmutable('2026-04-02 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($otherUser, $otherUserEdgeA);

        Date::setTestNow(new DateTimeImmutable('2026-04-03 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($otherUser, $otherUserEdgeB);

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertSame('1', $response->get_headers()['X-WP-Total']);
        $this->assertSame(
            '2026-04-01T00:00:00+00:00',
            $response->get_headers()['X-Helm-Edge-Last-Discovered'],
        );
    }

    public function test_paginates_with_per_page_argument(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->userEdgeRepository->upsert($this->userId, $this->createEdge());
        }

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $request->set_param('per_page', 2);
        $request->set_param('page', 2);
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertCount(2, $response->get_data());
        $this->assertSame('5', $response->get_headers()['X-WP-Total']);
        $this->assertSame('3', $response->get_headers()['X-WP-TotalPages']);
    }

    public function test_filters_by_included_edge_ids_for_current_user(): void
    {
        $edgeA = $this->createEdge();
        $edgeB = $this->createEdge();
        $edgeC = $this->createEdge();

        Date::setTestNow(new DateTimeImmutable('2026-04-01 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edgeA);

        Date::setTestNow(new DateTimeImmutable('2026-04-02 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edgeB);

        Date::setTestNow(new DateTimeImmutable('2026-04-03 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edgeC);

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $request->set_param('include', "{$edgeB},{$edgeA}");
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $ids = array_column($data, 'id');

        $this->assertCount(2, $data);
        $this->assertContains($edgeA, $ids);
        $this->assertContains($edgeB, $ids);
        $this->assertNotContains($edgeC, $ids);
        $this->assertSame('3', $response->get_headers()['X-WP-Total']);
        $this->assertSame('1', $response->get_headers()['X-WP-TotalPages']);
        $this->assertSame(
            '2026-04-03T00:00:00+00:00',
            $response->get_headers()['X-Helm-Edge-Last-Discovered'],
        );
    }

    public function test_include_freshness_headers_only_count_current_user_discoveries(): void
    {
        $edgeA = $this->createEdge();
        $edgeB = $this->createEdge();
        $otherUserEdge = $this->createEdge();

        Date::setTestNow(new DateTimeImmutable('2026-04-01 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edgeA);

        Date::setTestNow(new DateTimeImmutable('2026-04-02 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edgeB);

        $otherUser = self::factory()->user->create(['role' => 'subscriber']);

        Date::setTestNow(new DateTimeImmutable('2026-04-03 00:00:00', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($otherUser, $otherUserEdge);

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $request->set_param('include', (string) $edgeA);
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $this->assertCount(1, $data);
        $this->assertSame($edgeA, $data[0]['id']);
        $this->assertSame('2', $response->get_headers()['X-WP-Total']);
        $this->assertSame(
            '2026-04-02T00:00:00+00:00',
            $response->get_headers()['X-Helm-Edge-Last-Discovered'],
        );
    }

    public function test_include_returns_403_when_any_requested_edge_is_not_discovered_by_current_user(): void
    {
        $edgeA = $this->createEdge();
        $edgeB = $this->createEdge();

        $this->userEdgeRepository->upsert($this->userId, $edgeA);

        $otherUser = self::factory()->user->create(['role' => 'subscriber']);
        $this->userEdgeRepository->upsert($otherUser, $edgeB);

        $request = new WP_REST_Request('GET', '/helm/v1/edges');
        $request->set_param('include', "{$edgeA},{$edgeB}");
        $response = rest_do_request($request);

        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    public function test_head_returns_same_headers_as_get(): void
    {
        $edge = $this->createEdge();

        Date::setTestNow(new DateTimeImmutable('2026-04-19 12:34:56', new DateTimeZone('UTC')));
        $this->userEdgeRepository->upsert($this->userId, $edge);

        $headRequest = new WP_REST_Request('HEAD', '/helm/v1/edges');
        $headResponse = rest_do_request($headRequest);

        $this->assertSame(200, $headResponse->get_status());
        $this->assertSame([], $headResponse->get_data());
        $this->assertSame('1', $headResponse->get_headers()['X-WP-Total']);
        $this->assertSame(
            '2026-04-19T12:34:56+00:00',
            $headResponse->get_headers()['X-Helm-Edge-Last-Discovered'],
        );
    }
}
