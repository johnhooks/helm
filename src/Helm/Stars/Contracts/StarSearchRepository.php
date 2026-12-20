<?php

declare(strict_types=1);

namespace Helm\Stars\Contracts;

use Helm\Stars\StarMatch;

interface StarSearchRepository
{
    /** @return list<StarMatch> Published stars visible to this pilot, exact matches first. */
    public function search(int $userId, string $query, int $limit): array;
}
