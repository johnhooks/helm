<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\ActionSubmission;
use Helm\Abilities\Support\Schemas;
use Helm\Discovery\Systems\SystemExploration;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Actions\Mine\Rules;
use WP_Error;
use LogicException;

/** Player operations using the same permissions and action submission as the UI. */
final class ExploreSystem
{
    public function __construct(
        private readonly ActionSubmission $submission,
        private readonly PlayerPermissions $permissions,
        private readonly SystemExploration $exploration,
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
                $properties['focus'] = ['type' => 'string', 'enum' => ['survey', 'system'], 'default' => 'survey'];
            }
            if ($name === 'mine-deposit') {
                $properties['quantity'] = ['type' => 'integer', 'minimum' => 1, 'maximum' => Rules::MAX_MINING_UNITS, 'default' => Rules::MAX_MINING_UNITS];
            }
            wp_register_ability('helm/' . $name, [
                'label' => match ($name) {
                    'system-discoveries' => __('List system discoveries', 'helm'),
                    'survey-system' => __('Survey or scan a system', 'helm'),
                    'mine-deposit' => __('Mine a deposit', 'helm'),
                    default => __('Salvage a wreck', 'helm'),
                },
                'description' => $readonly
                    ? 'Read only your recorded system discoveries. node_id can select a previously surveyed system. Use last_observed_units or the original remaining_units for deposits. last_observed_at dates the reading. Recorded quantities and wreck status can be stale. Local scan quotes include retained work and current power. Remote quotes are informational only.'
                    : 'Operate at your ship’s current node_id. The survey focus charts planets and belts and fulfills automatically when system structure is complete. The system focus searches for deposits and wrecks together until stopped or depleted. Work builds every five minutes. Both searches share one power draw. At full depth, Rapid draws 2.5 times its initial rate. Standard and Endurance draw up to twice their initial rate. In Efficiency mode, Endurance slows the scan as needed to stay within recharge. The read-only discovery response includes private survey_complete. deferred_until is the next update, not completion. Stop through cancel-action; earned work and discoveries remain. Mining and salvage repeat in 60-second cycles until stopped, exhausted, unavailable, cargo full, or unable to power another cycle. Each cycle is prepaid (mining 2 MJ, salvage 3 MJ), including an unfinished or contested cycle. Mining quantity is the per-cycle limit, up to ten units; salvage transfers one existing component per cycle. Results accumulate actual acquisitions, and each checkpoint rechecks locked shared availability. A busy ship cannot start another action. Do not blindly retry submissions. Recorded availability may be stale.',
                'category' => 'helm',
                'input_schema' => ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false],
                'output_schema' => $readonly ? Schemas::systemExploration() : Schemas::action(),
                'permission_callback' => [$this->permissions, 'ship'],
                'execute_callback' => fn (array $input): array|WP_Error => $this->execute($name, $input),
                'meta' => ['show_in_rest' => true, 'public' => true, 'mcp' => ['public' => true],
                    'annotations' => ['readonly' => $readonly, 'destructive' => !$readonly, 'idempotent' => $readonly]],
            ]);
        }
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(string $name, array $input): array|WP_Error
    {
        if ($name === 'system-discoveries') {
            return $this->exploration->forShip(
                (int) $input['ship_id'],
                isset($input['node_id']) ? (int) $input['node_id'] : null,
            );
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
