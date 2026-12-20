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
            $id = ['type' => 'integer', 'minimum' => 1];
            $properties = ['ship_id' => $id, 'node_id' => $id];
            $required = $readonly ? ['ship_id'] : ['ship_id', 'node_id'];
            if ($name === 'mine-deposit' || $name === 'salvage-wreck') {
                $properties['discovery_key'] = ['type' => 'string', 'minLength' => 1];
                $required[] = 'discovery_key';
            }
            if ($name === 'survey-system') {
                $properties['focus'] = ['type' => 'string', 'enum' => ['survey', 'system'], 'default' => 'survey'];
            }
            if ($name === 'mine-deposit') {
                $properties['quantity'] = [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => Rules::MAX_MINING_UNITS,
                    'default' => Rules::MAX_MINING_UNITS,
                ];
            }
            wp_register_ability('helm/' . $name, [
                'label' => match ($name) {
                    'system-discoveries' => __('List system discoveries', 'helm'),
                    'survey-system' => __('Survey or scan a system', 'helm'),
                    'mine-deposit' => __('Mine a deposit', 'helm'),
                    default => __('Salvage a wreck', 'helm'),
                },
                'description' => implode(' ', match ($name) {
                    'system-discoveries' => [
                        __('Read your last observations. Pass node_id for another system.', 'helm'),
                        __('Check last_observed_at. Reserves and wreck status can be stale.', 'helm'),
                        __('Use last_observed_units for deposits, falling back to remaining_units.', 'helm'),
                        __('At your star, scans.system shows resource_work and salvage_work saved here.', 'helm'),
                        __('Rates measure work per game hour. Remote quotes are informational only.', 'helm'),
                        __('survey_complete covers planets and belts only.', 'helm'),
                    ],
                    'survey-system' => [
                        __('At your current node_id, focus=survey charts planets and belts, then ends.', 'helm'),
                        __('Use focus=system to find deposits and wrecks until stopped or out of power.', 'helm'),
                        __('Each star saves both searches even when you stop or leave. A survey is optional.', 'helm'),
                        __('Finding ore leaves wreck progress intact.', 'helm'),
                        __('At 1× salvage_rate the first wreck takes about 14.5 to 24 game hours at one star.', 'helm'),
                        __('Both searches share one power draw every five game minutes.', 'helm'),
                        __('Rapid reaches 2.5× initial draw, Standard and Endurance up to 2×.', 'helm'),
                        __('In Efficiency mode Endurance slows to stay within recharge.', 'helm'),
                        __('deferred_until is the next check. Use cancel-action before mining or salvaging.', 'helm'),
                    ],
                    'mine-deposit' => [
                        __('Mine a known deposit at your current node_id with an idle ship.', 'helm'),
                        __('Set quantity to the per-cycle limit of 1 to 10 units.', 'helm'),
                        __('Each game minute costs 2 MJ prepaid, even if stopped or contested.', 'helm'),
                        __('Mining repeats until stopped, depleted, exhausted or the next batch cannot fit.', 'helm'),
                        __('Recorded reserves can be stale. Check the result for ore actually recovered.', 'helm'),
                    ],
                    'salvage-wreck' => [
                        __('Recover equipment from a known wreck at your current node_id with an idle ship.', 'helm'),
                        __('Each game minute costs 3 MJ prepaid, even if stopped or contested.', 'helm'),
                        __('Recover one part per cycle until stopped, stripped, out of power or out of room.', 'helm'),
                        __('Another pilot can strip a recorded wreck. Check the result for recovered parts.', 'helm'),
                    ],
                }),
                'category' => 'helm',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => $required,
                    'additionalProperties' => false,
                ],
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
