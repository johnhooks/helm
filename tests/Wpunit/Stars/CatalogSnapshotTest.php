<?php

declare(strict_types=1);

namespace Tests\Wpunit\Stars;

use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Navigation\Node;
use Helm\Navigation\NodeType;
use Helm\Stars\CatalogSnapshot;
use lucatume\WPBrowser\TestCase\WPTestCase;

final class CatalogSnapshotTest extends WPTestCase
{
    private const FIXTURES = __DIR__ . '/../../_data/fixtures/star-catalog/';

    public function test_snapshot_matches_shared_fixtures_regardless_of_input_order(): void
    {
        foreach (['v1', 'empty'] as $name) {
            $expected = json_decode(file_get_contents(self::FIXTURES . $name . '.expected.json'), true, flags: JSON_THROW_ON_ERROR);
            $nodes = [];
            foreach (array_reverse($expected['nodes']) as $row) {
                $nodes[] = new Node(
                    $row['id'],
                    $row['x'],
                    $row['y'],
                    $row['z'],
                    NodeType::System,
                    createdAt: $row['created_at'],
                );
            }
            $groups = [];
            foreach (array_reverse($expected['stars']) as $star) {
                $groups[$star['node_id']][] = $star;
            }
            $snapshot = CatalogSnapshot::encode($nodes, $groups);
            self::assertSame(file_get_contents(self::FIXTURES . $name . '.json'), $snapshot->json);
            self::assertSame($expected['manifest'], $snapshot->manifest());
        }
    }

    public function test_serialization_preserves_measurements_and_restores_site_precision(): void
    {
        $node = new Node(7, 0, 0, 0, NodeType::System);
        $data = json_decode(file_get_contents(self::FIXTURES . 'v1.expected.json'), true, flags: JSON_THROW_ON_ERROR);
        $star = ['radius' => 1.2345] + $data['stars'][0];
        $original = ini_get('serialize_precision');
        $digest = null;
        try {
            foreach (['-1', '0', '3', '17'] as $precision) {
                self::assertNotFalse(ini_set('serialize_precision', $precision));
                $snapshot = CatalogSnapshot::encode([$node], [7 => [$star]]);
                self::assertSame($precision, ini_get('serialize_precision'));
                $decoded = json_decode($snapshot->json, true, flags: JSON_THROW_ON_ERROR);
                self::assertSame($star['radius'], $decoded['stars'][0][5]);
                $digest ??= $snapshot->manifest()['sha256'];
                self::assertSame($digest, $snapshot->manifest()['sha256']);
            }

            try {
                CatalogSnapshot::encode([$node], [7 => [['title' => "\xff"] + $star]]);
                self::fail('Expected invalid UTF-8 to be rejected.');
            } catch (HelmException $error) {
                self::assertSame(ErrorCode::StarCatalogInvalid, $error->errorCode);
                self::assertSame(500, $error->errorCode->httpStatus());
                self::assertSame('17', ini_get('serialize_precision'));
            }
        } finally {
            ini_set('serialize_precision', $original);
        }
    }

    public function test_rejects_non_system_nodes_lossy_coordinates_and_invalid_references(): void
    {
        $node = new Node(7, 0, 0, 0, NodeType::System);
        $data = json_decode(file_get_contents(self::FIXTURES . 'v1.expected.json'), true, flags: JSON_THROW_ON_ERROR);
        $star = $data['stars'][0];
        $cases = [
            [[new Node(1, 0, 0, 0, NodeType::Waypoint)], []],
            [[new Node(1, 0.00001, 0, 0, NodeType::System)], []],
            [[new Node(1, 0, 0, 0, NodeType::System, createdAt: '2026-02-30 01:00:00')], []],
            [[new Node(1, 0, 0, 0, NodeType::System, createdAt: "2026-02-01\0 01:00:00")], []],
            [[new Node(9007199254740992, 0, 0, 0, NodeType::System)], []],
            [[$node, $node], []],
            [[], [7 => [$star]]],
            [[$node], [7 => [$star, $star]]],
            [[$node], [7 => [['node_id' => 2] + $star]]],
            [[$node], [7 => [['x' => -1.23456] + $star]]],
            [[$node], [7 => [['mass' => INF] + $star]]],
        ];
        foreach ($cases as [$nodes, $groups]) {
            try {
                CatalogSnapshot::encode($nodes, $groups);
                self::fail('Expected the catalog to be rejected.');
            } catch (HelmException $error) {
                self::assertSame(ErrorCode::StarCatalogInvalid, $error->errorCode);
            }
        }
    }
}
