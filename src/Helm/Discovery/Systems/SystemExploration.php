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
use Helm\ShipLink\Ship;
use Helm\ShipLink\ShipFactory;
use Helm\Ships\ShipPost;
use Helm\Core\ErrorCode;
use Helm\Navigation\Contracts\UserNodeRepository;
use Psr\Log\LoggerInterface;
use Throwable;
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
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array<string, mixed>|WP_Error */
    public function forShip(int $shipId, ?int $nodeId = null): array|WP_Error
    {
        $userId = get_current_user_id();
        try {
            $identity = ShipPost::fromId($shipId);
            $state = $this->states->find($shipId);
            if ($identity === null || $state === null) {
                return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
            }
            $nodeId ??= (int) $state->node_id;
            $ship = $this->ships->buildFromParts($identity, $state, $this->loadouts->build($shipId));
            return $this->records($ship, $userId, $nodeId);
        } catch (Throwable $error) {
            $this->logger->error('Operation {event} failed', [
                'event' => 'system.exploration_read_failed',
                'ship_id' => $shipId,
                'node_id' => $nodeId,
                'user_id' => $userId,
                'exception' => $error,
            ]);
            return ErrorCode::SystemExplorationReadFailed->error(
                __('Unable to load system records.', 'helm'),
                ['status' => ErrorCode::SystemExplorationReadFailed->httpStatus()],
            );
        }
    }

    /** @return array<string, mixed>|WP_Error */
    private function records(Ship $ship, int $userId, int $nodeId): array|WP_Error
    {
        $current = $ship->getState()->node_id;
        if ($this->nodes->get($userId, $nodeId) === null) {
            return ErrorCode::NodeNotFound->error(__('Node not found.', 'helm'), ['status' => ErrorCode::NodeNotFound->httpStatus()]);
        }
        $observations = $this->discoveries->known($userId, $nodeId);
        $reserves = $this->discoveries->reserves($userId, $nodeId);
        $known = [];
        foreach ($observations as $observation) {
            $find = $observation->toArray();
            if (isset($reserves[$observation->key])) {
                $find['details']['current_units'] = $reserves[$observation->key];
            }
            $known[] = $find;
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
        $coverage = $this->systemDiscoveries->surveyCoverage($userId, $nodeId, array_column($observations, 'key'));
        $scans = [];
        foreach (ScanFocus::cases() as $focus) {
            $work = $this->discoveries->scanWork($userId, $nodeId, $focus->value);
            $scans[$focus->value] = $this->scanRules->quote($ship, $focus, $work);
        }
        return [
            'node_id' => $nodeId, 'current_node_id' => $current,
            'survey_complete' => $coverage->complete(),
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
