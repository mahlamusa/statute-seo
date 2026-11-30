<?php
namespace StatuteSeo\Services;

use StatuteSeo\Abilities\AbilitiesModule;
use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Static registry of all Statute SEO modules.
 *
 * @since 1.0.0
 */
class ModuleRegistry {

    /**
     * Plugins each module needs, by module slug.
     *
     * `[ 'Display label' => 'class:Name' | 'function:name' | 'const:NAME' ]`,
     * empty for a module that needs none. Kept apart from the translated
     * definitions because {@see self::is_enabled()} runs on plugins_loaded,
     * before translations may load.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, string>>
     */
    private const REQUIRES = array(
        '404-monitor'      => array(),
        'ai-agent-access'  => array(),
        'acf'              => array( 'Advanced Custom Fields' => 'function:get_field_objects' ),
        'amp'              => array( 'AMP' => 'function:amp_is_request' ),
        'bbpress'          => array( 'bbPress' => 'function:bbpress' ),
        'buddypress'       => array( 'BuddyPress' => 'function:buddypress' ),
        'content-writer'   => array(),
        'image-seo'        => array(),
        'instant-indexing' => array(),
        'licensio-kb'      => array( 'Licensio Knowledge Base' => 'function:licensio_kb' ),
        'link-counter'     => array(),
        'local-seo'        => array(),
        'rich-snippet'     => array(),
        'redirections'     => array(),
        'role-manager'     => array(),
        'seo-analysis'     => array(),
        'sitemap'          => array(),
        'woocommerce'      => array( 'WooCommerce' => 'class:WooCommerce' ),
        'web-stories'      => array( 'Web Stories' => 'const:WEBSTORIES_VERSION' ),
    );

    /**
     * Built-in modules a site starts with before it ever saves a module list.
     *
     * Left out: Local SEO, whose business schema needs details the owner has
     * not entered yet; Image SEO, which rewrites image alt and title text in
     * published content; Role Manager, an advanced permissions screen; and
     * Instant Indexing, which sends the site's addresses to IndexNow, so the
     * owner opts in to it.
     * Integration modules are not listed: they follow their partner plugin.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const DEFAULT_ENABLED = array(
        '404-monitor',
        'ai-agent-access',
        'content-writer',
        'link-counter',
        'redirections',
        'rich-snippet',
        'seo-analysis',
        'sitemap',
    );

    /**
     * Per-request cache for `get_definitions()` so callers like `is_enabled()`
     * that fire multiple times per request don't rebuild the definitions array.
     *
     * @var array<string, array>|null
     */
    private static $definitions_cache = null;

