<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Celestials\CelestialService;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\ShipLink\Actions\Mine\Rules as MineRules;
use Helm\ShipLink\Actions\Salvage\Rules as SalvageRules;
use Helm\ShipLink\Actions\SystemScan\Preview as ScanPreview;
use Helm\ShipLink\Ship;
use Helm\ShipLink\ShipFactory;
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
        private readonly UserNodeRepository $nodes,
        private readonly CelestialService $celestials,
        private readonly ShipFactory $ships,
        private readonly MineRules $mineRules,
        private readonly SalvageRules $salvageRules,
        private readonly ScanPreview $scanPreview,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array<string, mixed>|WP_Error */
    public function forShip(int $shipId, ?int $nodeId = null): array|WP_Error
    {
        $userId = get_current_user_id();
        try {
            $ship = $this->ships->existing($shipId);
            if ($ship === null) {
                return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
            }
            $nodeId ??= (int) $ship->getState()->node_id;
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
        $known = array_map(static fn (Observation $observation) => $observation->toArray(), $observations);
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
            $scans[$focus->value] = $this->scanPreview->quote($ship, $nodeId, $focus);
        }
        return [
            'node_id' => $nodeId, 'current_node_id' => $current,
            'survey_complete' => $coverage->complete(),
            'discoveries' => $known, 'systems' => $systems,
            'scans' => $scans,
            'operations' => [
                'survey' => array_intersect_key($scans['survey'], array_flip([
                    'continuous', 'cycle_seconds', 'work_per_hour', 'power_per_hour',
                ])),
                'mine' => $this->mineRules->quote(),
                'salvage' => $this->salvageRules->quote(),
            ],
        ];
    }
}
