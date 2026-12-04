<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\ActionSubmission;
use Helm\Abilities\Support\Schemas;
use Helm\Rest\ExplorationController;
use Helm\Rest\ShipActionsController;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Actions\Mine\Rules;
use WP_Error;
use WP_REST_Request;
use LogicException;

/** Player operations using the same permissions and action submission as the UI. */
final class ExploreSystem
{
    public function __construct(
        private readonly ActionSubmission $submission,
        private readonly ShipActionsController $permissions,
        private readonly ExplorationController $exploration,
    ) {
    }

    public function register(): void
    {
        foreach (['system-discoveries', 'survey-system', 'mine-deposit', 'salvage-wreck'] as $name) {
            $readonly = $name === 'system-discoveries';
            $properties = ['ship_id' => ['type' => 'integer', 'minimum' => 1], 'node_id' => ['type' => 'integer', 'minimum' => 1]];
            $required = $readonly ? ['ship_id'] : ['ship_id', 'node_id'];
            if ($name === 'mine-deposit' || $name === 'salvage-wreck') {
                $properties['discovery_key'] = ['type' => 'string', 'minLength' => 1];
                $required[] = 'discovery_key';
            }
            if ($name === 'survey-system') {
                $properties['focus'] = ['type' => 'string', 'enum' => ['survey', 'resources', 'salvage'], 'default' => 'survey'];
            }
            if ($name === 'mine-deposit') {
                $properties['quantity'] = ['type' => 'integer', 'minimum' => 1, 'maximum' => Rules::MAX_MINING_UNITS, 'default' => Rules::MAX_MINING_UNITS];
            }
            wp_register_ability('helm/' . $name, [
                'label' => match ($name) {
                    'system-discoveries' => __('List system discoveries', 'helm'),
                    'survey-system' => __('Survey a system', 'helm'),
                    'mine-deposit' => __('Mine a deposit', 'helm'),
                    default => __('Salvage a wreck', 'helm'),
                },
                'description' => $readonly
                    ? 'Read only your recorded system discoveries. node_id can select a previously surveyed system. Observed availability is historical.'
                    : 'Operate at your ship’s current node_id. The survey focus charts planets and belts and fulfills automatically when system structure is complete. Resource and salvage focuses search continuously until stopped or depleted; work builds every five minutes and power draw rises with depth. The read-only discovery response includes private survey_complete. deferred_until is the next update, not completion. Stop through cancel-action; earned work and discoveries remain. Mining and salvage repeat in 60-second cycles until stopped, exhausted, unavailable, cargo full, or unable to power another cycle. Each cycle is prepaid (mining 2 MJ, salvage 3 MJ), including an unfinished or contested cycle. Mining quantity is the per-cycle limit, up to ten units; salvage transfers one existing component per cycle. Results accumulate actual acquisitions, and each checkpoint rechecks locked shared availability. A busy ship cannot start another action. Do not blindly retry submissions. Recorded availability may be stale.',
                'category' => 'helm',
                'input_schema' => ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false],
                'output_schema' => $readonly ? Schemas::systemExploration() : Schemas::action(),
                'permission_callback' => [$this, 'canExecute'],
                'execute_callback' => fn (array $input): array|WP_Error => $this->execute($name, $input),
                'meta' => ['show_in_rest' => true, 'public' => true, 'mcp' => ['public' => true],
                    'annotations' => ['readonly' => $readonly, 'destructive' => !$readonly, 'idempotent' => $readonly]],
            ]);
        }
    }

    /** @param array<string, mixed> $input */
    public function canExecute(array $input): bool|WP_Error
    {
        /** @var WP_REST_Request<array<string, mixed>> $request */
        $request = new WP_REST_Request();
        $request->set_param('id', (int) ($input['ship_id'] ?? 0));
        return $this->permissions->permissions($request);
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(string $name, array $input): array|WP_Error
    {
        if ($name === 'system-discoveries') {
            /** @var WP_REST_Request<array<string, mixed>> $request */
            $request = new WP_REST_Request();
            $request->set_param('id', $input['ship_id']);
            if (isset($input['node_id'])) {
                $request->set_param('node_id', $input['node_id']);
            }
            $response = $this->exploration->show($request);
            return is_wp_error($response) ? $response : $response->get_data();
        }
        $type = match ($name) {
            'survey-system' => ActionType::Survey,
            'mine-deposit' => ActionType::Mine,
            'salvage-wreck' => ActionType::Salvage,
            default => throw new LogicException('Unknown exploration operation.'),
        };
        $shipId = (int) $input['ship_id'];
        unset($input['ship_id']);
        return $this->submission->submit($shipId, $type, $input);
    }
}