    /**
     * Get all module definitions.
     *
     * @since 1.0.0
     *
     * @return array<string, array{title: string, description: string, icon: string, has_settings: bool, settings_url: string, docs_url?: string, requires?: array<string, string>}>
     */
    public static function get_definitions() {
        if ( null !== self::$definitions_cache ) {
            return self::$definitions_cache;
        }
        self::$definitions_cache = array(
            '404-monitor'      => array(
                'title'        => __( '404 Monitor', 'statute-seo' ),
                'description'  => __( 'Monitor 404 errors on your site. Redirect visitors to working pages.', 'statute-seo' ),
                'icon'         => 'warning',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#404_monitor',
            ),
            'ai-agent-access'  => array(
                'title'        => __( 'AI Agent Access', 'statute-seo' ),
                'description'  => __( 'Let AI agents read and improve your SEO through the WordPress Abilities API and the MCP Adapter, with your permissions, a credit limit per call and a log of every change.', 'statute-seo' ),
                'icon'         => 'robot',
                'has_settings' => false,
                'settings_url' => '',
                'docs_url'     => AbilitiesModule::DOCS_URL,
            ),
            'acf'              => array(
                'title'        => __( 'ACF', 'statute-seo' ),
                'description'  => __( 'Read and analyze content written in Advanced Custom Fields.', 'statute-seo' ),
                'icon'         => 'appstore',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#acf',
            ),
            'amp'              => array(
                'title'        => __( 'AMP', 'statute-seo' ),
                'description'  => __( 'Make work with AMP framework for Accelerated Mobile Pages.', 'statute-seo' ),
                'icon'         => 'thunderbolt',
                'has_settings' => false,
                'settings_url' => '',
            ),
            'bbpress'          => array(
                'title'        => __( 'bbPress', 'statute-seo' ),
                'description'  => __( 'Enable bbPress Forum SEO-friendly by adding SEO controls.', 'statute-seo' ),
                'icon'         => 'message',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#bbpress',
            ),
            'buddypress'       => array(
                'title'        => __( 'BuddyPress', 'statute-seo' ),
                'description'  => __( 'Enable BuddyPress social network SEO features.', 'statute-seo' ),
                'icon'         => 'team',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#buddypress',
            ),
            'content-writer'   => array(
                'title'        => __( 'Content AI writer', 'statute-seo' ),
                'description'  => __( 'Write with AI in the editor: stream text into your posts, keep a history of what the AI wrote and use your voice profiles. Paid with Statute Cloud credits.', 'statute-seo' ),
                'icon'         => 'edit',
                'has_settings' => false,
                'settings_url' => '',
            ),
            'image-seo'        => array(
                'title'        => __( 'Image SEO', 'statute-seo' ),
                'description'  => __( 'Advanced Image SEO to add alt text and title automatically.', 'statute-seo' ),
                'icon'         => 'picture',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#image_seo',
            ),
            'instant-indexing' => array(
                'title'        => __( 'Instant Indexing', 'statute-seo' ),
                'description'  => __( 'Notify search engines via IndexNow API instantly.', 'statute-seo' ),
                'icon'         => 'rocket',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-status-tools&tab=instant-indexing',
            ),
            'licensio-kb'      => array(
                'title'        => __( 'Licensio Knowledge Base', 'statute-seo' ),
                'description'  => __( 'SEO for Licensio Knowledge Base articles, categories, tags, the article archive and search results.', 'statute-seo' ),
                'icon'         => 'book',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#licensio_kb',
            ),
            'link-counter'     => array(
                'title'        => __( 'Link Counter', 'statute-seo' ),
                'description'  => __( 'Counts the internal and external links in each post when it is saved and shows them in the Links column of the posts list.', 'statute-seo' ),
                'icon'         => 'link',
                'has_settings' => false,
                'settings_url' => '',
            ),
            'local-seo'        => array(
                'title'        => __( 'Local SEO', 'statute-seo' ),
                'description'  => __( 'Local business schema and location-based SEO features.', 'statute-seo' ),
                'icon'         => 'environment',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#local_seo',
            ),
            'rich-snippet'     => array(
                'title'        => __( 'Rich Snippet', 'statute-seo' ),
                'description'  => __( 'Add structured data and schema markup to your content.', 'statute-seo' ),
                'icon'         => 'star',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#rich_snippet',
            ),
            'redirections'     => array(
                'title'        => __( 'Redirections', 'statute-seo' ),
                'description'  => __( 'Manage URL redirects, auto-redirect slug changes, and convert 404s into redirects.', 'statute-seo' ),
                'icon'         => 'swap',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#redirections',
                'affects_menu' => true,
            ),
            'role-manager'     => array(
                'title'        => __( 'Role Manager', 'statute-seo' ),
                'description'  => __( 'Control which roles can access Statute SEO features.', 'statute-seo' ),
                'icon'         => 'safety',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#permissions',
                'affects_menu' => true,
            ),
            'seo-analysis'     => array(
                'title'        => __( 'Site Auditor', 'statute-seo' ),
                'description'  => __( 'Site-wide SEO analysis, logs, and scheduled-job status tools.', 'statute-seo' ),
                'icon'         => 'search',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-status-tools',
                'affects_menu' => true,
            ),
            'sitemap'          => array(
                'title'        => __( 'Sitemap', 'statute-seo' ),
                'description'  => __( 'XML sitemap generation and management.', 'statute-seo' ),
                'icon'         => 'cluster',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#sitemap',
            ),
            'woocommerce'      => array(
                'title'        => __( 'WooCommerce', 'statute-seo' ),
                'description'  => __( 'WooCommerce product SEO optimization.', 'statute-seo' ),
                'icon'         => 'shopping-cart',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#woocommerce',
            ),
            'web-stories'      => array(
                'title'        => __( 'Web Stories', 'statute-seo' ),
                'description'  => __( 'Google Web Stories SEO support and optimization.', 'statute-seo' ),
                'icon'         => 'play-circle',
                'has_settings' => true,
                'settings_url' => 'admin.php?page=statute-seo-settings#web_stories',
            ),
        );

        foreach ( self::REQUIRES as $slug => $requires ) {
            if ( ! empty( $requires ) ) {
                self::$definitions_cache[ $slug ]['requires'] = $requires;
            }
        }

        return self::$definitions_cache;
    }

