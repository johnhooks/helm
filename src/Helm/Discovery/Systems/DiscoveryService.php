<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use DateTimeImmutable;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Discovery\Systems\Generation\SurveyCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Lib\Date;
use Helm\Products\Contracts\ProductRepository;
use RuntimeException;

/**
 * Record private system observations and look up known targets using explicit identities.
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
     * Wreck candidates must have a newly allocated index. Use rediscover() for existing targets.
     */
    public function record(
        int $userId,
        int $nodeId,
        SurveyCandidate|DepositCandidate|WreckCandidate $candidate,
        ?DateTimeImmutable $discoveredAt = null,
    ): Observation {
        $discoveredAt ??= Date::now();
        $observation = match (true) {
            $candidate instanceof SurveyCandidate => $candidate->toObservation($discoveredAt),
            $candidate instanceof DepositCandidate => $this->materializeDeposit($nodeId, $candidate->key, $discoveredAt, $candidate),
            $candidate instanceof WreckCandidate => $this->materializeWreck($nodeId, $candidate->key, $discoveredAt, $candidate),
        };
        $this->repository->remember($userId, $nodeId, $observation);
        return $observation;
    }

    /**
     * The initial candidate list may predate a competing recovery or another
     * scan by this pilot. Recheck supply under lock and grant knowledge once.
     */
    public function rediscover(
        int $userId,
        int $nodeId,
        SearchKind $kind,
        string $key,
        ?DateTimeImmutable $discoveredAt = null,
    ): ?Observation {
        $discoveredAt ??= Date::now();
        $observation = match ($kind) {
            SearchKind::Resources => $this->materializeDeposit($nodeId, $key, $discoveredAt),
            SearchKind::Salvage => $this->materializeWreck($nodeId, $key, $discoveredAt),
        };
        $available = match ($kind) {
            SearchKind::Resources => $observation->details['remaining_units'] > 0,
            SearchKind::Salvage => isset($observation->details['module']),
        };
        if (!$available || !$this->repository->remember($userId, $nodeId, $observation)) {
            return null;
        }
        return $observation;
    }

    /** @return array{resource_work: float, salvage_work: float} */
    public function searchWork(int $userId, int $nodeId, bool $forUpdate = false): array
    {
        return [
            'resource_work' => $this->repository->scanWork($userId, $nodeId, SearchKind::Resources->value, $forUpdate),
            'salvage_work' => $this->repository->scanWork($userId, $nodeId, SearchKind::Salvage->value, $forUpdate),
        ];
    }

    /** Even an empty system needs a checkpoint before it is confirmed charted. */
    public function surveyComplete(int $userId, int $nodeId, bool $forUpdate = false): bool
    {
        return $this->surveyProgress($userId, $nodeId, $forUpdate)['survey_complete'];
    }

    /**
     * Structural coverage for this pilot, including earlier surveys.
     * @return array{survey_discovered: int, survey_total: int, survey_complete: bool}
     */
    public function surveyProgress(int $userId, int $nodeId, bool $forUpdate = false): array
    {
        $keys = array_column($this->catalog->candidates($nodeId), 'key');
        $known = array_column($this->repository->known($userId, $nodeId, $forUpdate), 'key');
        $discovered = count(array_intersect($keys, $known));
        $complete = $keys !== []
            ? $discovered === count($keys)
            : $this->catalog->star($nodeId) !== null
                && $this->repository->scanWork($userId, $nodeId, ScanFocus::Survey->value, $forUpdate) > 0.0;
        return ['survey_discovered' => $discovered, 'survey_total' => count($keys), 'survey_complete' => $complete];
    }

    public function findKnownTarget(int $userId, int $nodeId, string $key, DiscoveryKind $kind): ?Observation
    {
        $find = $this->repository->knownByKey($userId, $nodeId, $key);
        if ($find === null || $find->key !== $key || $find->kind !== $kind) {
            return null;
        }
        return $find;
    }

    private function materializeDeposit(
        int $nodeId,
        string $key,
        DateTimeImmutable $discoveredAt,
        ?DepositCandidate $candidate = null,
    ): Observation {
        $deposit = $candidate === null
            ? $this->repository->deposit($nodeId, $key, true)
            : $this->repository->ensureDeposit($nodeId, $key, $candidate->resource->value, $candidate->initialUnits);
        if ($deposit === null) {
            throw new RuntimeException("Missing deposit {$key} at node {$nodeId}.");
        }

        // Persisted pools remain authoritative when generation or balance changes.
        return new Observation(
            key: $key,
            kind: DiscoveryKind::Deposit,
            label: ucwords(str_replace('_', ' ', $deposit['resource_slug'])) . ' pocket',
            details: [
                'resource' => $deposit['resource_slug'],
                'initial_units' => $deposit['initial_units'],
                'remaining_units' => $deposit['remaining_units'],
            ],
            discoveredAt: $discoveredAt,
        );
    }

    private function materializeWreck(
        int $nodeId,
        string $key,
        DateTimeImmutable $discoveredAt,
        ?WreckCandidate $candidate = null,
    ): Observation {
        if ($candidate !== null) {
            $product = $this->products->findBySlug($candidate->moduleSlug);
            if ($product === null) {
                throw new RuntimeException("Salvage module {$candidate->moduleSlug} missing for wreck {$key} at node {$nodeId}.");
            }
            $this->repository->createWreck($nodeId, $key, new DerelictBlueprint($candidate->label, $product));
        }

        // Inserts already lock the new rows. Only rediscovery needs current, locked reads.
        $lock = $candidate === null;
        $wreck = $this->repository->wreck($nodeId, $key, $lock);
        if ($wreck === null) {
            throw new RuntimeException("Missing wreck {$key} at node {$nodeId}.");
        }

        $shipId = $wreck['ship_post_id'];
        $details = ['ship_id' => $shipId, 'status' => $wreck['status']];
        if ($wreck['status'] === 'salvageable') {
            if ($this->salvageEligibility->allows($wreck, $nodeId)) {
                $item = $this->inventory->findAtLocation(0, LocationType::Ship, $shipId, $lock)[0] ?? null;
                $product = $item === null ? null : $this->products->find($item->product_id);
                if ($product !== null) {
                    $details['module'] = $product->label;
                }
            } else {
                $details['status'] = 'unavailable';
            }
        }

        return new Observation(
            key: $key,
            kind: DiscoveryKind::Wreck,
            label: $candidate->label ?? WreckCandidate::LABEL,
            details: $details,
            discoveredAt: $discoveredAt,
        );
    }
}
