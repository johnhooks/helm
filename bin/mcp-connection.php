<?php

declare(strict_types=1);

namespace Helm\Development;

use RuntimeException;
use WP_Application_Passwords;
use WP_User;

function saveMcpConnection(WP_User $user, string $url, string $directory): void
{
    if (!wp_mkdir_p($directory) || !chmod($directory, 0700)) {
        throw new RuntimeException("Could not secure MCP directory {$directory}.");
    }

    $file = $directory . '/connection.json';
    $existing = is_file($file) ? json_decode(file_get_contents($file), true) : null;
    if (
        ($existing['user_id'] ?? null) === $user->ID
        && ($existing['url'] ?? null) === $url
        && isset($existing['authorization'], $existing['uuid'])
        && WP_Application_Passwords::get_user_application_password($user->ID, $existing['uuid'])
    ) {
        return;
    }

    $created = WP_Application_Passwords::create_new_application_password($user->ID, ['name' => 'Helm local MCP harness']);
    if (is_wp_error($created)) {
        throw new RuntimeException($created->get_error_message());
    }
    [$password, $record] = $created;
    $config = [
        'url' => $url,
        'user_id' => $user->ID,
        'username' => $user->user_login,
        'uuid' => $record['uuid'],
        'authorization' => 'Basic ' . base64_encode($user->user_login . ':' . $password),
    ];
    $mask = umask(0077);
    try {
        $json = wp_json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!$json || file_put_contents($file, $json) !== strlen($json) || !chmod($file, 0600)) {
            WP_Application_Passwords::delete_application_password($user->ID, $record['uuid']);
            throw new RuntimeException("Could not save MCP credentials in {$file}.");
        }
    } finally {
        umask($mask);
    }
}