    /**
     * Get all modules with their enabled state.
     *
     * Each entry gets these flags:
     *   - `slug`               — the module's slug.
     *   - `user_enabled`       — whether the user wants it on: in the enabled
     *                            list for a built-in module, not switched off
     *                            for an integration module.
     *   - `dependencies_met`   — whether all `requires` checks pass.
     *   - `enabled`            — convenience: user_enabled && dependencies_met.
     *   - `missing_requires`   — array of human labels that aren't satisfied.
     *   - `is_integration`     — whether this module bridges a third-party plugin
     *                            (derived from `requires`); used by the Modules
     *                            UI to render built-in vs. integration sections.
     *
     * @since 1.0.0
     *
     * @return array<string, array>
     */
    public static function get_all() {
        $definitions = self::get_definitions();

        foreach ( $definitions as $slug => &$module ) {
            $missing                    = self::resolve_missing_requires( self::REQUIRES[ $slug ] );
            $module['slug']             = $slug;
            $module['user_enabled']     = self::is_wanted( $slug );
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
     * @since 1.0.0
     *
     * @param array<string, string> $requires The module's entry in {@see self::REQUIRES}.
     *
     * @return array<int, string> Human labels of missing dependencies (empty if all satisfied).
     */
    private static function resolve_missing_requires( array $requires ) {
        $missing = array();
        foreach ( $requires as $label => $spec ) {
            if ( ! self::check_requirement( (string) $spec ) ) {
                $missing[] = (string) $label;
            }
        }
        return $missing;
    }

    /**
     * Test a single requirement specification.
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
        if ( ! isset( self::REQUIRES[ $slug ] ) ) {
            return false;
        }
        return empty( self::resolve_missing_requires( self::REQUIRES[ $slug ] ) );
    }

    /**
     * Get the enabled module slugs from settings.
     *
     * A site that never saved a module list gets {@see self::DEFAULT_ENABLED}.
     * A saved list, even an empty one, is kept as it is.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private static function get_enabled_slugs() {
        $enabled = Settings::get_raw( 'modules', 'enabled', self::DEFAULT_ENABLED );
        return is_array( $enabled ) ? $enabled : array();
    }

    /**
     * Get the slugs of modules the user switched off.
     *
     * Integration modules come on by themselves while their partner plugin is
     * active, so this list remembers the ones the user turned off.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private static function get_disabled_slugs() {
        $disabled = Settings::get_raw( 'modules', 'disabled', array() );
        return is_array( $disabled ) ? $disabled : array();
    }

    /**
     * Whether the user wants a module on, ignoring its plugin dependencies.
     *
     * A built-in module is wanted when it is in the enabled list. An
     * integration module is wanted unless the user switched it off.
     *
     * @since 1.0.0
     *
     * @param string $slug Module slug.
     *
     * @return bool
     */
    private static function is_wanted( $slug ) {
        if ( ! empty( self::REQUIRES[ $slug ] ) ) {
            return ! in_array( $slug, self::get_disabled_slugs(), true );
        }
        return in_array( $slug, self::get_enabled_slugs(), true );
    }

    /**
     * Check if a specific module is enabled and its dependencies are met.
     *
     * A built-in module is on when the user has it in the enabled list. An
     * integration module is on while its partner plugin is active, unless
     * the user switched it off.
     *
     * @since 1.0.0
     *
     * @param string $slug Module slug.
     *
     * @return bool
     */
    public static function is_enabled( $slug ) {
        if ( ! isset( self::REQUIRES[ $slug ] ) || ! self::is_wanted( $slug ) ) {
            return false;
        }
        return self::dependencies_met( $slug );
    }

    /**
     * Toggle a module's enabled state.
     *
     * Switching a module off also records it in the switched-off list, so an
     * integration module stays off when its partner plugin is reactivated.
     * Switching it on removes it from that list.
     *
     * @since 1.0.0
     *
     * @param string $slug    Module slug.
     * @param bool   $enabled Whether to enable or disable.
     *
     * @return bool True if slug is valid and was toggled.
     */
    public static function toggle( $slug, $enabled ) {
        if ( ! isset( self::REQUIRES[ $slug ] ) ) {
            return false;
        }

        $current  = array_values( array_diff( self::get_enabled_slugs(), array( $slug ) ) );
        $disabled = array_values( array_diff( self::get_disabled_slugs(), array( $slug ) ) );

        if ( $enabled ) {
            $current[] = $slug;
        } else {
            $disabled[] = $slug;
        }

        Settings::update_from_nested(
            array(
                'modules' => array(
                    'enabled'  => $current,
                    'disabled' => $disabled,
                ),
            )
        );

        return true;
    }
}
