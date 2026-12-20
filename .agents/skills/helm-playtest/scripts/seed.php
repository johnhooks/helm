<?php

// Run via wp eval-file with a private output directory and optional pilot names.
use Helm\Origin\Origin;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\Ships\ShipPost;

use function Helm\Development\saveMcpConnection;

if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (wp_get_environment_type() !== 'local') {
    WP_CLI::error('Agent pilots require a local WordPress environment.');
}
if (!function_exists('helm') || !helm(Origin::class)->isInitialized()) {
    WP_CLI::error('Activate Helm and initialize the Origin first.');
}
if (!defined('HELM_MCP_ENABLED') || !HELM_MCP_ENABLED || !wp_is_application_passwords_available()) {
    WP_CLI::error('Enable the Helm MCP server and WordPress application passwords first.');
}

$directory = array_shift($args);
if (!$directory || !str_starts_with($directory, '/') || !wp_mkdir_p($directory)) {
    WP_CLI::error('Pass an absolute private directory outside the web root.');
}
$directory = realpath($directory);
if (
    !$directory
    || str_starts_with($directory . '/', ABSPATH)
    || str_starts_with($directory . '/', dirname(WP_CONTENT_DIR) . '/')
) {
    WP_CLI::error('Store application passwords outside the WordPress installation.');
}

$roster = array_map(static fn (string $path): string => basename($path, '.md'), glob(dirname(__DIR__) . '/references/pilots/*.md'));
$pilots = $args ? array_unique($args) : $roster;
$unknown = array_diff($pilots, $roster);
if (!$pilots || $unknown) {
    WP_CLI::error('Choose pilots from ' . implode(', ', $roster) . '.');
}

require_once dirname(__DIR__, 4) . '/bin/mcp-connection.php';
$url = home_url('/?rest_route=/helm-mcp/v1/server', 'https');
foreach ($pilots as $pilot) {
    $login = 'pilot-' . $pilot;
    $user = get_user_by('login', $login);
    if (!$user) {
        $pilotId = wp_insert_user([
            'user_login' => $login,
            'user_pass' => wp_generate_password(32),
            'user_email' => $login . '@example.test',
            'display_name' => ucfirst($pilot),
            'role' => 'subscriber',
            'meta_input' => ['_helm_agentic_pilot' => $pilot],
        ]);
        if (is_wp_error($pilotId)) {
            WP_CLI::error($pilotId->get_error_message());
        }
        $user = get_user_by('id', $pilotId);
    }
    if (!$user || $user->roles !== ['subscriber'] || get_user_meta($user->ID, '_helm_agentic_pilot', true) !== $pilot) {
        WP_CLI::error("Refusing to use an unrelated or privileged account for {$login}.");
    }

    $ship = ShipPost::findForUser($user->ID);
    if (!$ship) {
        WP_CLI::runcommand(sprintf('helm ship create --owner=%d --name=%s', $user->ID, escapeshellarg(ucfirst($pilot))), [
            'launch' => false,
            'return' => true,
        ]);
        $ship = ShipPost::findForUser($user->ID);
    }
    if (!$ship) {
        WP_CLI::error("Missing ship for {$login}.");
    }

    try {
        helm(ShipStateRepository::class)->requireOperational($ship->postId());
        saveMcpConnection($user, $url, $directory . '/' . $pilot);
    } catch (RuntimeException $error) {
        WP_CLI::error("Could not prepare {$login}. " . $error->getMessage());
    }
    WP_CLI::success(sprintf('%s ready with ship %d.', $login, $ship->postId()));
}
