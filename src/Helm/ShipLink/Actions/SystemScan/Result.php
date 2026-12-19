<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

/** Backend-produced outcome. Failures retain the common REST error in extra fields. */
final class Result
{
    /**
     * @param list<array<string, mixed>>|null $discoveries
     * @param array<string, mixed> $extra Existing fields, including the standard error payload.
     */
    public function __construct(
        public ?bool $continuous = null,
        public ?bool $sustained = null,
        public ?int $enduranceSeconds = null,
        public ?int $cycleSeconds = null,
        public ?float $workPerHour = null,
        public ?float $powerPerHour = null,
        public ?float $surveyWork = null,
        public ?float $resourceRate = null,
        public ?float $salvageRate = null,
        public ?float $resourceWork = null,
        public ?float $salvageWork = null,
        public ?float $spentPower = null,
        public ?int $completedCycles = null,
        public ?array $discoveries = null,
        public ?string $stopReason = null,
        public ?bool $surveyComplete = null,
        public ?int $surveyDiscovered = null,
        public ?int $surveyTotal = null,
        private readonly array $extra = [],
    ) {
    }

    /** @param array<string, mixed> $result */
    public static function fromArray(array $result): self
    {
        return new self(
            continuous: isset($result['continuous']) ? (bool) $result['continuous'] : null,
            sustained: isset($result['sustained']) ? (bool) $result['sustained'] : null,
            enduranceSeconds: isset($result['endurance_seconds']) ? (int) $result['endurance_seconds'] : null,
            cycleSeconds: isset($result['cycle_seconds']) ? (int) $result['cycle_seconds'] : null,
            workPerHour: isset($result['work_per_hour']) ? (float) $result['work_per_hour'] : null,
            powerPerHour: isset($result['power_per_hour']) ? (float) $result['power_per_hour'] : null,
            surveyWork: isset($result['survey_work']) ? (float) $result['survey_work'] : null,
            resourceRate: isset($result['resource_rate']) ? (float) $result['resource_rate'] : null,
            salvageRate: isset($result['salvage_rate']) ? (float) $result['salvage_rate'] : null,
            resourceWork: isset($result['resource_work']) ? (float) $result['resource_work'] : null,
            salvageWork: isset($result['salvage_work']) ? (float) $result['salvage_work'] : null,
            spentPower: isset($result['spent_power']) ? (float) $result['spent_power'] : null,
            completedCycles: isset($result['completed_cycles']) ? (int) $result['completed_cycles'] : null,
            discoveries: isset($result['discoveries']) && is_array($result['discoveries']) ? array_values($result['discoveries']) : null,
            stopReason: isset($result['stop_reason']) ? (string) $result['stop_reason'] : null,
            surveyComplete: isset($result['survey_complete']) ? (bool) $result['survey_complete'] : null,
            surveyDiscovered: isset($result['survey_discovered']) ? (int) $result['survey_discovered'] : null,
            surveyTotal: isset($result['survey_total']) ? (int) $result['survey_total'] : null,
            extra: array_diff_key($result, array_flip([
                'survey_discovered', 'survey_total', 'survey_complete', 'continuous', 'sustained',
                'endurance_seconds', 'cycle_seconds', 'work_per_hour', 'power_per_hour', 'survey_work',
                'resource_rate', 'salvage_rate', 'resource_work', 'salvage_work',
                'spent_power', 'completed_cycles', 'discoveries', 'stop_reason',
            ])),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_merge($this->extra, array_filter([
            'continuous' => $this->continuous,
            'sustained' => $this->sustained,
            'endurance_seconds' => $this->enduranceSeconds,
            'cycle_seconds' => $this->cycleSeconds,
            'work_per_hour' => $this->workPerHour,
            'power_per_hour' => $this->powerPerHour,
            'survey_work' => $this->surveyWork,
            'resource_rate' => $this->resourceRate,
            'salvage_rate' => $this->salvageRate,
            'resource_work' => $this->resourceWork,
            'salvage_work' => $this->salvageWork,
            'spent_power' => $this->spentPower,
            'completed_cycles' => $this->completedCycles,
            'discoveries' => $this->discoveries,
            'stop_reason' => $this->stopReason,
            'survey_complete' => $this->surveyComplete,
            'survey_discovered' => $this->surveyDiscovered,
            'survey_total' => $this->surveyTotal,
        ], static fn (mixed $value): bool => $value !== null));
    }
}
