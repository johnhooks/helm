<?php

declare(strict_types=1);

namespace Tests\Wpunit\Logging;

use DateTimeImmutable;
use Helm\Logging\ActionProcessor;
use Helm\Logging\Provider;
use Helm\Logging\ShipProcessor;
use Helm\lucatume\DI52\Container;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ShipLink;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\ShipFactory;
use Monolog\Level;
use Monolog\LogRecord;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\Support\WpunitTester;
use lucatume\WPBrowser\TestCase\WPTestCase;

/** @property WpunitTester $tester */
final class GameplayProcessorTest extends WPTestCase
{
    public function test_compact_and_detailed_records_freeze_before_flush_without_queries(): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $id = $this->tester->haveShip()->postId();
        $ship = helm(ShipFactory::class)->build($id);
        $action = new Action([
            'id' => 42,
            'ship_post_id' => $id,
            'type' => ActionType::Survey,
            'params' => ['focus' => 'system', 'token' => 'secret'],
            'result' => ['completed_cycles' => 0, 'discoveries' => [['key' => 'secret']]],
            'runtime_state' => ['private' => 'secret'],
        ]);
        $directory = sys_get_temp_dir() . '/helm-projection-' . uniqid();
        $previous = [];
        foreach (['HELM_LOG_DIR', 'HELM_LOG_LEVEL', 'HELM_LOG_DIAGNOSTICS', 'HELM_LOG_RUN_ID'] as $name) {
            $previous[$name] = getenv($name);
        }

        try {
            putenv('HELM_LOG_RUN_ID=flight-42');
            putenv('HELM_LOG_DIR=' . $directory);
            putenv('HELM_LOG_LEVEL=warning');
            foreach (['false', 'true'] as $setting) {
                putenv('HELM_LOG_DIAGNOSTICS=' . $setting);
                $container = new Container();
                (new Provider($container))->register();
                $logger = $container->get(LoggerInterface::class);
                $index = $setting === 'true' ? 2 : 0;
                $ship->getState()->node_id = 12;
                $queries = $wpdb->num_queries;
                $logger->debug('Ship {ship_id} action {action_id}', [
                    'ship' => $ship, 'action' => $action, 'checkpoint_at' => new DateTimeImmutable(),
                ]);
                $this->assertSame($queries, $wpdb->num_queries);
                $ship->getState()->node_id = 13;
                $action->result = ['completed_cycles' => 5];
                $logger->warning('flush');
                $logger->close();
                $lines = file(glob($directory . '/*.log')[0]);
                $record = json_decode($lines[$index], true, 512, JSON_THROW_ON_ERROR);
                $this->assertSame("Ship {$id} action 42", $record['message']);
                $this->assertStringNotContainsString('secret', $lines[$index]);
                $context = $record['context'];
                if ($setting === 'false') {
                    $this->assertArrayNotHasKey('run_id', $context);
                    $this->assertArrayNotHasKey('ship', $context);
                    $this->assertArrayNotHasKey('action', $context);
                } else {
                    $this->assertSame('flight-42', $context['run_id']);
                    $this->assertSame(12, $context['ship']['node_id']);
                    $this->assertArrayHasKey('core', $context['ship']['equipment']);
                    $this->assertSame(0, $context['action']['completed_cycles']);
                    $this->assertSame('system', $context['action']['focus']);
                }
                $action->result = ['completed_cycles' => 0];
            }
        } finally {
            foreach ($previous as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
            foreach (glob($directory . '/*.log') as $file) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function test_projection_failure_and_mismatched_ids_never_fall_back_to_raw_objects(): void
    {
        $ship = $this->createMock(ShipLink::class);
        $ship->method('getId')->willReturn(12);
        $ship->method('getState')->willThrowException(new RuntimeException('secret'));
        $action = new Action(['id' => 17, 'ship_post_id' => 13, 'type' => ActionType::Mine]);
        $record = new LogRecord(new DateTimeImmutable(), 'helm', Level::Debug, 'test', [
            'ship' => $ship, 'action' => $action, 'target' => $action,
        ]);
        $record = (new ShipProcessor(true))($record);
        $record = (new ActionProcessor(true))($record);
        $this->assertSame([
            'ship_id' => 12, 'ship_snapshot_error' => 'unavailable',
            'action_snapshot_error' => 'id_mismatch', 'target' => 17,
        ], $record->context);
    }
}
