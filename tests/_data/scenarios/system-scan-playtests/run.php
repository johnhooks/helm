<?php

declare(strict_types=1);

namespace Helm\Playtests;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\SearchKind;
use Helm\Inventory\LocationType;
use Helm\Lib\Date;
use Helm\Logistics\CargoSpace;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Components\PowerMode;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use Helm\Simulation\Environment;
use Helm\Simulation\Simulation;
use Helm\Stars\Star;
use WP_CLI;

/** Scratch gameplay scenarios. Only the detached memory world is mutated. */
function world(string $seed = 'system-discovery-review'): array
{
    Date::setTestNow('2300-01-01 00:00:00');
    $container = Environment::create($seed);
    $sim = $container->get(Simulation::class);
    $node = $container->get(NodeRepository::class)->create(0, 0, 0, NodeType::System);
    $sim->setSystem($node->id, new Star('SOL', 'Sol', 'G2V', 0, 0, 0));
    return [$container, $sim, $node->id];
}

function scan(Simulation $sim, Ship $ship, string $focus, bool $finish = false, ?string $until = null): array
{
    $start = Date::now()->getTimestamp();
    $life = $ship->power()->getCoreLife();
    $action = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $ship->getState()->node_id, 'focus' => $focus]);
    $first = null;
    $last = null;
    $count = 0;
    for ($i = 0; $i < 864 && !$action->status->isFinalState(); $i++) {
        $sim->runFor(300);
        $next = count($action->result['discoveries'] ?? []);
        if ($next > $count) {
            $first ??= Date::now()->getTimestamp() - $start;
            $last = Date::now()->getTimestamp() - $start;
            $count = $next;
        }
        if (!$finish && ($until === null ? $count > 0 : in_array($until, array_column($action->result['discoveries'], 'kind'), true))) {
            break;
        }
    }
    if (!$action->status->isFinalState()) {
        $sim->stop($action->id);
    }
    $elapsed = Date::now()->getTimestamp() - $start;
    return [
        'focus' => $focus, 'first_minutes' => $first === null ? null : $first / 60,
        'elapsed_hours' => round($elapsed / 3600, 3), 'findings' => $count,
        'hours_after_last_find' => $last === null ? null : round(($elapsed - $last) / 3600, 3),
        'by_kind' => array_count_values(array_column($action->result['discoveries'], 'kind')),
        'study' => round($action->result['survey_work'], 3),
        'spent_mj' => round($action->result['spent_power'], 3),
        'power_left_mj' => round($sim->getShip($ship->getId())->power()->getCurrentPower(), 3),
        'core_life_used' => $life - $ship->power()->getCoreLife(),
        'reason' => $action->result['stop_reason'],
    ];
}

function recover(Simulation $sim, Ship $ship, ActionType $type, ?int $batch = null): array
{
    $start = Date::now()->getTimestamp();
    $targets = array_column($sim->knownDiscoveries($ship->getId()), 'key', 'kind');
    $params = ['node_id' => $ship->getState()->node_id, 'discovery_key' => $targets[$type === ActionType::Mine ? 'deposit' : 'wreck']];
    if ($batch !== null) {
        $params['quantity'] = $batch;
    }
    $action = $sim->dispatch($ship->getId(), $type, $params);
    $sim->advanceUntilIdle();
    return ['minutes' => (Date::now()->getTimestamp() - $start) / 60, 'result' => $action->result];
}

function matrix(): array
{
    $rows = [];
    foreach (['normal', 'efficiency', 'overdrive'] as $mode) {
        foreach (['vrs_mk1', 'acu_mk1', 'dsc_mk1'] as $sensor) {
            foreach (['survey', 'system'] as $focus) {
                [, $sim, $node] = world();
                $ship = $sim->createShipAtNode('Matrix', 1, $node);
                $sim->fit($ship->getId(), 'sensor', $sensor);
                $ship->getState()->power_mode = PowerMode::fromSlug($mode);
                $rows[] = ['sensor' => $sensor, 'mode' => $mode, ...scan($sim, $ship, $focus, true)];
            }
        }
    }
    return $rows;
}

