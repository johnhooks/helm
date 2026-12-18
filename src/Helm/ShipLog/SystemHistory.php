<?php

declare(strict_types=1);

namespace Helm\ShipLog;

/** Observations about published reports. Silent traffic leaves no evidence. */
final readonly class SystemHistory
{
    public const LIMIT = 36;
    public const QUIET_DAYS = 30;
    private const DAY = 86400;

    /** @param list<string> $recent */
    public function __construct(
        public int $quietDays = 0,
        public int $otherSignatures = 0,
        public array $recent = [],
        public int $previousDiscoveries = 0,
        public int $previousPassages = 0,
    ) {
    }

    /**
     * Both lists are newest first. A prior signature must be visible in
     * this window before we can count the names that appeared after it.
     *
     * @param list<array{ship: int, name: string, published: int, text: string, discoveries?: int, passages?: int}> $entries
     * @param list<string> $shipReports
     */
    public static function fromEntries(int $now, int $ship, string $name, array $entries, array $shipReports = []): self
    {
        $last = $entries[0]['published'] ?? $now;
        $others = [];
        $count = 0;
        $discoveries = $passages = 0;
        foreach ($entries as $entry) {
            if ($entry['ship'] === $ship || $entry['name'] === $name) {
                // Never connect a rename or a different ship using the same name.
                if ($entry['ship'] === $ship && $entry['name'] === $name && $now - $entry['published'] >= self::QUIET_DAYS * self::DAY) {
                    $count = count($others);
                    $discoveries = $entry['discoveries'] ?? 0;
                    $passages = $entry['passages'] ?? 0;
                }
                break;
            }
            $others[$entry['name']] = true;
        }

        // Check both readers’ most recent entries before older wording from either log.
        $recent = [];
        for ($i = 0; isset($entries[$i]) || isset($shipReports[$i]); $i++) {
            if (isset($entries[$i])) {
                $recent[] = $entries[$i]['text'];
            }
            if (isset($shipReports[$i])) {
                $recent[] = $shipReports[$i];
            }
        }

        return new self(intdiv($now - $last, self::DAY), $count, array_values(array_unique($recent)), $discoveries, $passages);
    }
}
