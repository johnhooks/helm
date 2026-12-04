<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Discovery\Systems\Generation\CandidateGenerator;
use Helm\Celestials\CelestialService;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Origin\Origin;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;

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
        if ($this->nodes->get($nodeId)?->type !== NodeType::System) {
            return [];
        }
        $star = $this->celestials->getStarAtNode($nodeId)?->toStar();
        return $star === null ? [] : $this->generator->generate($star, $this->origin->config()->masterSeed);
    }
}
