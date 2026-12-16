<?php

declare(strict_types=1);

namespace Tests\Wpunit\Database;

use Helm\Database\Schema;
use Helm\PostTypes\PostTypeRegistry;
use Helm\Products\Contracts\ProductRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;

final class ActivationTest extends WPTestCase
{
    public function test_first_activation_installs_the_catalog_without_an_admin_request(): void
    {
        // A newly activated plugin misses plugins_loaded and init in this request.
        $file = WP_PLUGIN_DIR . '/fresh-helm/helm.php';
        $plugin = helm();
        $plugin->boot($file);
        $hook = 'activate_' . plugin_basename($file);
        $this->assertTrue(has_action($hook));

        do_action($hook, false);

        $this->assertTrue(Schema::tablesExist());
        $this->assertNotNull($plugin->getContainer()->get(ProductRepository::class)->findBySlug('epoch_s'));
        $this->assertNotNull(term_exists('trading', PostTypeRegistry::TAXONOMY_STATION_TYPE));
    }
}
