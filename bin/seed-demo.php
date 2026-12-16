<?php

// Run in a separate process with wp eval-file bin/seed-demo.php [login].
use Helm\Celestials\CelestialRepository;
use Helm\Celestials\CelestialType;
use Helm\Database\Transaction;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\RandomSource;
use Helm\Navigation\NavigationService;
use Helm\Origin\Origin;
use Helm\Products\Contracts\ProductRepository;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Refit;
use Helm\Ships\ShipPost;
use Helm\Simulation\SimulationRandomSource;
use Helm\Stars\StarRepository;

if (! defined('WP_CLI') || ! WP_CLI) {
    exit;
}
if (wp_get_environment_type() !== 'local') {
    WP_CLI::error('The demo requires a local WordPress environment.');
}
if (! function_exists('helm') || ! helm(Origin::class)->isInitialized()) {
    WP_CLI::error('Activate Helm and run wp helm origin init first.');
}

$login = $args[0] ?? 'mira';
$email = $login . '@example.test';
if (! validate_username($login) || ! is_email($email) || username_exists($login) || email_exists($email)) {
    WP_CLI::error('Choose an unused login. Existing accounts and ships are never replaced.');
}

$demo = require __DIR__ . '/fixtures/peregrine.php';
$nodes = [];
foreach (array_unique(array_column($demo['itinerary'], 1)) as $catalogId) {
    $star = helm(StarRepository::class)->get($catalogId);
    $body = $star ? helm(CelestialRepository::class)->findByContent(CelestialType::Star, $star->postId()) : null;
    if (! $body) {
        WP_CLI::error("Missing star or navigation node for $catalogId. Run wp helm star seed first.");
    }
    $nodes[$catalogId] = $body->nodeId;
}

$now = Date::now();
$random = new SimulationRandomSource('peregrine');
helm()->getContainer()->singleton(RandomSource::class, $random);

try {
    Transaction::run(function () use ($login, $email, $demo, $nodes, $now, $random): void {
        $pilot = wp_insert_user([
            'user_login' => $login,
            'user_email' => $email,
            'user_pass' => wp_generate_password(32),
            'display_name' => $demo['pilot'],
            'role' => 'subscriber',
        ]);
        if (is_wp_error($pilot)) {
            throw new RuntimeException($pilot->get_error_message());
        }
        wp_set_current_user($pilot);
        Date::setTestNow($now->modify('-12 days'));
        WP_CLI::runcommand(sprintf('helm ship create --owner=%d --name=%s', $pilot, escapeshellarg($demo['ship'])), [
            'launch' => false,
            'return' => true,
        ]);
        $ship = ShipPost::findForUser($pilot)?->postId();
        if (! $ship) {
            throw new RuntimeException('Could not create Peregrine.');
        }
        $states = helm(ShipStateRepository::class);
        if ($states->find($ship)->node_id !== $nodes['SOL']) {
            if (! $states->updateNodeId($ship, $nodes['SOL'])) {
                throw new RuntimeException('Could not position Peregrine at Sol.');
            }
        }

        // Swap through Refit so the starter parts go back into the hold.
        $refit = helm(Refit::class);
        foreach ([...$demo['fit'], ...$demo['spares']] as $slug) {
            $product = helm(ProductRepository::class)->findBySlug($slug);
            if (! $product) {
                throw new RuntimeException("Missing product $slug. Run wp helm product seed first.");
            }
            $item = helm(InventoryRepository::class)->insert(new Item([
                'user_id' => $pilot,
                'product_id' => $product->id,
                'location_type' => LocationType::Ship,
                'location_id' => $ship,
                'slot' => null,
                'life' => $product->hp,
                'usage_count' => 0,
                'meta' => ['origin' => 'demo', 'created_by' => $pilot],
            ]));
            if (! $item) {
                throw new RuntimeException("Could not load $slug.");
            }
            if (in_array($slug, $demo['fit'], true)) {
                $revision = $refit->read($ship, $pilot)->toArray()['revision'];
                $refit->swap($ship, $pilot, $revision, $product->type, $item);
            }
        }

        foreach ($demo['itinerary'] as $offset => $step) {
            $start = $now->modify($offset);
            if ($start < Date::now()) {
                throw new RuntimeException("Previous action ran past $offset.");
            }
            Date::setTestNow($start);
            $from = $states->find($ship)->node_id;
            $to = isset($step[1]) ? $nodes[$step[1]] : null;
            if ($step[0] === 'jump') {
                $path = helm(NavigationService::class)->findKnownPath($pilot, $from, $to);
                if (is_wp_error($path) || ! $path->reachable) {
                    throw new RuntimeException("No charted route to $step[1] at $offset.");
                }
            }
            // Leave the last scan open. A roll of 1 also prevents passive jump
            // detections from appearing in other pilots' histories.
            $live = $offset === array_key_last($demo['itinerary']);
            $random->setRolls(isset($step[2])
                ? [...array_fill(0, $step[2], 1.0), ...array_fill(0, 100, 0.0)]
                : array_fill(0, 100, 1.0));
            [$type, $params] = match ($step[0]) {
                'scan' => [ActionType::ScanRoute, ['target_node_id' => $to, 'intensity' => 'normal']],
                'survey' => [ActionType::Survey, ['node_id' => $from, 'focus' => 'survey']],
                'jump' => [ActionType::Jump, [
                    'from_node_id' => $from,
                    'target_node_id' => $to,
                    'route' => $path->edgeIds,
                ]],
            };
            $action = helm(ActionFactory::class)->create($ship, $type, $params);
            // Only advance this pilot's checkpoints. Normal scheduling takes over at wall time.
            while (! $action->status->isFinalState()) {
                $due = $action->deferred_until;
                if ($due === null || $due <= Date::now()) {
                    throw new RuntimeException("Action $action->id did not advance.");
                }
                if ($due > $now) {
                    break;
                }
                Date::setTestNow($due);
                $action = helm(ActionResolver::class)->resolve($action->id);
            }
            if ($action->status !== ($live ? ActionStatus::Running : ActionStatus::Fulfilled)) {
                throw new RuntimeException("Unexpected result for $offset ($step[0]): " . $action->status->value);
            }
        }
    });
} catch (Throwable $error) {
    WP_CLI::error($error->getMessage());
} finally {
    Date::setTestNow(null);
}
WP_CLI::success("Peregrine is scanning toward Tau Ceti. Set a local password with wp user reset-password $login --skip-email --show-password");
