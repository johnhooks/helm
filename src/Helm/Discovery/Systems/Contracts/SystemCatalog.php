<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Contracts;

use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\SurveyCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Discovery\Systems\SearchKind;
use Helm\Stars\Star;

interface SystemCatalog
{
    public function star(int $nodeId): ?Star;

    /** @return list<SurveyCandidate> */
    public function candidates(int $nodeId): array;

    /**
     * Generate one find at a one-based world index without allocating it.
     * Returns null for a node without a system.
     */
    public function focusedCandidate(int $nodeId, SearchKind $focus, int $index): DepositCandidate|WreckCandidate|null;
}
