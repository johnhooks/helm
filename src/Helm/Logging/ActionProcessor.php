<?php

declare(strict_types=1);

namespace Helm\Logging;

use Helm\ShipLink\Models\Action;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Throwable;

/** Keep command payloads, private bookkeeping and accumulated history out of logs. */
final readonly class ActionProcessor implements ProcessorInterface
{
    public function __construct(private bool $detailed)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $record->context;
        foreach ($context as $key => $action) {
            if (!$action instanceof Action) {
                continue;
            }

            unset($context[$key]);
            try {
                if ($key !== 'action') {
                    $context[$key] = $action->id;
                    continue;
                }
                if (
                    (isset($context['action_id']) && $context['action_id'] !== $action->id)
                    || (isset($context['ship_id']) && $context['ship_id'] !== $action->ship_post_id)
                ) {
                    $context['action_snapshot_error'] = 'id_mismatch';
                    continue;
                }

                $context['action_id'] = $action->id;
                $context['ship_id'] = $action->ship_post_id;
                if ($this->detailed) {
                    $context['action'] = self::snapshot($action);
                }
            } catch (Throwable) {
                $context['action_snapshot_error'] = 'unavailable';
            }
        }
        return $record->with(context: $context);
    }

    /** @return array<string, mixed> */
    public static function snapshot(Action $action): array
    {
        $fields = [
            'type' => $action->type->value,
            'status' => $action->status->value,
            'created_at' => $action->created_at?->format(DATE_ATOM),
            'deferred_until' => $action->deferred_until?->format(DATE_ATOM),
            'processing_at' => $action->processing_at?->format(DATE_ATOM),
            'retry_at' => $action->retry_at?->format(DATE_ATOM),
            'attempts' => $action->attempts,
        ];
        foreach (['node_id', 'from_node_id', 'source_node_id', 'target_node_id', 'quantity'] as $key) {
            if (is_int($action->params[$key] ?? null)) {
                $fields[$key] = $action->params[$key];
            }
        }
        $focus = $action->params['focus'] ?? null;
        if (in_array($focus, ['survey', 'system'], true)) {
            $fields['focus'] = $focus;
        }
        $intensity = $action->params['intensity'] ?? null;
        if (in_array($intensity, ['economy', 'normal', 'fast'], true)) {
            $fields['intensity'] = $intensity;
        }
        foreach (['completed_cycles', 'spent_power', 'resource_work', 'salvage_work', 'survey_work', 'power_cost', 'power_per_hour', 'sustained'] as $key) {
            $value = $action->result[$key] ?? null;
            if (is_float($value) || is_int($value) || is_bool($value)) {
                $fields[$key] = $value;
            }
        }
        foreach (['work', 'missedSweeps', 'completed', 'spent', 'powerPerHour', 'resourceRate', 'salvageRate'] as $key) {
            $value = $action->runtime_state[$key] ?? null;
            if (is_float($value) || is_int($value) || is_bool($value)) {
                $fields['runtime'][$key] = $value;
            }
        }
        $reason = $action->result['stop_reason'] ?? null;
        if (is_string($reason) && preg_match('/^[a-z_]{1,48}$/D', $reason) === 1) {
            $fields['stop_reason'] = $reason;
        }
        return $fields;
    }
}
