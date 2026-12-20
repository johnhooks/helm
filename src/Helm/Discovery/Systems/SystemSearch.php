<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Logging\Checkpoint;
use DateTimeImmutable;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Origin\Origin;
use Helm\Origin\SeededRandom;
use RuntimeException;

/**
 * Advance one search under the action transaction's system lock.
 */
final readonly class SystemSearch
{
    public function __construct(
        private DiscoveryRepository $repository,
        private SystemCatalog $catalog,
        private DiscoveryService $discoveries,
        private Origin $origin,
    ) {
    }

    /**
     * A powered interval is shorter than the smallest gap between finds.
     *
     * @return array{work: float, discovery: Observation|null}
     */
    public function advance(int $userId, int $nodeId, SearchKind $kind, float $gain, DateTimeImmutable $at, ?Checkpoint $trace = null): array
    {
        $progress = $this->repository->progress($userId, $nodeId, $kind);
        $work = $progress->work + $gain;
        $finds = $progress->finds;
        $next = $progress->nextWork;
        $threshold = $next;
        $discovery = null;
        if ($next === 0.0 || $work + 0.000001 >= $next) {
            $star = $this->catalog->star($nodeId) ?? throw new RuntimeException("Missing scan system at node {$nodeId}.");
            $seed = $this->origin->systemSeed($star->id) . ":search:{$kind->value}";
            $richness = (new SeededRandom($seed))->pick([0.75, 1.0, 1.25]);
            if ($next === 0.0) {
                $next = ($kind === SearchKind::Resources ? 2.0 : 18.0) / $richness;
            }
            $threshold = $next;
            if ($work + 0.000001 >= $next) {
                $random = new SeededRandom("{$seed}:{$userId}:{$finds}");
                $gap = $kind === SearchKind::Resources ? [2, 3, 4] : [24, 30, 36];
                $next += $random->pick($gap) / $richness;
                $discovery = $this->find($userId, $nodeId, $kind, $random, $at, $trace);
                $finds++;
            }
        }

        $this->repository->saveProgress($userId, $nodeId, $kind, new SearchProgress($work, $finds, $next));
        $trace?->add($kind->value, [
            'pilot_id' => $userId,
            'work_before' => $progress->work,
            'gain' => $gain,
            'work_after' => $work,
            'threshold' => $threshold,
            'crossed' => $discovery !== null,
            'next_threshold' => $next,
            'finds' => $finds,
            'discovery_key' => $discovery?->key,
        ]);
        return ['work' => $work, 'discovery' => $discovery];
    }

    /**
     * Every active unknown target and one new find have equal weight.
     * Spent targets never cost a pilot a discovery.
     */
    private function find(int $userId, int $nodeId, SearchKind $kind, SeededRandom $random, DateTimeImmutable $at, ?Checkpoint $trace): Observation
    {
        $keys = $this->repository->availableKeys($userId, $nodeId, $kind);
        while ($keys !== []) {
            $choice = $random->between(0, count($keys));
            if (!isset($keys[$choice])) {
                break;
            }
            $observation = $this->discoveries->rediscover($userId, $nodeId, $kind, $keys[$choice], $at);
            if ($observation !== null) {
                $trace?->add($kind->value, ['source' => 'existing']);
                return $observation;
            }
            // A spent or already known target never costs a discovery.
            array_splice($keys, $choice, 1);
        }

        $trace?->add($kind->value, ['source' => 'generated']);
        $index = $this->repository->allocateIndex($nodeId, $kind);
        $candidate = $this->catalog->focusedCandidate($nodeId, $kind, $index)
            ?? throw new RuntimeException("Cannot generate {$kind->value} find {$index} at node {$nodeId}.");
        return $this->discoveries->record($userId, $nodeId, $candidate, $at);
    }
}
