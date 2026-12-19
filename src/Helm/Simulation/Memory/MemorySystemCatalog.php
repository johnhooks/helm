<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Generation\CandidateGenerator;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Discovery\Systems\SearchKind;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\Origin\Origin;
use Helm\Stars\Star;

/** Generate the same candidates using detached system identities. */
final class MemorySystemCatalog implements SystemCatalog
{
    /** @var array<int, Star> */
    private array $stars = [];

    public function __construct(
        private readonly CandidateGenerator $generator,
        private readonly NodeRepository $nodes,
        private readonly Origin $origin,
    ) {
    }

    public function setSystem(int $nodeId, Star $star): void
    {
        $this->stars[$nodeId] = $star;
    }

    public function candidates(int $nodeId): array
    {
        $star = $this->star($nodeId);
        return $star === null ? [] : $this->generator->generate($star, $this->origin->config()->masterSeed);
    }

    public function focusedCandidate(int $nodeId, SearchKind $focus, int $index): DepositCandidate|WreckCandidate|null
    {
        $star = $this->star($nodeId);
        return $star === null ? null : $this->generator->focusedCandidate($star, $this->origin->config()->masterSeed, $focus, $index);
    }

    public function star(int $nodeId): ?Star
    {
        if ($this->nodes->get($nodeId)?->type !== NodeType::System) {
            return null;
        }

        return $this->stars[$nodeId] ?? new Star('SIM_SYSTEM_' . $nodeId, null, 'G2V', 1.0, 0.0, 0.0);
    }
}
