<?php
namespace StatuteSeo\Services;

use StatuteSeo\Settings;

/**
 * Static registry of all Statute SEO modules.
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
     * The optional `requires_cloud` flag marks modules that cannot be configured
     * until the site is connected to Statute Cloud. Consumers (Modules.vue) use
     * this to swap the "Settings" button for a "Connect" button.
     *
     * @since 1.0.0 Added `requires_cloud` flag as part of spec 049 (Content AI).
     *
     * @return array<string, array{title: string, description: string, icon: string, is_featured: bool, has_settings: bool, settings_url: string, requires_cloud?: bool, requires?: array<string, string>}>
     */
    public static function get_definitions() {
        if ( null !== self::$definitions_cache ) {
            return self::$definitions_cache;
        }
        self::$definitions_cache = array(
            'content-ai'       => array(
                'title'          => __( 'Content AI', 'statute-seo' ),
                'description'    => __( 'Connect Statute Cloud to generate AI-powered meta titles, descriptions, related keywords, and readability suggestions for your posts.', 'statute-seo' ),
                'icon'           => 'robot',
                'is_featured'    => true,
                'has_settings'   => true,
                'settings_url'   => 'admin.php?page=statute-seo-settings#content_ai',
                'requires_cloud' => true,
            ),
            '404-monitor'      => array(
                'title'        => __( '404 Monitor', 'statute-seo' ),
                'description'  => __( 'Monitor 404 errors on your site. Redirect visitors to working pages.', 'statute-seo' ),
                'icon'         => 'warning',
                'is_featured'  => true,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#404_monitor',
            ),
            'acf'              => array(
                'title'        => __( 'ACF', 'statute-seo' ),
                'description'  => __( 'Read and analyze content written in Advanced Custom Fields.', 'statute-seo' ),
                'icon'         => 'appstore',
                'is_featured'  => true,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#acf',
                'requires'     => array( 'Advanced Custom Fields' => 'function:get_field_objects' ),
            ),
            'amp'              => array(
                'title'        => __( 'AMP', 'statute-seo' ),
                'description'  => __( 'Make work with AMP framework for Accelerated Mobile Pages.', 'statute-seo' ),
                'icon'         => 'thunderbolt',
                'is_featured'  => true,
                'has_settings' => false,
                'settings_url' => '',
                'requires'     => array( 'AMP' => 'function:amp_is_request' ),
            ),
            'bbpress'          => array(
                'title'        => __( 'bbPress', 'statute-seo' ),
                'description'  => __( 'Enable bbPress Forum SEO-friendly by adding SEO controls.', 'statute-seo' ),
                'icon'         => 'message',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#bbpress',
                'requires'     => array( 'bbPress' => 'function:bbpress' ),
            ),
            'buddypress'       => array(
                'title'        => __( 'BuddyPress', 'statute-seo' ),
                'description'  => __( 'Enable BuddyPress social network SEO features.', 'statute-seo' ),
                'icon'         => 'team',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#buddypress',
                'requires'     => array( 'BuddyPress' => 'function:buddypress' ),
            ),
            'image-seo'        => array(
                'title'        => __( 'Image SEO', 'statute-seo' ),
                'description'  => __( 'Advanced Image SEO to add alt text and title automatically.', 'statute-seo' ),
                'icon'         => 'picture',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#image_seo',
            ),
            'instant-indexing' => array(
                'title'        => __( 'Instant Indexing', 'statute-seo' ),
                'description'  => __( 'Notify search engines via IndexNow API instantly.', 'statute-seo' ),
                'icon'         => 'rocket',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-status-tools&tab=instant-indexing',
            ),
            'link-counter'     => array(
                'title'        => __( 'Link Counter', 'statute-seo' ),
                'description'  => __( 'Count and track internal and external links in content.', 'statute-seo' ),
                'icon'         => 'link',
                'is_featured'  => false,
                'has_settings' => false,
                'settings_url' => '',
            ),
            'local-seo'        => array(
                'title'        => __( 'Local SEO', 'statute-seo' ),
                'description'  => __( 'Local business schema and location-based SEO features.', 'statute-seo' ),
                'icon'         => 'environment',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#local_seo',
            ),
            'rich-snippet'     => array(
                'title'        => __( 'Rich Snippet', 'statute-seo' ),
                'description'  => __( 'Add structured data and schema markup to your content.', 'statute-seo' ),
                'icon'         => 'star',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#rich_snippet',
            ),
            'redirections'     => array(
                'title'        => __( 'Redirections', 'statute-seo' ),
                'description'  => __( 'Manage URL redirects, auto-redirect slug changes, and convert 404s into redirects.', 'statute-seo' ),
                'icon'         => 'swap',
                'is_featured'  => true,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#redirections',
                'affects_menu' => true,
            ),
            'role-manager'     => array(
                'title'        => __( 'Role Manager', 'statute-seo' ),
                'description'  => __( 'Control which roles can access Statute SEO features.', 'statute-seo' ),
                'icon'         => 'safety',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#permissions',
                'affects_menu' => true,
            ),
            'seo-analysis'     => array(
                'title'        => __( 'Site Auditor', 'statute-seo' ),
                'description'  => __( 'Site-wide SEO analysis, logs, and scheduled-job status tools.', 'statute-seo' ),
                'icon'         => 'search',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-status-tools',
                'affects_menu' => true,
            ),
            'sitemap'          => array(
                'title'        => __( 'Sitemap', 'statute-seo' ),
                'description'  => __( 'XML sitemap generation and management.', 'statute-seo' ),
                'icon'         => 'cluster',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#sitemap',
            ),
            'woocommerce'      => array(
                'title'        => __( 'WooCommerce', 'statute-seo' ),
                'description'  => __( 'WooCommerce product SEO optimization.', 'statute-seo' ),
                'icon'         => 'shopping-cart',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#woocommerce',
                'requires'     => array( 'WooCommerce' => 'class:WooCommerce' ),
            ),
            'web-stories'      => array(
                'title'        => __( 'Web Stories', 'statute-seo' ),
                'description'  => __( 'Google Web Stories SEO support and optimization.', 'statute-seo' ),
                'icon'         => 'play-circle',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#web_stories',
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
