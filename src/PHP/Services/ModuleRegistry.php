<?php
namespace SeoMaestro\Services;

use SeoMaestro\Settings;

/**
 * Static registry of all SEO Maestro modules.
 */
class ModuleRegistry {

    /**
     * Per-request cache for `get_definitions()` so callers like `is_enabled()`
     * that fire multiple times per request don't rebuild the 17-entry array.
     *
     * @var array<string, array>|null
     */
    private static $definitions_cache = null;

    /**
     * Get all module definitions.
     *
     * @return array<string, array{title: string, description: string, icon: string, is_featured: bool, has_settings: bool, settings_url: string}>
     */
    public static function get_definitions() {
        if ( null !== self::$definitions_cache ) {
            return self::$definitions_cache;
        }
        self::$definitions_cache = array(
            'content-ai'       => array(
                'title'        => __( 'Content AI', 'seo-maestro' ),
                'description'  => __( 'Use AI to optimize and write SEO-friendly content.', 'seo-maestro' ),
                'icon'         => 'robot',
                'is_featured'  => true,
                'has_settings' => false,
                'settings_url' => '',
            ),
            '404-monitor'      => array(
                'title'        => __( '404 Monitor', 'seo-maestro' ),
                'description'  => __( 'Monitor 404 errors on your site. Redirect visitors to working pages.', 'seo-maestro' ),
                'icon'         => 'warning',
                'is_featured'  => true,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#404_monitor',
            ),
            'acf'              => array(
                'title'        => __( 'ACF', 'seo-maestro' ),
                'description'  => __( 'Read and analyze content written in Advanced Custom Fields.', 'seo-maestro' ),
                'icon'         => 'appstore',
                'is_featured'  => true,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#acf',
                'requires'     => array( 'Advanced Custom Fields' => 'function:get_field_objects' ),
            ),
            'amp'              => array(
                'title'        => __( 'AMP', 'seo-maestro' ),
                'description'  => __( 'Make work with AMP framework for Accelerated Mobile Pages.', 'seo-maestro' ),
                'icon'         => 'thunderbolt',
                'is_featured'  => true,
                'has_settings' => false,
                'settings_url' => '',
                'requires'     => array( 'AMP' => 'function:amp_is_request' ),
            ),
            'bbpress'          => array(
                'title'        => __( 'bbPress', 'seo-maestro' ),
                'description'  => __( 'Enable bbPress Forum SEO-friendly by adding SEO controls.', 'seo-maestro' ),
                'icon'         => 'message',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#bbpress',
                'requires'     => array( 'bbPress' => 'function:bbpress' ),
            ),
            'buddypress'       => array(
                'title'        => __( 'BuddyPress', 'seo-maestro' ),
                'description'  => __( 'Enable BuddyPress social network SEO features.', 'seo-maestro' ),
                'icon'         => 'team',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#buddypress',
                'requires'     => array( 'BuddyPress' => 'function:buddypress' ),
            ),
            'image-seo'        => array(
                'title'        => __( 'Image SEO', 'seo-maestro' ),
                'description'  => __( 'Advanced Image SEO to add alt text and title automatically.', 'seo-maestro' ),
                'icon'         => 'picture',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#image_seo',
            ),
            'instant-indexing' => array(
                'title'        => __( 'Instant Indexing', 'seo-maestro' ),
                'description'  => __( 'Notify search engines via IndexNow API instantly.', 'seo-maestro' ),
                'icon'         => 'rocket',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-status-tools&tab=instant-indexing',
            ),
            'link-counter'     => array(
                'title'        => __( 'Link Counter', 'seo-maestro' ),
                'description'  => __( 'Count and track internal and external links in content.', 'seo-maestro' ),
                'icon'         => 'link',
                'is_featured'  => false,
                'has_settings' => false,
                'settings_url' => '',
            ),
            'local-seo'        => array(
                'title'        => __( 'Local SEO', 'seo-maestro' ),
                'description'  => __( 'Local business schema and location-based SEO features.', 'seo-maestro' ),
                'icon'         => 'environment',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#local_seo',
            ),
            'rich-snippet'     => array(
                'title'        => __( 'Rich Snippet', 'seo-maestro' ),
                'description'  => __( 'Add structured data and schema markup to your content.', 'seo-maestro' ),
                'icon'         => 'star',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#rich_snippet',
            ),
            'role-manager'     => array(
                'title'        => __( 'Role Manager', 'seo-maestro' ),
                'description'  => __( 'Control which roles can access SEO Maestro features.', 'seo-maestro' ),
                'icon'         => 'safety',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#permissions',
                'affects_menu' => true,
            ),
            'seo-analysis'     => array(
                'title'        => __( 'Site Auditor', 'seo-maestro' ),
                'description'  => __( 'Site-wide SEO analysis, logs, and scheduled-job status tools.', 'seo-maestro' ),
                'icon'         => 'search',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-status-tools',
                'affects_menu' => true,
            ),
            'sitemap'          => array(
                'title'        => __( 'Sitemap', 'seo-maestro' ),
                'description'  => __( 'XML sitemap generation and management.', 'seo-maestro' ),
                'icon'         => 'cluster',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#sitemap',
            ),
            'woocommerce'      => array(
                'title'        => __( 'WooCommerce', 'seo-maestro' ),
                'description'  => __( 'WooCommerce product SEO optimization.', 'seo-maestro' ),
                'icon'         => 'shopping-cart',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#woocommerce',
                'requires'     => array( 'WooCommerce' => 'class:WooCommerce' ),
            ),
            'web-stories'      => array(
                'title'        => __( 'Web Stories', 'seo-maestro' ),
                'description'  => __( 'Google Web Stories SEO support and optimization.', 'seo-maestro' ),
                'icon'         => 'play-circle',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#web_stories',
                'requires'     => array( 'Web Stories' => 'const:WEBSTORIES_VERSION' ),
            ),
        );

        return self::$definitions_cache;
    }