function expedition(): array
{
    $runs = [];
    foreach (['vrs_mk1', 'acu_mk1', 'dsc_mk1'] as $sensor) {
        [$container, $sim, $node] = world();
        $ship = $sim->createShipAtNode('Explorer', 1, $node);
        $sim->fit($ship->getId(), 'sensor', $sensor);
        $start = Date::now()->getTimestamp();
        $steps = [];
        $steps[] = scan($sim, $ship, 'survey', true);
        $steps[] = scan($sim, $ship, 'system', until: 'deposit');
        if ($steps[1]['findings'] > 0) {
            $steps[] = recover($sim, $ship, ActionType::Mine);
        }
        $steps[] = scan($sim, $ship, 'system', until: 'wreck');
        if (isset($steps[array_key_last($steps)]['by_kind']['wreck']) && $ship->power()->getCurrentPower() >= 3) {
            $steps[] = recover($sim, $ship, ActionType::Salvage);
        }
        $used = $container->get(CargoSpace::class)->usedVolume(1, LocationType::Ship, $ship->getId());
        $capacity = $sim->getShip($ship->getId())->getLoadout()->cargoCapacity();
        $runs[] = ['sensor' => $sensor, 'elapsed_hours' => round((Date::now()->getTimestamp() - $start) / 3600, 3),
            'steps' => $steps, 'cargo_volume' => $used, 'cargo_capacity' => $capacity,
            'hold_percent' => round(100 * $used / $capacity, 2)];
    }
    return $runs;
}

function repeatFocus(string $seed = 'system-discovery-review'): array
{
    [, $sim, $node] = world($seed);
    $ship = $sim->createShipAtNode('Repeat scanner', 1, $node);
    $first = scan($sim, $ship, 'system', until: 'deposit');
    $between = scan($sim, $ship, 'survey', true);
    $repeat = scan($sim, $ship, 'system', true);
    $afterExhaustion = round($ship->power()->getCurrentPower(), 3);
    // Controlled idle interval. Retained work and observations are not reset.
    $sim->runFor(10 * 3600);
    $recharged = round($ship->power()->getCurrentPower(), 3);
    $third = scan($sim, $ship, 'system', true);
    return compact('first', 'between', 'repeat', 'afterExhaustion', 'recharged', 'third');
}

/** Run each fit in a separate world so identical pilots never share a target. */
function searchWeek(string $seed, string $sensor, string $core, PowerMode $mode, int $hours): array
{
    [, $sim, $node] = world($seed);
    $ship = $sim->createShipAtNode('Explorer', 1, $node);
    $sim->fit($ship->getId(), 'sensor', $sensor);
    $sim->fit($ship->getId(), 'core', $core);
    $ship->getState()->power_mode = $mode;
    $start = Date::now()->getTimestamp();
    $action = null;
    $starts = 0;
    for ($elapsed = 0; $elapsed < 7 * 24; $elapsed += $hours) {
        if ($action === null || $action->status->isFinalState()) {
            $action = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node, 'focus' => 'system']);
            $starts++;
        }
        $sim->runFor($hours * HOUR_IN_SECONDS);
        if ($action->status->isFinalState() && ($action->result['stop_reason'] ?? null) !== 'power_depleted') {
            WP_CLI::error("Unexpected scan stop for {$sensor} and {$core} in {$seed}.");
        }
    }
    $finds = $sim->knownDiscoveries($ship->getId());
    $first = [];
    foreach ($finds as $find) {
        $first[$find['kind']] ??= (Date::fromString($find['discovered_at'])->getTimestamp() - $start) / 60;
    }
    return [
        'sensor' => $sensor,
        'core' => $core,
        'mode' => $mode->slug(),
        'check_in_hours' => $hours,
        'starts' => $starts,
        'first_minutes' => $first,
        'by_kind' => array_count_values(array_column($finds, 'kind')),
    ];
}

function balance(string $seed): array
{
    $weekly = [];
    foreach (['vrs_mk1', 'dsc_mk1', 'acu_mk1'] as $sensor) {
        foreach ([12, 24] as $hours) {
            $weekly[] = searchWeek($seed, $sensor, 'epoch_s', PowerMode::Normal, $hours);
        }
    }
    return ['seed' => $seed, 'weekly' => $weekly, 'repeat-focus' => repeatFocus($seed)];
}

