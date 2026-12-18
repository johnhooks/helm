<?php

declare(strict_types=1);

namespace Helm\PostTypes;

/**
 * Central registry for all Helm custom post types and taxonomies.
 *
 * All CPT and taxonomy slugs are defined here as constants to ensure
 * consistency across the codebase.
 */
final class PostTypeRegistry
{
    // Post Types
    public const POST_TYPE_STAR = 'helm_star';
    public const POST_TYPE_PLANET = 'helm_planet';
    public const POST_TYPE_SHIP = 'helm_ship';
    public const POST_TYPE_STATION = 'helm_station';
    public const POST_TYPE_ANOMALY = 'helm_anomaly';

    // Taxonomies
    public const TAXONOMY_CONSTELLATION = 'helm_constellation';
    public const TAXONOMY_SPECTRAL_CLASS = 'helm_spectral_class';
    public const TAXONOMY_PLANET_TYPE = 'helm_planet_type';
    public const TAXONOMY_STATION_TYPE = 'helm_station_type';
    public const TAXONOMY_ANOMALY_TYPE = 'helm_anomaly_type';

    // Meta Keys - Stars
    public const META_STAR_CATALOG_ID = '_helm_star_id';
    public const META_STAR_DISTANCE_LY = '_helm_distance_ly';
    public const META_STAR_SPECTRAL_TYPE = '_helm_spectral_type';
    public const META_STAR_RA = '_helm_ra';
    public const META_STAR_DEC = '_helm_dec';
    public const META_STAR_LUMINOSITY = '_helm_luminosity_solar';
    public const META_STAR_SYSTEM_ID = '_helm_star_system_id';
    public const META_STAR_PROPERTIES = '_helm_star_properties';
    public const META_STAR_CONFIRMED_PLANETS = '_helm_confirmed_planets';

    // Meta Keys - Planets
    public const META_PLANET_ID = '_helm_planet_id';
    public const META_PLANET_STAR_ID = '_helm_star_id';
    public const META_PLANET_ORBIT_AU = '_helm_orbit_au';
    public const META_PLANET_ORBIT_INDEX = '_helm_orbit_index';
    public const META_PLANET_RADIUS = '_helm_radius_earth';
    public const META_PLANET_MASS = '_helm_mass_earth';
    public const META_PLANET_HABITABLE = '_helm_habitable';
    public const META_PLANET_CONFIRMED = '_helm_confirmed';
    public const META_PLANET_MOONS = '_helm_moons';
    public const META_PLANET_RESOURCES = '_helm_resources';

    // Meta Keys - Ships
    public const META_SHIP_ID = '_helm_ship_id';
    public const META_SHIP_LOCATION = '_helm_location';
    public const META_SHIP_NODE_ID = '_helm_node_id';
    public const META_SHIP_CREDITS = '_helm_credits';
    public const META_SHIP_CARGO = '_helm_cargo';
    public const META_SHIP_ARTIFACTS = '_helm_artifacts';
    public const META_SHIP_FUEL = '_helm_fuel';
    public const META_SHIP_DRIVE_RANGE = '_helm_drive_range';
    public const META_SHIP_NAV_SKILL = '_helm_nav_skill';
    public const META_SHIP_NAV_EFFICIENCY = '_helm_nav_efficiency';

    /**
     * Register all post types, taxonomies, and meta.
     *
     * Taxonomies are registered first since post types reference them.
     */
    public function registerAll(): void
    {
        $this->registerTaxonomies();
        $this->registerPostTypes();
        $this->registerMeta();
    }

    /**
     * Register all custom post types.
     */
    public function registerPostTypes(): void
    {
        $this->registerStarPostType();
        $this->registerPlanetPostType();
        $this->registerShipPostType();
        $this->registerStationPostType();
        $this->registerAnomalyPostType();
    }

    /**
     * Register all taxonomies.
     */
    public function registerTaxonomies(): void
    {
        $this->registerConstellationTaxonomy();
        $this->registerSpectralClassTaxonomy();
        $this->registerPlanetTypeTaxonomy();
        $this->registerStationTypeTaxonomy();
        $this->registerAnomalyTypeTaxonomy();
    }