    /**
     * Get all modules with their enabled state.
     *
     * Each entry gets these flags:
     *   - `slug`               — the module's slug.
     *   - `user_enabled`       — whether the user toggled it on in Modules.
     *   - `dependencies_met`   — whether all `requires` checks pass.
     *   - `enabled`            — convenience: user_enabled && dependencies_met.
     *   - `missing_requires`   — array of human labels that aren't satisfied.
     *   - `is_integration`     — whether this module bridges a third-party plugin
     *                            (derived from `requires`); used by the Modules
     *                            UI to render built-in vs. integration sections.
     *
     * @since 1.0.0 Added `is_integration` so the UI can group modules.
     *
     * @return array<string, array>
     */
    public static function get_all() {
        $definitions = self::get_definitions();
        $enabled     = self::get_enabled_slugs();

        foreach ( $definitions as $slug => &$module ) {
            $missing                    = self::resolve_missing_requires( $module );
            $module['slug']             = $slug;
            $module['user_enabled']     = in_array( $slug, $enabled, true );
            $module['dependencies_met'] = empty( $missing );
            $module['missing_requires'] = $missing;
            $module['enabled']          = $module['user_enabled'] && $module['dependencies_met'];
            $module['is_integration']   = ! empty( $module['requires'] );
        }

        return $definitions;
    }

    /**
     * Resolve which of a module's `requires` entries are missing.
     *
     * `requires` is `[ 'Display label' => 'class:Name' | 'function:name' | 'const:NAME' ]`.
     *
     * @since 1.0.0
     *
     * @param array $module A module definition.
     *
     * @return array<int, string> Human labels of missing dependencies (empty if all satisfied).
     */
    private static function resolve_missing_requires( array $module ) {
        if ( empty( $module['requires'] ) || ! is_array( $module['requires'] ) ) {
            return array();
        }

        $missing = array();
        foreach ( $module['requires'] as $label => $spec ) {
            if ( ! self::check_requirement( (string) $spec ) ) {
                $missing[] = (string) $label;
            }
        }
        return $missing;
    }

    /**
     * Test a single requirement spec.
     *
     * @since 1.0.0
     *
     * @param string $spec One of `class:Name`, `function:name`, `const:NAME`, `post_type:slug`.
     *
     * @return bool
     */
    private static function check_requirement( $spec ) {
        $parts = explode( ':', $spec, 2 );
        if ( count( $parts ) !== 2 ) {
            return false;
        }
        list( $kind, $target ) = $parts;
        switch ( $kind ) {
            case 'class':
                return class_exists( $target );
            case 'function':
                return function_exists( $target );
            case 'const':
                return defined( $target );
            case 'post_type':
                return function_exists( 'post_type_exists' ) && post_type_exists( $target );
        }
        return false;
    }

    /**
     * Whether a module's underlying-plugin dependencies are met.
     *
     * @since 1.0.0
     *
     * @param string $slug Module slug.
     *
     * @return bool
     */
    public static function dependencies_met( $slug ) {
        $defs = self::get_definitions();
        if ( ! isset( $defs[ $slug ] ) ) {
            return false;
        }
        return empty( self::resolve_missing_requires( $defs[ $slug ] ) );
    }

    /**
     * Get the array of enabled module slugs from settings.
     *
     * @return array<string>
     */
    private static function get_enabled_slugs() {
        $enabled = Settings::get_raw( 'modules', 'enabled', array() );
        return is_array( $enabled ) ? $enabled : array();
    }

    /**
     * Get only the enabled module slugs.
     *
     * @return array<string>
     */
    public static function get_enabled() {
        return self::get_enabled_slugs();
    }

    /**
     * Check if a specific module is enabled and its dependencies are met.
     *
     * A module is "enabled" only if (a) the user toggled it on in the Modules
     * page AND (b) its underlying-plugin dependencies (if any) are satisfied.
     *
     * @since 1.0.0
     *
     * @param string $slug Module slug.
     *
     * @return bool
     */
    public static function is_enabled( $slug ) {
        if ( ! in_array( $slug, self::get_enabled_slugs(), true ) ) {
            return false;
        }
        return self::dependencies_met( $slug );
    }

    /**
     * Toggle a module's enabled state.
     *
     * @param string $slug    Module slug.
     * @param bool   $enabled Whether to enable or disable.
     * @return bool True if slug is valid and was toggled.
     */
    public static function toggle( $slug, $enabled ) {
        $definitions = self::get_definitions();
        if ( ! isset( $definitions[ $slug ] ) ) {
            return false;
        }

        $current = self::get_enabled_slugs();

        if ( $enabled ) {
            if ( ! in_array( $slug, $current, true ) ) {
                $current[] = $slug;
            }
        } else {
            $current = array_values( array_diff( $current, array( $slug ) ) );
        }

        Settings::update_from_nested(
            array(
                'modules' => array(
                    'enabled' => $current,
                ),
            )
        );

        return true;
    }
}
