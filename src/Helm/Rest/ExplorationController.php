<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Celestials\CelestialService;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Contracts\LoadoutFactory;
use Helm\ShipLink\Actions\Mine\Rules as MineRules;
use Helm\ShipLink\Actions\Salvage\Rules as SalvageRules;
use Helm\ShipLink\Actions\SystemScan\Rules as ScanRules;
use Helm\ShipLink\ShipFactory;
use Helm\Ships\ShipPost;
use Helm\Core\ErrorCode;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use Helm\Discovery\Systems\ScanFocus;

final class ExplorationController
{
    public function __construct(
        private readonly ShipActionsController $permissions,
        private readonly DiscoveryRepository $discoveries,
        private readonly DiscoveryService $systemDiscoveries,
        private readonly ShipStateRepository $states,
        private readonly CelestialService $celestials,
        private readonly ShipFactory $ships,
        private readonly LoadoutFactory $loadouts,
        private readonly MineRules $mineRules,
        private readonly SalvageRules $salvageRules,
        private readonly ScanRules $scanRules,
    ) {
    }

    public function register(): void
    {
        register_rest_route('helm/v1', '/ships/(?P<id>\d+)/exploration', [
            'methods' => 'GET', 'callback' => [$this, 'show'],
            'permission_callback' => [$this->permissions, 'permissions'],
            'args' => ['node_id' => ['type' => 'integer', 'minimum' => 1]],
        ]);
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $shipId = (int) $request->get_param('id');
        $userId = get_current_user_id();
        $identity = ShipPost::fromId($shipId);
        $state = $this->states->find($shipId);
        if ($identity === null || $state === null) {
            return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
        }
        $ship = $this->ships->buildFromParts($identity, $state, $this->loadouts->build($shipId));
        $current = $state->node_id;
        $nodeId = (int) ($request->get_param('node_id') ?? $current);
        $known = $this->discoveries->known($userId, $nodeId);
        $nodes = $this->discoveries->knownSystemIds($userId);
        if ($current !== null) {
            $nodes[] = $current;
        }
        $systems = [];
        foreach (array_unique($nodes) as $node) {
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
        $response = new WP_REST_Response([
            'node_id' => $nodeId, 'current_node_id' => $current,
            'survey_complete' => $this->systemDiscoveries->surveyComplete($userId, $nodeId),
            'discoveries' => $known, 'systems' => $systems,
            'scans' => $scans,
            'operations' => [
                'survey' => $scans['survey'],
                'mine' => $this->mineRules->quote(),
                'salvage' => $this->salvageRules->quote(),
            ],
        ]);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}