    /**
     * Register the Star post type.
     */
    private function registerStarPostType(): void
    {
        register_post_type(self::POST_TYPE_STAR, [
            'labels' => [
                'name' => __('Stars', 'helm'),
                'singular_name' => __('Star', 'helm'),
                'add_new' => __('Add New', 'helm'),
                'add_new_item' => __('Add New Star', 'helm'),
                'edit_item' => __('Edit Star', 'helm'),
                'new_item' => __('New Star', 'helm'),
                'view_item' => __('View Star', 'helm'),
                'search_items' => __('Search Stars', 'helm'),
                'not_found' => __('No stars found', 'helm'),
                'not_found_in_trash' => __('No stars found in Trash', 'helm'),
                'menu_name' => __('Stars', 'helm'),
            ],
            'public' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_position' => 30,
            'menu_icon' => 'dashicons-star-filled',
            'supports' => ['title', 'custom-fields', 'comments'],
            'has_archive' => false,
            'rewrite' => false,
            'show_in_rest' => true,
            'rest_base' => 'stars',
        ]);
    }

    /**
     * Register the Planet post type.
     */
    private function registerPlanetPostType(): void
    {
        register_post_type(self::POST_TYPE_PLANET, [
            'labels' => [
                'name' => __('Planets', 'helm'),
                'singular_name' => __('Planet', 'helm'),
                'add_new' => __('Add New', 'helm'),
                'add_new_item' => __('Add New Planet', 'helm'),
                'edit_item' => __('Edit Planet', 'helm'),
                'new_item' => __('New Planet', 'helm'),
                'view_item' => __('View Planet', 'helm'),
                'search_items' => __('Search Planets', 'helm'),
                'not_found' => __('No planets found', 'helm'),
                'not_found_in_trash' => __('No planets found in Trash', 'helm'),
                'menu_name' => __('Planets', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => 'edit.php?post_type=' . self::POST_TYPE_STAR,
            'supports' => ['title'],
            'hierarchical' => true, // Allows post_parent for star relationship
            'has_archive' => false,
            'rewrite' => false,
            'show_in_rest' => true,
            'rest_base' => 'planets',
        ]);
    }

    /**
     * Register the Ship post type.
     */
    private function registerShipPostType(): void
    {
        register_post_type(self::POST_TYPE_SHIP, [
            'labels' => [
                'name' => __('Ships', 'helm'),
                'singular_name' => __('Ship', 'helm'),
                'add_new' => __('Add New', 'helm'),
                'add_new_item' => __('Add New Ship', 'helm'),
                'edit_item' => __('Edit Ship', 'helm'),
                'new_item' => __('New Ship', 'helm'),
                'view_item' => __('View Ship', 'helm'),
                'search_items' => __('Search Ships', 'helm'),
                'not_found' => __('No ships found', 'helm'),
                'not_found_in_trash' => __('No ships found in Trash', 'helm'),
                'menu_name' => __('Ships', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_position' => 31,
            'menu_icon' => 'dashicons-airplane',
            'supports' => ['title'],
            'has_archive' => false,
            'rewrite' => false,
            'show_in_rest' => true,
            'rest_base' => 'ships',
            'capabilities' => [
                'create_posts' => 'do_not_allow',
            ],
            'map_meta_cap' => true,
        ]);
    }

    /**
     * Register the Station post type.
     */
    private function registerStationPostType(): void
    {
        register_post_type(self::POST_TYPE_STATION, [
            'labels' => [
                'name' => __('Stations', 'helm'),
                'singular_name' => __('Station', 'helm'),
                'add_new' => __('Add New', 'helm'),
                'add_new_item' => __('Add New Station', 'helm'),
                'edit_item' => __('Edit Station', 'helm'),
                'new_item' => __('New Station', 'helm'),
                'view_item' => __('View Station', 'helm'),
                'search_items' => __('Search Stations', 'helm'),
                'not_found' => __('No stations found', 'helm'),
                'not_found_in_trash' => __('No stations found in Trash', 'helm'),
                'menu_name' => __('Stations', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_position' => 32,
            'menu_icon' => 'dashicons-store',
            'supports' => ['title', 'author'],
            'has_archive' => false,
            'rewrite' => false,
            'show_in_rest' => true,
            'rest_base' => 'stations',
        ]);
    }

    /**
     * Register the Anomaly post type.
     */
    private function registerAnomalyPostType(): void
    {
        register_post_type(self::POST_TYPE_ANOMALY, [
            'labels' => [
                'name' => __('Anomalies', 'helm'),
                'singular_name' => __('Anomaly', 'helm'),
                'add_new' => __('Add New', 'helm'),
                'add_new_item' => __('Add New Anomaly', 'helm'),
                'edit_item' => __('Edit Anomaly', 'helm'),
                'new_item' => __('New Anomaly', 'helm'),
                'view_item' => __('View Anomaly', 'helm'),
                'search_items' => __('Search Anomalies', 'helm'),
                'not_found' => __('No anomalies found', 'helm'),
                'not_found_in_trash' => __('No anomalies found in Trash', 'helm'),
                'menu_name' => __('Anomalies', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_position' => 33,
            'menu_icon' => 'dashicons-visibility',
            'supports' => ['title'],
            'has_archive' => false,
            'rewrite' => false,
            'show_in_rest' => true,
            'rest_base' => 'anomalies',
        ]);
    }

    /**
     * Register the Constellation taxonomy.
     */
    private function registerConstellationTaxonomy(): void
    {
        register_taxonomy(self::TAXONOMY_CONSTELLATION, self::POST_TYPE_STAR, [
            'labels' => [
                'name' => __('Constellations', 'helm'),
                'singular_name' => __('Constellation', 'helm'),
                'search_items' => __('Search Constellations', 'helm'),
                'all_items' => __('All Constellations', 'helm'),
                'edit_item' => __('Edit Constellation', 'helm'),
                'update_item' => __('Update Constellation', 'helm'),
                'add_new_item' => __('Add New Constellation', 'helm'),
                'new_item_name' => __('New Constellation Name', 'helm'),
                'menu_name' => __('Constellations', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_admin_column' => true,
            'hierarchical' => false,
            'rewrite' => false,
            'show_in_rest' => true,
        ]);
    }

    /**
     * Register the Spectral Class taxonomy.
     */
    private function registerSpectralClassTaxonomy(): void
    {
        register_taxonomy(self::TAXONOMY_SPECTRAL_CLASS, self::POST_TYPE_STAR, [
            'labels' => [
                'name' => __('Spectral Classes', 'helm'),
                'singular_name' => __('Spectral Class', 'helm'),
                'search_items' => __('Search Spectral Classes', 'helm'),
                'all_items' => __('All Spectral Classes', 'helm'),
                'edit_item' => __('Edit Spectral Class', 'helm'),
                'update_item' => __('Update Spectral Class', 'helm'),
                'add_new_item' => __('Add New Spectral Class', 'helm'),
                'new_item_name' => __('New Spectral Class Name', 'helm'),
                'menu_name' => __('Spectral Classes', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_admin_column' => true,
            'hierarchical' => false,
            'rewrite' => false,
            'show_in_rest' => true,
        ]);
    }

    /**
     * Register the Planet Type taxonomy.
     */
    private function registerPlanetTypeTaxonomy(): void
    {
        register_taxonomy(self::TAXONOMY_PLANET_TYPE, self::POST_TYPE_PLANET, [
            'labels' => [
                'name' => __('Planet Types', 'helm'),
                'singular_name' => __('Planet Type', 'helm'),
                'search_items' => __('Search Planet Types', 'helm'),
                'all_items' => __('All Planet Types', 'helm'),
                'edit_item' => __('Edit Planet Type', 'helm'),
                'update_item' => __('Update Planet Type', 'helm'),
                'add_new_item' => __('Add New Planet Type', 'helm'),
                'new_item_name' => __('New Planet Type Name', 'helm'),
                'menu_name' => __('Planet Types', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_admin_column' => true,
            'hierarchical' => false,
            'rewrite' => false,
            'show_in_rest' => true,
        ]);
    }

    /**
     * Register the Station Type taxonomy.
     */
    private function registerStationTypeTaxonomy(): void
    {
        register_taxonomy(self::TAXONOMY_STATION_TYPE, self::POST_TYPE_STATION, [
            'labels' => [
                'name' => __('Station Types', 'helm'),
                'singular_name' => __('Station Type', 'helm'),
                'search_items' => __('Search Station Types', 'helm'),
                'all_items' => __('All Station Types', 'helm'),
                'edit_item' => __('Edit Station Type', 'helm'),
                'update_item' => __('Update Station Type', 'helm'),
                'add_new_item' => __('Add New Station Type', 'helm'),
                'new_item_name' => __('New Station Type Name', 'helm'),
                'menu_name' => __('Station Types', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_admin_column' => true,
            'hierarchical' => false,
            'rewrite' => false,
            'show_in_rest' => true,
        ]);
    }

    /**
     * Register the Anomaly Type taxonomy.
     */
    private function registerAnomalyTypeTaxonomy(): void
    {
        register_taxonomy(self::TAXONOMY_ANOMALY_TYPE, self::POST_TYPE_ANOMALY, [
            'labels' => [
                'name' => __('Anomaly Types', 'helm'),
                'singular_name' => __('Anomaly Type', 'helm'),
                'search_items' => __('Search Anomaly Types', 'helm'),
                'all_items' => __('All Anomaly Types', 'helm'),
                'edit_item' => __('Edit Anomaly Type', 'helm'),
                'update_item' => __('Update Anomaly Type', 'helm'),
                'add_new_item' => __('Add New Anomaly Type', 'helm'),
                'new_item_name' => __('New Anomaly Type Name', 'helm'),
                'menu_name' => __('Anomaly Types', 'helm'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_admin_column' => true,
            'hierarchical' => false,
            'rewrite' => false,
            'show_in_rest' => true,
        ]);
    }

    /**
     * Register post meta for REST API exposure.
     */
    public function registerMeta(): void
    {
        $this->registerStarMeta();
    }

    /**
     * Register star post meta for REST API.
     *
     * Only fields needed by the frontend star map are exposed.
     */
    private function registerStarMeta(): void
    {
        register_post_meta(self::POST_TYPE_STAR, self::META_STAR_CATALOG_ID, [
            'type'         => 'string',
            'single'       => true,
            'show_in_rest' => true,
        ]);

        register_post_meta(self::POST_TYPE_STAR, self::META_STAR_SPECTRAL_TYPE, [
            'type'         => 'string',
            'single'       => true,
            'show_in_rest' => true,
        ]);

        register_post_meta(self::POST_TYPE_STAR, self::META_STAR_DISTANCE_LY, [
            'type'         => 'number',
            'single'       => true,
            'show_in_rest' => true,
        ]);

        register_post_meta(self::POST_TYPE_STAR, self::META_STAR_PROPERTIES, [
            'type'         => 'object',
            'single'       => true,
            'default'      => [],
            'show_in_rest' => [
                'schema' => [
                    'type'                 => 'object',
                    'additionalProperties' => true,
                ],
            ],
        ]);
    }

    /**
     * Get all post type slugs.
     *
     * @return array<string>
     */
    public static function getPostTypes(): array
    {
        return [
            self::POST_TYPE_STAR,
            self::POST_TYPE_PLANET,
            self::POST_TYPE_SHIP,
            self::POST_TYPE_STATION,
            self::POST_TYPE_ANOMALY,
        ];
    }

    /**
     * Get all taxonomy slugs.
     *
     * @return array<string>
     */
    public static function getTaxonomies(): array
    {
        return [
            self::TAXONOMY_CONSTELLATION,
            self::TAXONOMY_SPECTRAL_CLASS,
            self::TAXONOMY_PLANET_TYPE,
            self::TAXONOMY_STATION_TYPE,
            self::TAXONOMY_ANOMALY_TYPE,
        ];
    }
}
