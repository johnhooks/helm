<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\ScanFocus;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Actions\Mine\Params as MineParams;
use Helm\ShipLink\Actions\Mine\Result as MineResult;
use Helm\ShipLink\Actions\Salvage\Params as SalvageParams;
use Helm\ShipLink\Actions\Salvage\Result as SalvageResult;
use Helm\ShipLink\Actions\SystemScan\Params as ScanParams;
use Helm\ShipLink\Actions\SystemScan\Result as ScanResult;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Resources\ActionResource;
use lucatume\WPBrowser\TestCase\WPTestCase;

class SystemActionContractsTest extends WPTestCase
{
    public function test_params_capture_default_intent_and_keep_target_types_distinct(): void
    {
        $mine = MineParams::fromArray(['node_id' => 7, 'discovery_key' => 'v1:deposit:1']);
        $this->assertSame(['node_id' => 7, 'discovery_key' => 'v1:deposit:1', 'quantity' => 10], $mine->toArray());
        $this->assertSame($mine->toArray(), MineParams::fromArray($mine->toArray())->toArray());
        $this->assertSame(3, MineParams::fromArray(['node_id' => 7, 'discovery_key' => 'v1:deposit:1', 'quantity' => 3])->quantity);
        $this->assertSame(['node_id' => 7, 'discovery_key' => 'v1:wreck:1'], SalvageParams::fromArray(['node_id' => 7, 'discovery_key' => 'v1:wreck:1'])->toArray());
        $this->assertSame(['node_id' => 7, 'focus' => 'survey'], ScanParams::fromArray(['node_id' => 7])->toArray());
        $this->assertSame(ScanFocus::System, ScanParams::fromArray(['node_id' => 7, 'focus' => 'system'])->focus);
    }

    public function test_failed_results_preserve_common_rest_errors_and_zero_or_empty_outcomes(): void
    {
        $error = ErrorCode::ActionFailed->error('Operation failed.', ['status' => 500]);
        $expected = rest_convert_error_to_response($error)->get_data();
        $cases = [
            [ActionType::Mine, MineResult::class, ['power_cost' => 2.0, 'quantity' => 0, 'remaining_units' => 0]],
            [ActionType::Salvage, SalvageResult::class, ['power_cost' => 3.0, 'items' => []]],
            [ActionType::Survey, ScanResult::class, ['survey_work' => 0.0, 'discoveries' => []]],
        ];
        foreach ($cases as [$type, $resultClass, $facts]) {
            $action = new Action([
                'ship_post_id' => 123, 'type' => $type, 'params' => ['node_id' => 7],
                'created_at' => Date::now(), 'updated_at' => Date::now(),
            ]);
            $action->result = $facts;
            $action->fail($error);
            $action->result = $resultClass::fromArray($action->result)->toArray();
            $public = (new ActionResource($action, helm(GameClock::class)->sample()))->resolve();
            $this->assertSame('failed', $public['status']);
            $this->assertSame($expected, $public['result']['error']);
            foreach ($facts as $key => $value) {
                $this->assertSame($value, $public['result'][$key]);
            }
            $this->assertSame(['error' => $expected], $resultClass::fromArray(['error' => $expected])->toArray());
        }
    }
}
