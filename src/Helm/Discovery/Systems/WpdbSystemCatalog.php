<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Celestials\CelestialService;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Generation\CandidateGenerator;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\Origin\Origin;
use Helm\Stars\Star;

/** Resolve real system identities before generating their starting contents. */
final class WpdbSystemCatalog implements SystemCatalog
{
    public function __construct(
        private readonly CelestialService $celestials,
        private readonly CandidateGenerator $generator,
        private readonly Origin $origin,
        private readonly NodeRepository $nodes,
    ) {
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

        return $this->celestials->getStarAtNode($nodeId)?->toStar();
    }
}
