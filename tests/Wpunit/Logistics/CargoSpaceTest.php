<?php

declare(strict_types=1);

namespace Tests\Wpunit\Logistics;

use Helm\Database\Schema;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Logistics\CargoSpace;
use Helm\Products\Contracts\ProductRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class CargoSpaceTest extends WPTestCase
{
    public function test_mixed_cargo_volume_loads_cold_products_in_one_query(): void
    {
        $this->tester->haveOrigin();
        $ship = $this->tester->haveShip();
        $ore = helm(ProductRepository::class)->findBySlug('iron_ore');
        $sensor = $this->tester->haveProduct(['slug' => 'cargo_spare', 'type' => 'sensor', 'footprint' => 2]);
        foreach ([[$ore, 10], [$sensor, 3]] as [$product, $quantity]) {
            helm(InventoryRepository::class)->insert(new Item([
                'user_id' => $ship->ownerId(), 'product_id' => $product->id, 'quantity' => $quantity,
                'location_type' => LocationType::Ship, 'location_id' => $ship->postId(),
            ]));
            wp_cache_delete($product->id, 'helm_products');
        }
        $queries = [];
        $table = Schema::table(Schema::TABLE_PRODUCTS);
        $record = static function (string $sql) use ($table, &$queries): string {
            if (str_contains($sql, "SELECT * FROM {$table} WHERE id")) {
                $queries[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $record);
        try {
            $volume = helm(CargoSpace::class)->usedVolume($ship->ownerId(), LocationType::Ship, $ship->postId());
        } finally {
            remove_filter('query', $record);
        }
        // Iron uses its resource-specific volume; equipment uses its catalog footprint.
        $this->assertSame(7.0, $volume);
        $this->assertCount(1, $queries);
    }
}
