<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Discovery\Systems\SalvageEligibility;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Products\Contracts\ProductRepository;
use RuntimeException;

/**
 * Record private system observations and look up known targets using explicit identities.
 * @phpstan-import-type Observation from DiscoveryRepository
 */
final class DiscoveryService
{
    public function __construct(
        private readonly DiscoveryRepository $repository,
        private readonly SystemCatalog $catalog,
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
        private readonly SalvageEligibility $salvageEligibility,
    ) {
    }

    /**
     * Record a server-selected finding. Caller holds the system lock in its transaction.
     * @param array<string, mixed> $candidate
     * @return Observation
     */
    public function record(int $userId, int $nodeId, array $candidate): array
    {
        unset($candidate['scan_work']);
        /** @var Observation $observation Generated catalog candidate without its scan threshold. */
        $observation = $this->materialize($nodeId, $candidate);
        $this->repository->remember($userId, $nodeId, $observation);
        return $observation;
    }

    /** Completion is private knowledge of every structural object, not a stored flag. */
    public function surveyComplete(int $userId, int $nodeId, bool $forUpdate = false): bool
    {
        $candidates = $this->catalog->candidates($nodeId);
        if ($candidates === []) {
            return false;
        }
        $known = array_column($this->repository->known($userId, $nodeId, $forUpdate), 'key');
        $hasStructure = false;
        foreach ($candidates as $candidate) {
            if (ScanFocus::Survey->accepts($candidate['kind'])) {
                $hasStructure = true;
                if (!in_array($candidate['key'], $known, true)) {
                    return false;
                }
            }
        }
        // Even an empty system needs a scan checkpoint before it is confirmed charted.
        return $hasStructure || $this->repository->scanWork($userId, $nodeId, ScanFocus::Survey->value, $forUpdate) > 0.0;
    }

    /**
     * Structural coverage for this pilot, including earlier surveys. Hidden POIs are excluded.
     * @return array{survey_discovered: int, survey_total: int}
     */
    public function surveyProgress(int $userId, int $nodeId, bool $forUpdate = false): array
    {
        $keys = [];
        foreach ($this->catalog->candidates($nodeId) as $candidate) {
            if (ScanFocus::Survey->accepts($candidate['kind'])) {
                $keys[] = $candidate['key'];
            }
        }
        $known = array_column($this->repository->known($userId, $nodeId, $forUpdate), 'key');
        return ['survey_discovered' => count(array_intersect($keys, $known)), 'survey_total' => count($keys)];
    }

    /** @return Observation|null */
    public function findKnownTarget(int $userId, int $nodeId, string $key, string $kind): ?array
    {
        foreach ($this->repository->known($userId, $nodeId) as $find) {
            if ($find['key'] === $key && $find['kind'] === $kind) {
                return $find;
            }
        }
        return null;
    }

    /** @param array<string, mixed> $candidate
     * @return array<string, mixed>
     */
    private function materialize(int $nodeId, array $candidate): array
    {
        $key = $candidate['key'];
        if ($candidate['kind'] === 'deposit') {
            $deposit = $this->repository->deposit($nodeId, $key, true);
            if ($deposit === null) {
                $this->repository->createDeposit($nodeId, $key, $candidate['details']['resource'], $candidate['details']['initial_units']);
                $deposit = $this->repository->deposit($nodeId, $key, true);
            }
            // Persisted pools remain authoritative when generation or balance changes.
            $candidate['details']['resource'] = $deposit['resource_slug'];
            $candidate['details']['initial_units'] = (int) $deposit['initial_units'];
            $candidate['label'] = ucwords(str_replace('_', ' ', $deposit['resource_slug'])) . ' pocket';
            $candidate['details']['remaining_units'] = (int) $deposit['remaining_units'];
        }
        if ($candidate['kind'] === 'wreck') {
            $wreck = $this->repository->wreck($nodeId, $key, true);
            if ($wreck === null) {
                $product = $this->products->findBySlug($candidate['details']['module_slug']);
                if ($product === null) {
                    throw new RuntimeException('Salvage module catalog is missing.');
                }
                $this->repository->createWreck($nodeId, $key, new DerelictBlueprint($candidate['label'], $product));
                $wreck = $this->repository->wreck($nodeId, $key, true);
            }
            $shipId = (int) $wreck['ship_post_id'];
            $details = ['ship_id' => $shipId, 'status' => $wreck['status']];
            if ($wreck['status'] === 'salvageable') {
                if ($this->salvageEligibility->allows($wreck, $nodeId)) {
                    $item = $this->inventory->findAtLocation(0, LocationType::Ship, $shipId, true)[0] ?? null;
                    $product = $item === null ? null : $this->products->find($item->product_id);
                    if ($product !== null) {
                        $details['module'] = $product->label;
                    }
                } else {
                    $details['status'] = 'unavailable';
                }
            }
            $candidate['details'] = $details;
        }
        return $candidate;
    }
}
