<?php

// Include from wp-config.php before WordPress loads. Replace every credential.
// These server-side values must also be loaded by WP-CLI and server cron.
define('HELM_REVERB_ENABLED', true);
define('HELM_REVERB_APP_ID', 'replace-with-relay-app-id');
define('HELM_REVERB_APP_KEY', 'replace-with-relay-public-key');
define('HELM_REVERB_APP_SECRET', 'replace-with-relay-secret');

// WordPress -> Reverb on this same server. Use a private hostname on separate hosts.
define('HELM_REVERB_HOST', '127.0.0.1');
define('HELM_REVERB_PORT', 8080);
define('HELM_REVERB_SCHEME', 'http');

// Browser -> public TLS reverse proxy. Keep this address reachable by players.
define('HELM_REVERB_BROWSER_HOST', 'relay.example.com');
define('HELM_REVERB_BROWSER_PORT', 443);
define('HELM_REVERB_BROWSER_SCHEME', 'https');

// Optional overrides; these are the defaults, in seconds.
define('HELM_REVERB_CONNECT_TIMEOUT_SECONDS', 1);
define('HELM_REVERB_TIMEOUT_SECONDS', 2);
define('HELM_REVERB_PUBLISH_BUDGET_SECONDS', 5);

// HTTPS publishers use system trust by default. A private CA can be supplied:
// define('HELM_REVERB_CA_BUNDLE', '/absolute/path/to/private-ca.pem');
