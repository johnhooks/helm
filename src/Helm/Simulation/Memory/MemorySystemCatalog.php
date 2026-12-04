<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use Helm\Discovery\Systems\Generation\CandidateGenerator;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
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
        $node = $this->nodes->get($nodeId);
        if ($node === null || $node->type !== NodeType::System) {
            return [];
        }
        $star = $this->stars[$nodeId] ?? new Star('SIM_SYSTEM_' . $nodeId, null, 'G2V', 1.0, 0.0, 0.0);
        return $this->generator->generate($star, $this->origin->config()->masterSeed);
    }
}
