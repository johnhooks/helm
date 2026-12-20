<?php

// WP-CLI eval-file cannot contain a strict_types declaration.

use function Helm\Development\saveMcpConnection;

if (! defined('WP_CLI') || ! WP_CLI) {
    exit;
}
if (wp_get_environment_type() !== 'local') {
    WP_CLI::error('Local environments only.');
}
$user = get_user_by('login', $args[0] ?? 'admin');
if (! $user) {
    WP_CLI::error('Player login not found. Pass a WordPress login to lando mcp-setup.');
}

require_once __DIR__ . '/mcp-connection.php';
try {
    saveMcpConnection(
        $user,
        'https://helm.lndo.site:6010/?rest_route=/helm-mcp/v1/server',
        dirname(__DIR__) . '/tmp/mcp'
    );
    WP_CLI::success('MCP connection ready in tmp/mcp/connection.json.');
} catch (RuntimeException $error) {
    WP_CLI::error($error->getMessage());
}
