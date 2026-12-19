<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Discovery\Systems\Generation\SurveyCandidate;

/**
 * The current survey's ordered bodies and this pilot's knowledge for one operation.
 */
final class SurveyCoverage
{
    /** @var array<string, SurveyCandidate> */
    private array $remaining;
    private readonly int $total;

    /**
     * @param list<SurveyCandidate> $candidates
     * @param list<string> $knownKeys
     */
    public function __construct(array $candidates, array $knownKeys, private readonly bool $confirmedEmpty = false)
    {
        $this->remaining = array_column($candidates, null, 'key');
        $this->total = count($this->remaining);
        foreach ($knownKeys as $key) {
            $this->markKnown($key);
        }
    }

    /** @return list<SurveyCandidate> */
    public function remaining(): array
    {
        return array_values($this->remaining);
    }

    public function markKnown(string $key): void
    {
        unset($this->remaining[$key]);
    }

    public function complete(): bool
    {
        return $this->total === 0 ? $this->confirmedEmpty : $this->remaining === [];
    }

    /** @return array{survey_discovered: int, survey_total: int, survey_complete: bool} */
    public function progress(): array
    {
        return [
            'survey_discovered' => $this->total - count($this->remaining),
            'survey_total' => $this->total,
            'survey_complete' => $this->complete(),
        ];
    }
}
