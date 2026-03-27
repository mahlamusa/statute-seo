<?php
namespace SeoMaestro\Services;

use SeoMaestro\Settings;

/**
 * Static registry of all SEO Maestro modules.
 */
class ModuleRegistry {

    /**
     * Get all module definitions.
     *
     * @return array<string, array{title: string, description: string, icon: string, is_featured: bool, has_settings: bool, settings_url: string}>
     */
    public static function get_definitions() {
        return array(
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
            ),
            'amp'              => array(
                'title'        => __( 'AMP', 'seo-maestro' ),
                'description'  => __( 'Make work with AMP framework for Accelerated Mobile Pages.', 'seo-maestro' ),
                'icon'         => 'thunderbolt',
                'is_featured'  => true,
                'has_settings' => false,
                'settings_url' => '',
            ),
            'analytics'        => array(
                'title'        => __( 'Analytics', 'seo-maestro' ),
                'description'  => __( 'Connect with Google Search Console and Analytics dashboard.', 'seo-maestro' ),
                'icon'         => 'line-chart',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#analytics',
            ),
            'bbpress'          => array(
                'title'        => __( 'bbPress', 'seo-maestro' ),
                'description'  => __( 'Enable bbPress Forum SEO-friendly by adding SEO controls.', 'seo-maestro' ),
                'icon'         => 'message',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#bbpress',
            ),
            'buddypress'       => array(
                'title'        => __( 'BuddyPress', 'seo-maestro' ),
                'description'  => __( 'Enable BuddyPress social network SEO features.', 'seo-maestro' ),
                'icon'         => 'team',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#buddypress',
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
                'settings_url' => 'admin.php?page=seo-maestro-instant-indexing',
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
            'redirections'     => array(
                'title'        => __( 'Redirections', 'seo-maestro' ),
                'description'  => __( 'Create and manage URL redirections for your site.', 'seo-maestro' ),
                'icon'         => 'swap',
                'is_featured'  => false,
                'has_settings' => false,
                'settings_url' => '',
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
                'settings_url' => 'admin.php?page=seo-maestro-role-manager',
            ),
            'seo-analysis'     => array(
                'title'        => __( 'SEO Analysis', 'seo-maestro' ),
                'description'  => __( 'Site-wide SEO analysis and health checks.', 'seo-maestro' ),
                'icon'         => 'search',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-site-auditor',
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
            ),
            'web-stories'      => array(
                'title'        => __( 'Web Stories', 'seo-maestro' ),
                'description'  => __( 'Google Web Stories SEO support and optimization.', 'seo-maestro' ),
                'icon'         => 'play-circle',
                'is_featured'  => false,
                'has_settings' => true,
                'settings_url' => 'admin.php?page=seo-maestro-settings#web_stories',
            ),
        );
    }

    /**
     * Get all modules with their enabled state.
     *
     * @return array<string, array>
     */
    public static function get_all() {
        $definitions = self::get_definitions();
        $enabled     = self::get_enabled_slugs();

        foreach ( $definitions as $slug => &$module ) {
            $module['slug']    = $slug;
            $module['enabled'] = in_array( $slug, $enabled, true );
        }

        return $definitions;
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
     * Check if a specific module is enabled.
     *
     * @param string $slug Module slug.
     * @return bool
     */
    public static function is_enabled( $slug ) {
        return in_array( $slug, self::get_enabled_slugs(), true );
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
