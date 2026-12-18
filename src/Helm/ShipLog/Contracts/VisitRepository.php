<?php

declare(strict_types=1);

namespace Helm\ShipLog\Contracts;

use Helm\ShipLog\SystemHistory;
use Helm\ShipLog\Visit;

interface VisitRepository
{
    /** @return array{firstArrival: bool, firstVisit: bool} */
    public function arrive(int $star, int $pilot, int $jump): array;

    public function delivered(Visit $visit): bool;

    public function find(int $jump): ?Visit;

    public function history(Visit $visit, int $star): SystemHistory;

    public function publish(Visit $visit, int $star, string $text): void;
}
