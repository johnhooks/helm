<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Celestials\CelestialService;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Contracts\LoadoutFactory;
use Helm\ShipLink\Actions\Mine\Rules as MineRules;
use Helm\ShipLink\Actions\Salvage\Rules as SalvageRules;
use Helm\ShipLink\Actions\SystemScan\Rules as ScanRules;
use Helm\ShipLink\ShipFactory;
use Helm\Ships\ShipPost;
use Helm\Core\ErrorCode;
use Helm\Navigation\Contracts\UserNodeRepository;
use WP_Error;

/** Private discoveries and current operation quotes for an authorized ship. */
final class SystemExploration
{
    public function __construct(
        private readonly DiscoveryRepository $discoveries,
        private readonly DiscoveryService $systemDiscoveries,
        private readonly ShipStateRepository $states,
        private readonly UserNodeRepository $nodes,
        private readonly CelestialService $celestials,
        private readonly ShipFactory $ships,
        private readonly LoadoutFactory $loadouts,
        private readonly MineRules $mineRules,
        private readonly SalvageRules $salvageRules,
        private readonly ScanRules $scanRules,
    ) {
    }

    /** @return array<string, mixed>|WP_Error */
    public function forShip(int $shipId, ?int $nodeId = null): array|WP_Error
    {
        $userId = get_current_user_id();
        $identity = ShipPost::fromId($shipId);
        $state = $this->states->find($shipId);
        if ($identity === null || $state === null) {
            return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
        }
        $ship = $this->ships->buildFromParts($identity, $state, $this->loadouts->build($shipId));
        $current = $state->node_id;
        $nodeId ??= (int) $current;
        if ($this->nodes->get($userId, $nodeId) === null) {
            return ErrorCode::NodeNotFound->error(__('Node not found.', 'helm'), ['status' => ErrorCode::NodeNotFound->httpStatus()]);
        }
        $known = $this->discoveries->known($userId, $nodeId);
        $reserves = $this->discoveries->reserves($userId, $nodeId);
        foreach ($known as $index => $find) {
            if (isset($reserves[$find['key']])) {
                $known[$index]['details']['current_units'] = $reserves[$find['key']];
            }
        }
        $nodes = $this->discoveries->knownSystemIds($userId);
        if ($current !== null) {
            $nodes[] = $current;
        }
        $systems = [];
        foreach ($this->nodes->getMany($userId, array_unique($nodes)) as $node => $location) {
            $star = $this->celestials->getStarAtNode($node);
            if ($star !== null) {
                $systems[] = ['node_id' => $node, 'label' => $star->displayName()];
            }
        }
        $scans = [];
        foreach (ScanFocus::cases() as $focus) {
            $work = $this->discoveries->scanWork($userId, $nodeId, $focus->value);
            $scans[$focus->value] = $this->scanRules->quote($ship, $focus, $work);
        }
        return [
            'node_id' => $nodeId, 'current_node_id' => $current,
            'survey_complete' => $this->systemDiscoveries->surveyComplete($userId, $nodeId),
            'discoveries' => $known, 'systems' => $systems,
            'scans' => $scans,
            'operations' => [
                'survey' => $scans['survey'],
                'mine' => $this->mineRules->quote(),
                'salvage' => $this->salvageRules->quote(),
            ],
        ];
    }
}
