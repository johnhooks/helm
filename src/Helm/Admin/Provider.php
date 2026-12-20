<?php

declare(strict_types=1);

namespace Helm\Admin;

use Helm\Lib\GameClock;
use Helm\Broadcasting\Channel;
use Helm\Broadcasting\EventStream;
use Helm\lucatume\DI52\ServiceProvider;
use Helm\Exceptions\HelmException;
use Helm\Origin\Origin;
use Helm\Rest\CatalogController;
use Helm\Rest\LinkRel;
use Helm\Rest\Provider as RestProvider;
use Helm\Ships\ShipPost;
use Helm\Broadcasting\ReverbSettings;
use Helm\View\AssetManifest;

/**
 * Registers admin pages and enqueues their React bundles.
 *
 * Two React entry points and a link to the bundled pilot’s manual:
 *  - Bridge (top-level): game app with client-side routing.
 *  - Settings (submenu): standard WP admin settings page.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        // Nothing to bind.
    }

    public function boot(): void
    {
        add_action('admin_menu', [$this, 'registerPages']);
    }

    /**
     * Register admin menu pages.
     */
    public function registerPages(): void
    {
        // Top-level — bridge game app.
        $bridge = add_menu_page(
            __('Helm', 'helm'),
            __('Helm', 'helm'),
            'read',
            'helm',
            [$this, 'renderBridge'],
            'dashicons-screenoptions',
            3,
        );

        add_action("load-{$bridge}", [$this, 'enqueueBridge']);

        // Rename the auto-created first submenu from "Helm" to "Bridge".
        add_submenu_page(
            'helm',
            __('Bridge', 'helm'),
            __('Bridge', 'helm'),
            'read',
            'helm',
        );

        // Settings — standard admin page.
        $settings = add_submenu_page(
            'helm',
            __('Settings', 'helm'),
            __('Settings', 'helm'),
            'manage_options',
            'helm-settings',
            [$this, 'renderSettings'],
        );

        add_action("load-{$settings}", [$this, 'enqueueSettings']);

        if (is_file(HELM_PATH . 'build/manual/index.html')) {
            add_submenu_page(
                'helm',
                __('Pilot’s manual', 'helm'),
                __('Pilot’s manual', 'helm'),
                'read',
                esc_url(HELM_URL . 'build/manual/index.html'),
            );
        }
    }

    /**
     * Render the bridge mount point.
     */
    public function renderBridge(): void
    {
        echo '<div class="wrap helm-page-root helm-bridge-root"></div>';
    }

    /**
     * Render the settings mount point.
     */
    public function renderSettings(): void
    {
        echo '<div class="wrap helm-page-root helm-settings-root"></div>';
    }

    /**
     * Enqueue bridge assets.
     */
    public function enqueueBridge(): void
    {
        // Keep the core update banner out of the full-screen game viewport.
        remove_action('admin_notices', 'update_nag', 3);

        $this->enqueueShared();
        $this->enqueueBundle('helm-bridge', 'bridge', ['helm-ui']);

        $ship = ShipPost::findForUser(get_current_user_id());
        $shipPostId = $ship?->postId();

        $this->enqueueHelmGlobals('helm-live', $shipPostId);

        if ($shipPostId !== null) {
            $shipPath = '/' . RestProvider::REST_NAMESPACE . '/ships/' . $shipPostId;
            $this->preloadRestPaths([
                '/wp/v2/ships/' . $shipPostId,
                $shipPath,
                $shipPath . '/systems?_embed[]=' . LinkRel::Product->value,
            ]);
        }
    }

    /**
     * Enqueue settings assets.
     */
    public function enqueueSettings(): void
    {
        $this->enqueueShared();
        $this->enqueueBundle('helm-admin-settings', 'admin-settings', ['helm-ui']);

        $ship = ShipPost::findForUser(get_current_user_id());
        $shipPostId = $ship?->postId();

        $origin = $this->container->get(Origin::class);
        $this->enqueueHelmGlobals('helm-live', $shipPostId, [
            'origin' => $origin->isInitialized() ? $origin->config()->id : null,
            'shipName' => $ship?->name(),
            'environment' => wp_get_environment_type(),
            'persistentCache' => wp_using_ext_object_cache(),
            'wordpress' => get_bloginfo('version'),
            'php' => PHP_VERSION,
            'helm' => HELM_VERSION,
        ]);

        if ($shipPostId !== null) {
            $shipPath = '/' . RestProvider::REST_NAMESPACE . '/ships/' . $shipPostId;
            $this->preloadRestPaths([
                $shipPath,
                $shipPath . '/systems?_embed[]=' . LinkRel::Product->value,
            ]);
        }
    }

    /**
     * Enqueue the shared @helm/* bundles.
     */
    private function enqueueShared(): void
    {
        $this->enqueueBundle('helm-ui', 'ui');
        $this->enqueueBundle('helm-core', 'core');
        $this->enqueueBundle('helm-datacore', 'datacore');
        $this->enqueueBundle('helm-nav', 'nav');
        $this->enqueueBundle('helm-products', 'products');
        $this->enqueueBundle('helm-ships', 'ships');
        $this->enqueueBundle('helm-actions', 'actions');
        $this->enqueueBundle('helm-live', 'live');
        $this->enqueueBundle('helm-shell', 'shell');
    }

    /**
     * Inject shared settings and the optional administrator diagnostics.
     *
     * @param array<string, string|bool|null>|null $diagnostics
     */
    private function enqueueHelmGlobals(string $handle, ?int $shipPostId, ?array $diagnostics = null): void
    {
        try {
            $clock = $this->container->get(GameClock::class)->sample()->toArray();
        } catch (HelmException $error) {
            wp_die(esc_html($error->getMessage()), esc_html__('Unable to load Helm', 'helm'), ['response' => 503]);
        }

        // Capture the cursor before preloading ship state so concurrent updates can replay.
        $liveCursors = [];
        if ($shipPostId !== null) {
            $channel = Channel::privateShip($shipPostId);
            $stream = $this->container->get(EventStream::class)->read([$channel => null]);
            $initial = $stream['channels'][$channel];
            if (isset($initial['error'])) {
                $error = $initial['error'];
                wp_die(
                    $error['data']['status'] === 503
                        ? esc_html__('Ship updates are temporarily unavailable. Reload this page to try again.', 'helm')
                        : esc_html($error['message']),
                    esc_html__('Unable to load Helm', 'helm'),
                    ['response' => (int) $error['data']['status']],
                );
            }
            $liveCursors[$channel] = $initial['cursor'];
        }

        add_action('admin_enqueue_scripts', function () use ($handle, $shipPostId, $diagnostics, $liveCursors, $clock): void {
            $origin = $this->container->get(Origin::class);
            $originId = $origin->isInitialized() ? $origin->config()->id : null;

            wp_add_inline_script(
                $handle,
                'window.helm = window.helm || {};'
                . 'window.helm.settings = ' . wp_json_encode([
                    'clock'        => $clock,
                    'diagnostics'  => $diagnostics,
                    'starCatalog'  => $this->container->get(CatalogController::class)->manifest(),
                    'datacoreNamespace' => home_url('/') . '#' . $originId,
                    'debug'        => defined('WP_DEBUG') && WP_DEBUG,
                    'userId'       => get_current_user_id(),
                    'shipId'       => $shipPostId,
                    'liveCursors'  => $liveCursors,
                    'reverb'       => $this->container->get(ReverbSettings::class)->browser(),
                ], JSON_HEX_TAG | JSON_HEX_AMP) . ';',
                'before',
            );
        });
    }

    /**
     * Preload REST API responses and inject middleware.
     *
     * @param string[] $paths REST-root-relative paths to preload (e.g. "/helm/v1/ships/1").
     */
    private function preloadRestPaths(array $paths): void
    {
        /** @var array<string, array{body: mixed, headers: array<string, string>}> $preloaded */
        $preloaded = array_reduce($paths, 'rest_preload_api_request', []);

        add_action('admin_enqueue_scripts', function () use ($preloaded): void {
            wp_add_inline_script(
                'wp-api-fetch',
                sprintf(
                    'wp.apiFetch.use(wp.apiFetch.createPreloadingMiddleware(%s));',
                    wp_json_encode($preloaded, JSON_HEX_TAG | JSON_HEX_AMP)
                ),
                'after',
            );
        });
    }

    /**
     * Enqueue a JS + CSS bundle from the build directory.
     *
     * @param string   $handle   WP handle for the script/style.
     * @param string   $entry    Build entry name (maps to build/{entry}.js).
     * @param string[] $cssDeps  Style handles this bundle depends on.
     */
    private function enqueueBundle(string $handle, string $entry, array $cssDeps = []): void
    {
        $asset = AssetManifest::load($entry);
        if ($asset === null) {
            return;
        }

        add_action('admin_enqueue_scripts', function () use ($handle, $entry, $asset, $cssDeps): void {
            $dependencies = $asset['dependencies'];

            if ($handle === 'helm-bridge' && ! in_array('wp-commands', $dependencies, true)) {
                $dependencies[] = 'wp-commands';
            }

            if ($handle === 'helm-live' && ! in_array('heartbeat', $dependencies, true)) {
                $dependencies[] = 'heartbeat';
            }

            // Keep the bundles ordered with WordPress's inline store initialization.
            wp_enqueue_script(
                $handle,
                HELM_URL . "build/{$entry}.js",
                $dependencies,
                $asset['version'],
                ['in_footer' => true],
            );

            $cssFile = HELM_PATH . "build/{$entry}.css";
            if (file_exists($cssFile)) {
                wp_enqueue_style(
                    $handle,
                    HELM_URL . "build/{$entry}.css",
                    $cssDeps,
                    $asset['version'],
                );
            }
        });
    }
}
