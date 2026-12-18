<?php

declare(strict_types=1);

use Helm\ShipLog\CaptainVoice;
use Helm\ShipLog\ProceduralNarrator;
use Helm\ShipLog\SystemHistory;
use Helm\ShipLog\VisitFacts;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Support\ShipLog\OriginalNarrator;

if (PHP_SAPI !== 'cli') {
    exit;
}

// This process has no WordPress bootstrap, publishing services or database.
require dirname(__DIR__) . '/vendor/autoload.php';

function __(string $text, string $domain): string
{
    return $text;
}

function _n(string $one, string $many, int $count, string $domain): string
{
    return $count === 1 ? $one : $many;
}

$size = (int) ($argv[1] ?? 1000);
$fleet = max(1, (int) ($argv[2] ?? 40));
$hours = max(1, (int) ($argv[3] ?? 1));
$rng = new Randomizer(new Mt19937(1729));
$narrator = new ProceduralNarrator();
$original = new OriginalNarrator();
$seen = $arrivals = $last = $ships = $systems = [];
$number = 0;
for ($i = 0; $number < $size; $i++) {
    $ship = $i % $fleet;
    $voice = CaptainVoice::cases()[$ship % 4]->value;
    // A shared core of busy systems, with more distant stops for explorers.
    do {
        $star = $rng->getInt(0, 99) < 65 ? $rng->getInt(0, 7) : $rng->getInt(8, 95);
    } while (($last[$ship] ?? null) === $star);
    $last[$ship] = $star;
    $first = !isset($seen[$ship][$star]);
    $arrival = !isset($arrivals[$star]);
    $arrivals[$star] = $seen[$ship][$star] = true;
    $kind = $rng->getInt(0, 99);
    // Some ships specialize, making runs of similar outcomes deliberate.
    if ($ship < intdiv($fleet, 5) && $kind < 80) {
        $kind = 35;
    }
    $routes = $kind >= 24 && $kind < 65 ? ($rng->getInt(1, 10) === 1 ? 2 : 1) : 0;
    $finds = ($kind >= 60 && $kind < 84) || $kind >= 94 ? $rng->getInt(1, 3) : 0;
    $salvage = $kind >= 84 ? $rng->getInt(1, 3) : 0;
    if (!$routes && !$finds && !$salvage && !$first) {
        continue;
    }
    $tries = $routes ? ($rng->getInt(1, 10) <= 6 ? 1 : $rng->getInt(2, 5)) : 0;
    $facts = new VisitFacts(
        attempts: $tries,
        powerStops: $tries > 1 ? $rng->getInt(0, $tries - 1) : 0,
        missedSweeps: $routes && $rng->getInt(1, 4) === 1 ? $rng->getInt(1, 5) : 0,
        waypoints: $routes && $rng->getInt(1, 3) === 1 ? $rng->getInt(1, 3) : 0,
        voice: $voice,
        variation: crc32("entry:$i"),
        firstVisit: $first,
        firstArrival: $arrival,
        discoveries: $finds,
        salvage: $salvage,
        passages: $routes,
        emptySurveys: $finds && $rng->getInt(1, 3) === 1 ? $rng->getInt(1, 3) : 0,
        failedRecoveries: $salvage && $rng->getInt(1, 4) === 1 ? 1 : 0,
        miningRetry: $kind === 75,
    );
    // Use only earlier reports, in simulated publication order.
    $published = $i * $hours * 3600;
    $name = "Ship {$ship}";
    $entries = array_reverse($systems[$star] ?? []);
    $history = SystemHistory::fromEntries($published, $ship, $name, $entries, array_reverse($ships[$ship] ?? []));
    $quietDays = $history->quietDays;
    $otherSignatures = $history->otherSignatures;
    $text = $narrator->narrate($facts, $history);
    $ships[$ship][] = $text;
    $ships[$ship] = array_slice($ships[$ship], -SystemHistory::LIMIT);
    $systems[$star][] = compact('ship', 'name', 'published', 'text') + ['discoveries' => $finds, 'passages' => $routes];
    $systems[$star] = array_slice($systems[$star], -SystemHistory::LIMIT);
    $baseline = $routes ? $original->narrate(new VisitFacts(
        $tries,
        $facts->powerStops,
        $facts->missedSweeps,
        $facts->waypoints,
        ['methodical', 'dry', 'reflective'][crc32("voice:$ship") % 3],
        $facts->variation % 3
    )) : null;
    echo json_encode(compact('number', 'ship', 'star', 'published', 'quietDays', 'otherSignatures', 'facts', 'text', 'baseline'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), "\n";
    $number++;
}