function cores(string $seed): array
{
    $weekly = [];
    foreach (['acu_mk1', 'dsc_mk1', 'vrs_mk1'] as $sensor) {
        $weekly[] = searchWeek($seed, $sensor, 'epoch_e', PowerMode::Efficiency, 24);
        $weekly[] = searchWeek($seed, $sensor, 'epoch_s', PowerMode::Normal, 24);
        $weekly[] = searchWeek($seed, $sensor, 'epoch_r', PowerMode::Normal, 24);
    }
    $weekly[] = searchWeek($seed, 'acu_mk1', 'epoch_r', PowerMode::Overdrive, 24);
    return ['seed' => $seed, 'weekly' => $weekly];
}

function contention(): array
{
    [$container, $sim, $node] = world();
    $a = $sim->createShipAtNode('First', 1, $node);
    $b = $sim->createShipAtNode('Second', 2, $node);
    $late = $sim->createShipAtNode('Late arrival', 3, $node);
    scan($sim, $a, 'system', until: 'wreck');
    $repo = $container->get(DiscoveryRepository::class);
    $targets = array_column($sim->knownDiscoveries($a->getId()), 'key', 'kind');
    // Give both pilots the same targets to isolate the recovery race.
    $repo->lockSystem($node);
    $service = $container->get(DiscoveryService::class);
    $service->rediscover(2, $node, SearchKind::Resources, $targets['deposit']);
    $service->rediscover(2, $node, SearchKind::Salvage, $targets['wreck']);
    $repo->setRemainingUnits($node, $targets['deposit'], 15);
    $miners = [];
    foreach ([$a, $b] as $ship) {
        $miners[] = $sim->dispatch($ship->getId(), ActionType::Mine, ['node_id' => $node, 'discovery_key' => $targets['deposit']]);
    }
    $sim->advanceUntilIdle();
    $salvagers = [];
    foreach ([$a, $b] as $ship) {
        $salvagers[] = $sim->dispatch($ship->getId(), ActionType::Salvage, ['node_id' => $node, 'discovery_key' => $targets['wreck']]);
    }
    $sim->advanceUntilIdle();
    $lateResource = scan($sim, $late, 'system', until: 'deposit');
    $lateSalvage = scan($sim, $late, 'system', until: 'wreck');
    return ['fixture_remaining_units' => 15,
        'miners' => array_map(static fn (Action $action): array => $action->result, $miners),
        'salvagers' => array_map(static fn (Action $action): array => $action->result, $salvagers),
        'late_resource_scan' => $lateResource, 'late_salvage_scan' => $lateSalvage,
        'late_observations' => $sim->knownDiscoveries($late->getId())];
}

function nearFullHold(): array
{
    [$container, $sim, $node] = world();
    $ship = $sim->createShipAtNode('Nearly full', 1, $node);
    scan($sim, $ship, 'system', until: 'deposit');
    $capacity = $sim->getShip($ship->getId())->getLoadout()->cargoCapacity();
    // Arrange just seven ore units of room using actual resource volume (0.1 each).
    $ship->cargo()->add('iron_ore', (int) round($capacity / 0.1) - 7);
    $large = recover($sim, $ship, ActionType::Mine, 10);
    $small = recover($sim, $ship, ActionType::Mine, 1);
    $used = $container->get(CargoSpace::class)->usedVolume(1, LocationType::Ship, $ship->getId());
    return ['fixture_free_ore_units' => 7, 'batch_10' => $large, 'batch_1' => $small, 'volume_left' => round($capacity - $used, 5)];
}

$scenarios = ['matrix' => matrix(...), 'expedition' => expedition(...), 'repeat-focus' => repeatFocus(...), 'contention' => contention(...), 'near-full-hold' => nearFullHold(...)];
$selected = $args[0] ?? 'all';
if ($selected === 'balance' || $selected === 'cores') {
    $seeds = array_slice($args, 1) ?: ['system-discovery-review'];
    $playtest = $selected === 'cores' ? cores(...) : balance(...);
    $scenarios[$selected] = static fn (): array => array_map($playtest, $seeds);
}
if ($selected !== 'all' && !isset($scenarios[$selected])) {
    WP_CLI::error('Choose all, matrix, expedition, repeat-focus, contention, near-full-hold, balance, or cores.');
}
$previous = Date::getTestNow();
try {
    $report = [];
    foreach ($scenarios as $name => $run) {
        if ($selected === 'all' || $selected === $name) {
            $report[$name] = $run();
        }
    }
    WP_CLI::line(wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
} finally {
    Date::setTestNow($previous);
}
