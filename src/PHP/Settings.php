<?php
namespace StatuteSeo;

use StatuteSeo\Abilities\AbilitiesSetting;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Services\AcfFieldOptions;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Writing\ImageHouseStyle;
use StatuteSeo\Cloud\Hub\HubSyncSetting;
use StatuteSeo\Sitemap\SitemapCache;

defined( 'ABSPATH' ) || exit;

/**
 * Nested settings schema and get/set.
 *
 * Single storage model: option[group_id][field_key] = value.
 * Only values that differ from the schema default are stored, so a key
 * missing from the option means the setting is still at its default and
 * the user never chose a value for it.
 * No flat keys; no backward compatibility.
 *
 * @since 1.0.0
 */
class Settings {

    const OPTION_KEY = 'statute_seo_settings';

    const MASK_PLACEHOLDER = '********';

    /**
     * Per-request caches so the schema, nav metadata, and nav groups are built
     * (with translations and filter calls) at most once per request.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>|null
     */
    private static $schema_cache = null;

    /**
     * Per-request cache for {@see get_nav_metadata()}.
     *
     * @since 1.0.0
     *
     * @var array<string, array>|null
     */
    private static $nav_metadata_cache = null;

    /**
     * Per-request cache for {@see get_nav_groups()}.
     *
     * @since 1.0.0
     *
     * @var array<int, array{key: string, label: string}>|null
     */
    private static $nav_groups_cache = null;

    /**
     * Ordered list of sub-nav groups exposed in the Settings admin page.
     *
     * The Vue admin reads this verbatim to render the sub-nav sidebar; PHP is
     * the single source of truth for grouping and ordering. Add-on plugins can
     * filter `statute_seo_settings_nav_groups` to register new groups.
     *
     * @since 1.0.0
     *
     * @return array<int, array{key: string, label: string}>
     */
    public static function get_nav_groups() {
        if ( null !== self::$nav_groups_cache ) {
            return self::$nav_groups_cache;
        }

        $groups = array(
            array(
                'key'   => 'core',
                'label' => __( 'Core', 'statute-seo' ),
            ),
            array(
                'key'   => 'output',
                'label' => __( 'Output', 'statute-seo' ),
            ),
            array(
                'key'   => 'tools',
                'label' => __( 'Tools', 'statute-seo' ),
            ),
            array(
                'key'   => 'integrations',
                'label' => __( 'Integrations', 'statute-seo' ),
            ),
        );

        self::$nav_groups_cache = apply_filters( 'statute_seo_settings_nav_groups', $groups );
        return self::$nav_groups_cache;
    }

    /**
     * Per-group nav metadata applied to every settings group at schema build time.
     *
     * Each entry declares:
     *   - `nav_group`         — which sub-nav group renders the section (key from {@see get_nav_groups()}).
     *   - `icon`              — icon slug rendered next to the sub-nav label.
     *   - `gated_by_module`   — optional; section is hidden when this module slug is not enabled.
     *
     * Groups without an entry here are still saveable via REST but do not appear
     * in the sub-nav (matches the historical behavior for internal-only groups
     * like `modules`, and `content_ai`, `ai_images` and `hub`, whose settings are
     * edited on the AI page instead).
     *
     * @since 1.0.0
     *
     * @return array<string, array{nav_group: string, icon: string, gated_by_module?: string}>
     */
    public static function get_nav_metadata() {
        if ( null !== self::$nav_metadata_cache ) {
            return self::$nav_metadata_cache;
        }

        $metadata = array(
            'general'            => array(
                'nav_group' => 'core',
                'icon'      => 'settings',
            ),
            'titles'             => array(
                'nav_group' => 'core',
                'icon'      => 'tag',
            ),
            'optimization'       => array(
                'nav_group' => 'core',
                'icon'      => 'wand',
            ),
            'social'             => array(
                'nav_group' => 'output',
                'icon'      => 'image',
            ),
            'sitemap'            => array(
                'nav_group' => 'output',
                'icon'      => 'map',
            ),
            'llms_txt'           => array(
                'nav_group' => 'output',
                'icon'      => 'spark',
            ),
            'image_seo'          => array(
                'nav_group' => 'output',
                'icon'      => 'image',
            ),
            'rich_snippet'       => array(
                'nav_group' => 'output',
                'icon'      => 'code',
            ),
            '404_monitor'        => array(
                'nav_group'       => 'tools',
                'icon'            => 'warn',
                'gated_by_module' => '404-monitor',
            ),
            'broken_links'       => array(
                'nav_group' => 'tools',
                'icon'      => 'link',
            ),
            'search_console'     => array(
                'nav_group' => 'tools',
                'icon'      => 'compass',
            ),
            'instant_indexing'   => array(
                'nav_group'       => 'tools',
                'icon'            => 'bolt',
                'gated_by_module' => 'instant-indexing',
            ),
            'crawl_optimization' => array(
                'nav_group' => 'tools',
                'icon'      => 'filter',
            ),
            'email_reports'      => array(
                'nav_group' => 'tools',
                'icon'      => 'mail',
            ),
            'redirections'       => array(
                'nav_group'       => 'tools',
                'icon'            => 'link',
                'gated_by_module' => 'redirections',
            ),
            'woocommerce'        => array(
                'nav_group'       => 'integrations',
                'icon'            => 'plug',
                'gated_by_module' => 'woocommerce',
            ),
            'licensio_kb'        => array(
                'nav_group'       => 'integrations',
                'icon'            => 'log',
                'gated_by_module' => 'licensio-kb',
            ),
            'local_seo'          => array(
                'nav_group' => 'integrations',
                'icon'      => 'compass',
            ),
            'web_stories'        => array(
                'nav_group'       => 'integrations',
                'icon'            => 'music',
                'gated_by_module' => 'web-stories',
            ),
            'acf'                => array(
                'nav_group'       => 'integrations',
                'icon'            => 'tag',
                'gated_by_module' => 'acf',
            ),
            'bbpress'            => array(
                'nav_group'       => 'integrations',
                'icon'            => 'log',
                'gated_by_module' => 'bbpress',
            ),
            'buddypress'         => array(
                'nav_group'       => 'integrations',
                'icon'            => 'home',
                'gated_by_module' => 'buddypress',
            ),
        );

        self::$nav_metadata_cache = apply_filters( 'statute_seo_settings_nav_metadata', $metadata );
        return self::$nav_metadata_cache;
    }

    /**
     * Nested schema: group_id => [ 'label', 'description'?, 'fields' => [ field_key => [ 'label', 'type', 'default', 'options'? ] ] ].
     *
     * Nav metadata (sub-nav placement, icon, gating) is merged in from
     * {@see get_nav_metadata()} so each helper method can stay focused on its
     * fields. Groups without metadata are still saveable but do not appear in
     * the sub-nav.
     *
     * @since 1.0.0
     *
     * @return array<string, array{label: string, description?: string, fields: array, nav_group?: string, icon?: string, gated_by_module?: string}>
     */
    public static function get_schema() {
        if ( null !== self::$schema_cache ) {
            return self::$schema_cache;
        }

        $schema = array(
            // The 'api' / API Keys group was removed when AI features moved to
            // the Statute Cloud connector. Tokens are stored encrypted via the
            // OAuth flow now; users never paste raw API keys.
            'optimization'       => array(
                'label'       => __( 'Optimization', 'statute-seo' ),
                'description' => __( 'Control how and where optimizations are applied.', 'statute-seo' ),
                'fields'      => array(
                    'post_types' => array(
                        'label'     => __( 'Post types', 'statute-seo' ),
                        'help'      => __( 'Which post types appear in the SEO optimization queue. Only selected types will be analyzed and scored.', 'statute-seo' ),
                        'type'      => 'multiselect',
                        'item_type' => 'post_type',
                        'default'   => TrackedPostTypes::defaults(),
                        'options'   => array(),
                    ),
                ),
            ),
            'titles'             => self::get_titles_schema(),
            'general'            => self::get_general_schema(),
            'social'             => self::get_social_schema(),
            'sitemap'            => self::get_sitemap_schema(),
            'llms_txt'           => self::get_llms_txt_schema(),
            'image_seo'          => self::get_image_seo_schema(),
            'woocommerce'        => self::get_woocommerce_schema(),
            'licensio_kb'        => self::get_licensio_kb_schema(),
            'rich_snippet'       => self::get_rich_snippet_schema(),
            'local_seo'          => self::get_local_seo_schema(),
            '404_monitor'        => self::get_404_monitor_schema(),
            'web_stories'        => self::get_web_stories_schema(),
            'instant_indexing'   => self::get_instant_indexing_schema(),
            'crawl_optimization' => self::get_crawl_optimization_schema(),
            'email_reports'      => self::get_email_reports_schema(),
            'broken_links'       => self::get_broken_links_schema(),
            'search_console'     => self::get_search_console_schema(),
            'redirections'       => self::get_redirections_schema(),
            'content_ai'         => self::get_content_ai_schema(),
            'ai_images'          => self::get_ai_images_schema(),
            'hub'                => HubSyncSetting::schema(),
            'abilities'          => AbilitiesSetting::schema(),
            'modules'            => array(
                'label'       => __( 'Modules', 'statute-seo' ),
                'description' => __( 'Enabled modules', 'statute-seo' ),
                'fields'      => array(
                    'enabled'  => array(
                        'label'   => __( 'Enabled modules', 'statute-seo' ),
                        'help'    => __( 'List of active built-in modules, one slug per line. Disabling a module turns off all of its features site-wide.', 'statute-seo' ),
                        'type'    => 'array',
                        'default' => ModuleRegistry::DEFAULT_ENABLED,
                    ),
                    'disabled' => array(
                        'label'   => __( 'Switched-off modules', 'statute-seo' ),
                        'help'    => __( 'Modules you switched off. Integration modules turn on by themselves while their partner plugin is active, except the ones listed here.', 'statute-seo' ),
                        'type'    => 'array',
                        'default' => array(),
                    ),
                ),
            ),
            'acf'                => array(
                'label'       => __( 'ACF Integration', 'statute-seo' ),
                'description' => __( 'Control which ACF fields are included in SEO content analysis.', 'statute-seo' ),
                'fields'      => array(
                    'analyze_fields' => array(
                        'label'   => __( 'Fields to analyze', 'statute-seo' ),
                        'help'    => __( 'Which ACF custom fields are included when calculating SEO scores. Choose All fields or select specific fields.', 'statute-seo' ),
                        'type'    => 'multiselect',
                        'default' => array( 'all' ),
                        'options' => array(),
                    ),
                ),
            ),
            'bbpress'            => array(
                'label'       => __( 'bbPress SEO', 'statute-seo' ),
                'description' => __( 'Control SEO settings for bbPress forums, topics, and replies.', 'statute-seo' ),
                'fields'      => array(
                    'forum_title'    => array(
                        'label'   => __( 'Forum title format', 'statute-seo' ),
                        'help'    => __( 'Template for the browser title on individual forum pages. Supports the same variables as other title format fields.', 'statute-seo' ),
                        'type'    => 'string',
                        'default' => '%forum_title% %sep% %sitename%',
                    ),
                    'topic_title'    => array(
                        'label'   => __( 'Topic title format', 'statute-seo' ),
                        'help'    => __( 'Template for the browser title on individual topic pages. Supports topic and forum name variables.', 'statute-seo' ),
                        'type'    => 'string',
                        'default' => '%topic_title% %sep% %forum_title% %sep% %sitename%',
                    ),
                    'noindex_forums' => array(
                        'label'   => __( 'Noindex forums', 'statute-seo' ),
                        'help'    => __( 'Forums selected here will carry a noindex directive so search engines do not index them.', 'statute-seo' ),
                        'type'    => 'multiselect',
                        'default' => array(),
                        'options' => array(),
                    ),
                    'enable_schema'  => array(
                        'label'   => __( 'Enable QAPage schema', 'statute-seo' ),
                        'help'    => __( 'When on, topic pages output QAPage schema markup, which can earn rich results in Google Search.', 'statute-seo' ),
                        'type'    => 'boolean',
                        'default' => true,
                    ),
                ),
            ),
            'buddypress'         => array(
                'label'       => __( 'BuddyPress SEO', 'statute-seo' ),
                'description' => __( 'Control SEO settings for BuddyPress members, groups, and activity.', 'statute-seo' ),
                'fields'      => array(
                    'member_title'       => array(
                        'label'   => __( 'Member profile title', 'statute-seo' ),
                        'help'    => __( 'Template for the browser title on BuddyPress member profile pages. Supports user name and site name variables.', 'statute-seo' ),
                        'type'    => 'string',
                        'default' => '%user_name% - %sitename%',
                    ),
                    'member_description' => array(
                        'label'   => __( 'Member profile description', 'statute-seo' ),
                        'help'    => __( 'Default meta description for member profile pages when no bio is available.', 'statute-seo' ),
                        'type'    => 'string',
                        'default' => 'View %user_name% profile on %sitename%.',
                    ),
                    'group_title'        => array(
                        'label'   => __( 'Group title', 'statute-seo' ),
                        'help'    => __( 'Template for the browser title on BuddyPress group pages. Supports group name and site name variables.', 'statute-seo' ),
                        'type'    => 'string',
                        'default' => '%group_name% - %sitename%',
                    ),
                    'group_description'  => array(
                        'label'   => __( 'Group description', 'statute-seo' ),
                        'help'    => __( 'Default meta description for BuddyPress group pages when no group description is available.', 'statute-seo' ),
                        'type'    => 'string',
                        'default' => '%group_description%',
                    ),
                    'noindex_members'    => array(
                        'label'   => __( 'Noindex member profiles', 'statute-seo' ),
                        'help'    => __( 'When on, member profile pages carry a noindex directive so search engines do not index individual profiles.', 'statute-seo' ),
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'noindex_groups'     => array(
                        'label'   => __( 'Noindex groups', 'statute-seo' ),
                        'help'    => __( 'When on, BuddyPress group pages carry a noindex directive so they are excluded from search results.', 'statute-seo' ),
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'noindex_activity'   => array(
                        'label'   => __( 'Noindex activity streams', 'statute-seo' ),
                        'help'    => __( 'When on, activity stream pages carry a noindex directive, preventing low-value stream URLs from appearing in search results.', 'statute-seo' ),
                        'type'    => 'boolean',
                        'default' => true,
                    ),
                ),
            ),
        );

        $nav_metadata = self::get_nav_metadata();
        foreach ( $schema as $group_id => &$group ) {
            if ( isset( $nav_metadata[ $group_id ] ) ) {
                $group = array_merge( $group, $nav_metadata[ $group_id ] );
            }
        }
        unset( $group );

        self::$schema_cache = $schema;
        return self::$schema_cache;
    }

    /**
     * Titles group schema (Rank Math field ids). Dynamic pt_* / tax_* keys are preserved on save.
     *
     * Fields carry a `section` key matching one of the `sections` slugs so the
     * Vue Settings page can render the group as multiple cards in a deliberate
     * order (posts and pages first, then homepage, then site-wide formatting,
     * indexing, archives, and special pages). Template-style fields also carry
     * a `variables` list describing the chips the TemplateEditor offers.
     *
     * @since 1.0.0
     *
     * @return array{label: string, sections: array, fields: array}
     */
    private static function get_titles_schema() {
        $default_str = '';
        $default_arr = array();

        // %sep% is offered as a regular chip so the editor renders it
        // visually rather than leaving the literal `%sep%` token as plain
        // text between other chips. It still resolves to the global
        // title-separator setting at render time.
        $sep_var        = array(
            'name'  => 'sep',
            'label' => __( 'Separator', 'statute-seo' ),
        );
        $post_vars      = array(
            array(
                'name'  => 'title',
                'label' => __( 'Post title', 'statute-seo' ),
            ),
            $sep_var,
            array(
                'name'  => 'sitename',
                'label' => __( 'Site name', 'statute-seo' ),
            ),
        );
        $post_desc_vars = array(
            array(
                'name'  => 'excerpt',
                'label' => __( 'Excerpt', 'statute-seo' ),
            ),
            array(
                'name'  => 'title',
                'label' => __( 'Post title', 'statute-seo' ),
            ),
            array(
                'name'  => 'sitename',
                'label' => __( 'Site name', 'statute-seo' ),
            ),
        );
        $page_vars      = $post_vars;
        $page_desc_vars = $post_desc_vars;
        $homepage_vars  = array(
            array(
                'name'  => 'sitename',
                'label' => __( 'Site name', 'statute-seo' ),
            ),
            $sep_var,
            array(
                'name'  => 'tagline',
                'label' => __( 'Tagline', 'statute-seo' ),
            ),
        );
        $author_vars    = array(
            array(
                'name'  => 'user_name',
                'label' => __( 'Author name', 'statute-seo' ),
            ),
            $sep_var,
            array(
                'name'  => 'sitename',
                'label' => __( 'Site name', 'statute-seo' ),
            ),
        );
        $date_vars      = array(
            array(
                'name'  => 'date',
                'label' => __( 'Date', 'statute-seo' ),
            ),
            $sep_var,
            array(
                'name'  => 'sitename',
                'label' => __( 'Site name', 'statute-seo' ),
            ),
        );
        $error_vars     = array(
            array(
                'name'  => 'sitename',
                'label' => __( 'Site name', 'statute-seo' ),
            ),
        );
        $search_vars    = array(
            array(
                'name'  => 'search_query',
                'label' => __( 'Search query', 'statute-seo' ),
            ),
            $sep_var,
            array(
                'name'  => 'sitename',
                'label' => __( 'Site name', 'statute-seo' ),
            ),
        );

        return array(
            'label'    => __( 'Titles & Meta', 'statute-seo' ),
            'sections' => array(
                'posts'         => array(
                    'label'       => __( 'Posts', 'statute-seo' ),
                    'description' => __( 'Templates used for individual blog posts when no per-post SEO title or description is set.', 'statute-seo' ),
                ),
                'pages'         => array(
                    'label'       => __( 'Pages', 'statute-seo' ),
                    'description' => __( 'Templates used for standalone pages when no per-page SEO title or description is set.', 'statute-seo' ),
                ),
                'homepage'      => array(
                    'label'       => __( 'Homepage', 'statute-seo' ),
                    'description' => __( 'SEO settings for your front page — the most-visited URL on most sites.', 'statute-seo' ),
                ),
                'site_identity' => array(
                    'label'       => __( 'Site identity & title formatting', 'statute-seo' ),
                    'description' => __( 'Site name, brand identity, and global title formatting rules that apply across the entire site.', 'statute-seo' ),
                ),
                'indexing'      => array(
                    'label'       => __( 'Indexing & robots', 'statute-seo' ),
                    'description' => __( 'Tell search engines which parts of the site to crawl and index. Misconfiguration here can hide the entire site from Google.', 'statute-seo' ),
                ),
                'archives'      => array(
                    'label'       => __( 'Archive pages', 'statute-seo' ),
                    'description' => __( 'Author and date-based archive listing pages.', 'statute-seo' ),
                ),
                'special_pages' => array(
                    'label'       => __( 'Special pages', 'statute-seo' ),
                    'description' => __( '404 error and internal search results pages.', 'statute-seo' ),
                ),
            ),
            'fields'   => array(

                // ── Posts ────────────────────────────────────────────────────
                'post_title_template'        => array(
                    'label'     => 'Post title template',
                    'help'      => 'Template used to build the SEO title on single post URLs when the post has no custom Statute SEO title.',
                    'type'      => 'string',
                    'default'   => '%title% %sep% %sitename%',
                    'section'   => 'posts',
                    'variables' => $post_vars,
                ),
                'post_description_template'  => array(
                    'label'     => 'Post description template',
                    'help'      => 'Template used to build the meta description on single posts when no custom description is set.',
                    'type'      => 'string',
                    'default'   => '%excerpt%',
                    'section'   => 'posts',
                    'variables' => $post_desc_vars,
                ),

                // ── Pages ────────────────────────────────────────────────────
                'page_title_template'        => array(
                    'label'     => 'Page title template',
                    'help'      => 'Template used to build the SEO title on standalone pages when no custom title is set.',
                    'type'      => 'string',
                    'default'   => '%title% %sep% %sitename%',
                    'section'   => 'pages',
                    'variables' => $page_vars,
                ),
                'page_description_template'  => array(
                    'label'     => 'Page description template',
                    'help'      => 'Template used to build the meta description on standalone pages when no custom description is set.',
                    'type'      => 'string',
                    'default'   => '%excerpt%',
                    'section'   => 'pages',
                    'variables' => $page_desc_vars,
                ),

                // ── Homepage ─────────────────────────────────────────────────
                'homepage_title'             => array(
                    'label'     => 'Homepage title',
                    'help'      => 'The SEO title shown in browser tabs and search results for your front page. Leave blank to use the WordPress site title.',
                    'type'      => 'string',
                    'default'   => $default_str,
                    'section'   => 'homepage',
                    'variables' => $homepage_vars,
                ),
                'homepage_description'       => array(
                    'label'   => 'Homepage description',
                    'help'    => 'The meta description for your front page. Appears in search result snippets; aim for 120-160 characters.',
                    'type'    => 'string',
                    'default' => $default_str,
                    'section' => 'homepage',
                ),
                'homepage_robots'            => array(
                    'label'   => 'Homepage robots',
                    'help'    => 'Robots directives for the front page, one per line. These override the global robots setting only for the homepage.',
                    'type'    => 'array',
                    'default' => $default_arr,
                    'section' => 'homepage',
                ),
                'homepage_advanced_robots'   => array(
                    'label'   => 'Homepage advanced robots',
                    'help'    => 'Advanced robots directives for the front page, one per line, such as max-snippet or max-image-preview.',
                    'type'    => 'array',
                    'default' => $default_arr,
                    'section' => 'homepage',
                ),

                // ── Site identity & title formatting ─────────────────────────
                'website_name'               => array(
                    'label'   => 'Website name',
                    'help'    => 'The official name of this website used in schema markup and the knowledge graph. Defaults to the WordPress site title.',
                    'type'    => 'string',
                    'default' => $default_str,
                    'section' => 'site_identity',
                ),
                'title_separator'            => array(
                    'label'   => 'Title separator',
                    'help'    => 'The character placed between the page title and site name in the browser tab, for example "My Post - My Site".',
                    'type'    => 'string',
                    'default' => '-',
                    'section' => 'site_identity',
                ),
                'rewrite_title'              => array(
                    'label'   => 'Rewrite title',
                    'help'    => 'When on, Statute SEO replaces the default WordPress title with the format you configure here.',
                    'type'    => 'boolean',
                    'default' => true,
                    'section' => 'site_identity',
                ),
                'capitalize_titles'          => array(
                    'label'   => 'Capitalize titles',
                    'help'    => 'When on, each word in automatically generated titles is capitalized (title case).',
                    'type'    => 'boolean',
                    'default' => false,
                    'section' => 'site_identity',
                ),
                'knowledgegraph_type'        => array(
                    'label'   => 'Knowledge graph type',
                    'help'    => 'Whether this site represents a Person or an Organization in the Google knowledge graph and schema output.',
                    'type'    => 'select',
                    'default' => 'Organization',
                    'section' => 'site_identity',
                    'options' => array(
                        array(
                            'value' => 'Organization',
                            'label' => 'Organization',
                        ),
                        array(
                            'value' => 'Person',
                            'label' => 'Person',
                        ),
                    ),
                ),
                'twitter_card_type'          => array(
                    'label'   => 'Twitter card type',
                    'help'    => 'The Twitter (X) card style used when pages are shared. "summary_large_image" shows a full-width image above the description.',
                    'type'    => 'string',
                    'default' => 'summary_large_image',
                    'section' => 'site_identity',
                ),

                // ── Indexing & robots ───────────────────────────────────────
                'robots_global'              => array(
                    'label'   => 'Default robots meta',
                    'help'    => 'Default value for the robots meta tag emitted in every page\'s head. This is a per-page directive, separate from the site-wide /robots.txt file edited under Status > Tools > Robots.txt.',
                    'type'    => 'string',
                    'default' => $default_str,
                    'section' => 'indexing',
                ),
                'advanced_robots_global'     => array(
                    'label'   => 'Advanced robots meta',
                    'help'    => 'Extra robots-meta directives applied site-wide, one per line. These are per-page meta tags, not entries in /robots.txt.',
                    'type'    => 'array',
                    'default' => $default_arr,
                    'section' => 'indexing',
                ),
                'noindex_empty_taxonomies'   => array(
                    'label'   => 'Noindex empty taxonomies',
                    'help'    => 'When on, category and tag archive pages with no published posts carry a noindex directive, keeping thin pages out of search results.',
                    'type'    => 'boolean',
                    'default' => false,
                    'section' => 'indexing',
                ),
                'noindex_paginated_pages'    => array(
                    'label'   => 'Noindex paginated pages',
                    'help'    => 'When on, page 2 and beyond of archive or post pagination carry a noindex directive.',
                    'type'    => 'boolean',
                    'default' => false,
                    'section' => 'indexing',
                ),

                // ── Archive pages ────────────────────────────────────────────
                'disable_author_archives'    => array(
                    'label'   => 'Disable author archives',
                    'help'    => 'When on, author archive pages redirect to the homepage so search engines do not index thin author listing pages.',
                    'type'    => 'boolean',
                    'default' => false,
                    'section' => 'archives',
                ),
                'author_archive_title'       => array(
                    'label'     => 'Author archive title',
                    'help'      => 'Template for the browser title on author archive pages.',
                    'type'      => 'string',
                    'default'   => $default_str,
                    'section'   => 'archives',
                    'variables' => $author_vars,
                ),
                'author_archive_description' => array(
                    'label'   => 'Author archive description',
                    'help'    => 'Default meta description for author archive pages when the author has no biography.',
                    'type'    => 'string',
                    'default' => $default_str,
                    'section' => 'archives',
                ),
                'disable_date_archives'      => array(
                    'label'   => 'Disable date archives',
                    'help'    => 'When on, date-based archive pages redirect to the homepage, preventing duplicate content from yearly and monthly URLs.',
                    'type'    => 'boolean',
                    'default' => false,
                    'section' => 'archives',
                ),
                'date_archive_title'         => array(
                    'label'     => 'Date archive title',
                    'help'      => 'Template for the browser title on date archive pages such as /2024/01/.',
                    'type'      => 'string',
                    'default'   => $default_str,
                    'section'   => 'archives',
                    'variables' => $date_vars,
                ),

                // ── Special pages ────────────────────────────────────────────
                '404_title'                  => array(
                    'label'     => '404 title',
                    'help'      => 'The browser title shown on your 404 error page.',
                    'type'      => 'string',
                    'default'   => $default_str,
                    'section'   => 'special_pages',
                    'variables' => $error_vars,
                ),
                'search_title'               => array(
                    'label'     => 'Search title',
                    'help'      => 'Template for the browser title on search results pages.',
                    'type'      => 'string',
                    'default'   => $default_str,
                    'section'   => 'special_pages',
                    'variables' => $search_vars,
                ),
            ),
        );
    }

    /**
     * Social group schema.
     *
     * Stores site-wide social presence defaults: profile URLs, fallback OG image,
     * and homepage OG overrides. Per-post social meta is stored on the post itself
     * via the `_statute_seo_facebook_*` / `_statute_seo_twitter_*` meta keys.
     *
     * @since 1.0.0
     *
     * @return array{label: string, fields: array}
     */
    private static function get_social_schema() {
        $default_str = '';
        return array(
            'label'  => __( 'Social', 'statute-seo' ),
            'fields' => array(
                'default_og_image'        => array(
                    'label'   => 'Default OG image',
                    'help'    => 'URL of the fallback Open Graph image used when a post has no featured image and no custom OG image.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_og_title'       => array(
                    'label'   => 'Homepage OG title',
                    'help'    => 'Open Graph title for the front page when shared on social networks. A static front page uses its own social or SEO title first; falls back to the website name when empty.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_og_description' => array(
                    'label'   => 'Homepage OG description',
                    'help'    => 'Open Graph description for the front page when shared on social networks. A static front page uses its own social or meta description first; falls back to the homepage meta description when empty.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'facebook_url'            => array(
                    'label'   => 'Facebook page URL',
                    'help'    => 'Full URL to this site\'s Facebook page or profile. Listed in the organization schema sameAs and as the article publisher in Open Graph tags.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'twitter_username'        => array(
                    'label'   => 'Twitter (X) username',
                    'help'    => 'The Twitter (X) handle for this site, without the leading @ symbol. Output as twitter:site in Twitter card meta and listed in the organization schema sameAs.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
            ),
        );
    }

    /**
     * General group schema (Rank Math field ids).
     *
     * @since 1.0.0
     *
     * @return array{label: string, fields: array}
     */
    private static function get_general_schema() {
        $default_str = '';
        $default_arr = array();
        return array(
            'label'  => __( 'General', 'statute-seo' ),
            'fields' => array(
                'strip_category_base'       => array(
                    'label'   => __( 'Strip category base', 'statute-seo' ),
                    'help'    => __( 'When on, removes the /category/ prefix from category URLs, turning /category/news/ into /news/.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'nofollow_external_links'   => array(
                    'label'   => __( 'Nofollow external links', 'statute-seo' ),
                    'help'    => __( 'When on, adds rel="nofollow" to all outbound links in post content, signalling to search engines not to pass ranking credit.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'nofollow_image_links'      => array(
                    'label'   => __( 'Nofollow image links', 'statute-seo' ),
                    'help'    => __( 'When on, adds rel="nofollow" to links in post content that point to an image file (.jpg, .png, .gif, .webp, .svg, .bmp or .ico), whether the link is internal or external.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'new_window_external_links' => array(
                    'label'   => __( 'Open external links in new window', 'statute-seo' ),
                    'help'    => __( 'When on, adds target="_blank" to outbound links so visitors are not navigated away from your site.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'breadcrumbs'               => array(
                    'label'   => __( 'Breadcrumbs', 'statute-seo' ),
                    'help'    => __( 'When on, enables the breadcrumb trail feature. Use the statute_seo_breadcrumbs() template tag to display it in your theme.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'breadcrumbs_separator'     => array(
                    'label'   => __( 'Breadcrumbs separator', 'statute-seo' ),
                    'help'    => __( 'The character placed between breadcrumb items, for example "/" produces Home / Category / Post.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '-',
                ),
                'breadcrumbs_home'          => array(
                    'label'   => __( 'Breadcrumbs home', 'statute-seo' ),
                    'help'    => __( 'The URL the home breadcrumb item links to. Leave blank to use the site URL.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'breadcrumbs_home_label'    => array(
                    'label'   => __( 'Breadcrumbs home label', 'statute-seo' ),
                    'help'    => __( 'The text label for the first breadcrumb item. Defaults to "Home" when left blank.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'google_verify'             => array(
                    'label'   => __( 'Google verification', 'statute-seo' ),
                    'help'    => __( 'Paste the meta tag content value from Google Search Console to verify site ownership. Only the content attribute value is needed.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'bing_verify'               => array(
                    'label'   => __( 'Bing verification', 'statute-seo' ),
                    'help'    => __( 'Paste the meta tag content value from Bing Webmaster Tools to verify site ownership. Only the content attribute value is needed.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'yandex_verify'             => array(
                    'label'   => __( 'Yandex verification', 'statute-seo' ),
                    'help'    => __( 'Paste the meta tag content value from Yandex Webmaster to verify site ownership. Only the content attribute value is needed.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'baidu_verify'              => array(
                    'label'   => __( 'Baidu verification', 'statute-seo' ),
                    'help'    => __( 'Paste the meta tag content value from Baidu Webmaster Tools to verify site ownership. Only the content attribute value is needed.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'pinterest_verify'          => array(
                    'label'   => __( 'Pinterest verification', 'statute-seo' ),
                    'help'    => __( 'Paste the meta tag content value from Pinterest site verification to verify site ownership. Only the content attribute value is needed.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'rss_before_content'        => array(
                    'label'   => __( 'RSS before content', 'statute-seo' ),
                    'help'    => __( 'HTML snippet injected before post content in your RSS feed, useful for adding a notice or link back to the original post.', 'statute-seo' ),
                    'type'    => 'html',
                    'default' => $default_str,
                ),
                'rss_after_content'         => array(
                    'label'   => __( 'RSS after content', 'statute-seo' ),
                    'help'    => __( 'HTML snippet injected after post content in your RSS feed, useful for adding a byline or copyright notice.', 'statute-seo' ),
                    'type'    => 'html',
                    'default' => $default_str,
                ),
                'delete_data_on_uninstall'  => array(
                    'label'   => __( 'Delete all data on uninstall', 'statute-seo' ),
                    'help'    => __( 'When on, all plugin settings and post meta are permanently removed when the plugin is deleted. Leave off to preserve data between reinstalls.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                    'danger'  => true,
                ),
            ),
        );
    }

    /**
     * Sitemap group schema (Rank Math field ids).
     *
     * @return array{label: string, fields: array}
     */
    private static function get_sitemap_schema() {
        $default_arr = array();
        return array(
            'label'  => __( 'Sitemap', 'statute-seo' ),
            'fields' => array(
                'items_per_page'         => array(
                    'label'   => 'Items per page',
                    'help'    => 'Maximum number of URLs per sitemap index page. Large sites are automatically split across multiple sitemap files.',
                    'type'    => 'integer',
                    'default' => 200,
                ),
                'include_images'         => array(
                    'label'   => 'Include images',
                    'help'    => 'When on, all images attached to posts are listed in the sitemap so search engines can discover and index them.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'include_featured_image' => array(
                    'label'   => 'Include featured image',
                    'help'    => 'When on, each post entry in the sitemap includes its featured image, helping search engines associate images with pages.',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'exclude_posts'          => array(
                    'label'   => 'Exclude posts',
                    'help'    => 'Comma-separated post IDs to omit from the sitemap. Use this for pages you want indexed but not sitemapped.',
                    'type'    => 'string',
                    'default' => '',
                ),
                'exclude_terms'          => array(
                    'label'   => 'Exclude terms',
                    'help'    => 'Comma-separated term IDs to omit from the sitemap, for example category or tag IDs.',
                    'type'    => 'string',
                    'default' => '',
                ),
                'authors_sitemap'        => array(
                    'label'   => 'Authors sitemap',
                    'help'    => 'When on, author archive URLs are included in the sitemap so search engines can discover author pages.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
            ),
        );
    }

    /**
     * Instant indexing (IndexNow) group schema.
     *
     * The `auto_submit_post_types` field's `options` list is populated at
     * runtime by the main `get_schema()` flow (see the `isset` block near
     * the bottom of `get_schema()`).
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_instant_indexing_schema() {
        return array(
            'label'       => __( 'Instant Indexing', 'statute-seo' ),
            'description' => __( 'Submit URLs to search engines via the IndexNow protocol when content changes.', 'statute-seo' ),
            'fields'      => array(
                'enabled'                => array(
                    'label'   => __( 'Enable Instant Indexing', 'statute-seo' ),
                    'help'    => __( 'When on, published or updated URLs are automatically submitted to Bing, Yandex, and other IndexNow-compatible search engines.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'api_key'                => array(
                    'label'   => __( 'IndexNow API key', 'statute-seo' ),
                    'help'    => __( 'Your IndexNow API key. It is created automatically, along with the matching key file.', 'statute-seo' ),
                    'type'    => 'password',
                    'default' => '',
                ),
                'auto_submit_post_types' => array(
                    'label'     => __( 'Auto-submit post types', 'statute-seo' ),
                    'help'      => __( 'Only URLs belonging to the selected post types are automatically submitted when published or updated.', 'statute-seo' ),
                    'type'      => 'multiselect',
                    'item_type' => 'post_type',
                    'default'   => TrackedPostTypes::DEFAULTS,
                    'options'   => array(),
                ),
            ),
        );
    }

    /**
     * Image SEO group schema.
     *
     * Fields control automatic alt text and title attribute generation.
     * Supported format variables: %title%, %filename%, %category%, %sitename%.
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_image_seo_schema() {
        return array(
            'label'       => __( 'Image SEO', 'statute-seo' ),
            'description' => __( 'Automatically add missing alt text and title attributes. Supports title, filename, category, and site name variables.', 'statute-seo' ),
            'fields'      => array(
                'add_alt'      => array(
                    'label'   => __( 'Add missing alt text', 'statute-seo' ),
                    'help'    => __( 'When on, images with no alt text or an empty alt automatically receive one based on the format template below. Images marked decorative (an empty alt with role="presentation" or aria-hidden="true") are left as they are.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'alt_format'   => array(
                    'label'   => __( 'Alt text format', 'statute-seo' ),
                    'help'    => __( 'Template used to generate missing alt text. Supports the title, filename, category, and site name variables.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '%title%',
                ),
                'add_title'    => array(
                    'label'   => __( 'Add missing title attributes', 'statute-seo' ),
                    'help'    => __( 'When on, images that have no title attribute automatically receive one based on the title format template below.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'title_format' => array(
                    'label'   => __( 'Title format', 'statute-seo' ),
                    'help'    => __( 'Template used to generate missing image title attributes. Supports the title, filename, category, and site name variables.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '%title%',
                ),
            ),
        );
    }

    /**
     * Local SEO group schema.
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_local_seo_schema() {
        $business_types = array(
            array(
                'value' => 'LocalBusiness',
                'label' => 'LocalBusiness',
            ),
            array(
                'value' => 'Store',
                'label' => 'Store',
            ),
            array(
                'value' => 'Restaurant',
                'label' => 'Restaurant',
            ),
            array(
                'value' => 'AutoRepair',
                'label' => 'AutoRepair',
            ),
            array(
                'value' => 'Dentist',
                'label' => 'Dentist',
            ),
            array(
                'value' => 'Physician',
                'label' => 'Physician',
            ),
            array(
                'value' => 'Electrician',
                'label' => 'Electrician',
            ),
            array(
                'value' => 'HairSalon',
                'label' => 'HairSalon',
            ),
            array(
                'value' => 'Hotel',
                'label' => 'Hotel',
            ),
            array(
                'value' => 'Plumber',
                'label' => 'Plumber',
            ),
            array(
                'value' => 'RealEstateAgent',
                'label' => 'RealEstateAgent',
            ),
            array(
                'value' => 'Bakery',
                'label' => 'Bakery',
            ),
            array(
                'value' => 'CafeOrCoffeeShop',
                'label' => 'CafeOrCoffeeShop',
            ),
            array(
                'value' => 'ExerciseGym',
                'label' => 'ExerciseGym',
            ),
            array(
                'value' => 'LegalService',
                'label' => 'LegalService',
            ),
            array(
                'value' => 'AccountingService',
                'label' => 'AccountingService',
            ),
            array(
                'value' => 'AutomotiveBusiness',
                'label' => 'AutomotiveBusiness',
            ),
            array(
                'value' => 'HealthAndBeautyBusiness',
                'label' => 'HealthAndBeautyBusiness',
            ),
            array(
                'value' => 'HomeAndConstructionBusiness',
                'label' => 'HomeAndConstructionBusiness',
            ),
            array(
                'value' => 'ProfessionalService',
                'label' => 'ProfessionalService',
            ),
            array(
                'value' => 'ShoppingCenter',
                'label' => 'ShoppingCenter',
            ),
        );

        $price_ranges = array(
            array(
                'value' => '$',
                'label' => '$',
            ),
            array(
                'value' => '$$',
                'label' => '$$',
            ),
            array(
                'value' => '$$$',
                'label' => '$$$',
            ),
            array(
                'value' => '$$$$',
                'label' => '$$$$',
            ),
        );

        return array(
            'label'       => __( 'Local SEO', 'statute-seo' ),
            'description' => __( 'Configure your local business information for LocalBusiness schema and Google Maps integration.', 'statute-seo' ),
            'fields'      => array(
                'business_type'    => array(
                    'label'   => __( 'Business type', 'statute-seo' ),
                    'help'    => __( 'The schema.org business category used in LocalBusiness markup. Choose the type that best describes your business.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => 'LocalBusiness',
                    'options' => $business_types,
                ),
                'business_name'    => array(
                    'label'   => __( 'Business name', 'statute-seo' ),
                    'help'    => __( 'The trading name of your business as it appears to customers, used in LocalBusiness schema markup.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'legal_name'       => array(
                    'label'   => __( 'Legal name', 'statute-seo' ),
                    'help'    => __( 'The officially registered legal name of your business, if different from the trading name. Used in schema markup.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'description'      => array(
                    'label'   => __( 'Business description', 'statute-seo' ),
                    'help'    => __( 'A short description of what your business does, included in LocalBusiness schema markup.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'logo_id'          => array(
                    'label'   => __( 'Logo ID', 'statute-seo' ),
                    'help'    => __( 'The Media Library attachment ID of your business logo, used as the logo in LocalBusiness schema. Open the image in Media > Library and copy the number after post= in the page address.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'street_address'   => array(
                    'label'   => __( 'Street address', 'statute-seo' ),
                    'help'    => __( 'Your business street address, included in LocalBusiness schema to help customers and search engines locate you.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_locality' => array(
                    'label'   => __( 'City', 'statute-seo' ),
                    'help'    => __( 'The city or town where your business is located, used in the schema postal address.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_region'   => array(
                    'label'   => __( 'State/Province', 'statute-seo' ),
                    'help'    => __( 'The state, province, or region where your business is located, used in the schema postal address.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'postal_code'      => array(
                    'label'   => __( 'Postal code', 'statute-seo' ),
                    'help'    => __( 'The postal or ZIP code of your business address, used in the schema postal address.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_country'  => array(
                    'label'   => __( 'Country code', 'statute-seo' ),
                    'help'    => __( 'Two-letter ISO country code for your business location, for example US, GB, or ZA.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => 'US',
                ),
                'telephone'        => array(
                    'label'   => __( 'Phone number', 'statute-seo' ),
                    'help'    => __( 'Your business phone number in international format, included in LocalBusiness schema and Google Maps panels.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'email'            => array(
                    'label'   => __( 'Email', 'statute-seo' ),
                    'help'    => __( 'The public contact email address for your business, included in LocalBusiness schema markup.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'website'          => array(
                    'label'   => __( 'Website URL', 'statute-seo' ),
                    'help'    => __( 'The primary URL of your business website, used in LocalBusiness schema. Defaults to your site URL if left blank.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'geo_latitude'     => array(
                    'label'   => __( 'Latitude', 'statute-seo' ),
                    'help'    => __( 'The decimal latitude of your business location, used in geo schema markup for map integrations. Keep at least 5 decimal places, as Google asks. In Google Maps, right-click your location to copy it.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'geo_longitude'    => array(
                    'label'   => __( 'Longitude', 'statute-seo' ),
                    'help'    => __( 'The decimal longitude of your business location, used in geo schema markup for map integrations. Keep at least 5 decimal places, as Google asks. In Google Maps, right-click your location to copy it.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'opening_hours'    => array(
                    'label'   => __( 'Opening hours', 'statute-seo' ),
                    'help'    => __( 'Business opening hours, one entry per line in schema.org format, for example "Mo-Fr 09:00-17:00".', 'statute-seo' ),
                    'type'    => 'array',
                    'default' => array(),
                ),
                'price_range'      => array(
                    'label'   => __( 'Price range', 'statute-seo' ),
                    'help'    => __( 'Approximate price range of your business using dollar signs. Shown in schema markup and may appear in search knowledge panels.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => '',
                    'options' => $price_ranges,
                ),
                'same_as'          => array(
                    'label'   => __( 'Social profile URLs', 'statute-seo' ),
                    'help'    => __( 'Your business social profile URLs, one per line. Included in schema sameAs to connect your site with social media profiles.', 'statute-seo' ),
                    'type'    => 'array',
                    'default' => array(),
                ),
            ),
        );
    }

    /**
     * Rich Snippet group schema.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_rich_snippet_schema() {
        return array(
            'label'       => __( 'Rich Snippet', 'statute-seo' ),
            'description' => __( 'Control schema markup and rich snippet settings.', 'statute-seo' ),
            'fields'      => array(
                'default_article_type' => array(
                    'label'   => __( 'Default article type', 'statute-seo' ),
                    'help'    => __( 'The schema.org article subtype applied to posts by default. Choose BlogPosting for blogs, NewsArticle for news sites, or TechArticle for technical content.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => 'Article',
                    'options' => self::get_article_type_options(),
                ),
            ),
        );
    }

    /**
     * The schema.org Article subtypes a default article type can be set to.
     *
     * @since 1.0.0
     *
     * @return array<int, array{value: string, label: string}>
     */
    private static function get_article_type_options() {
        $options = array();
        foreach ( array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ) as $type ) {
            $options[] = array(
                'value' => $type,
                'label' => $type,
            );
        }
        return $options;
    }

    /**
     * Licensio Knowledge Base group schema.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_licensio_kb_schema() {
        return array(
            'label'       => __( 'Licensio Knowledge Base', 'statute-seo' ),
            'description' => __( 'Control SEO output for Licensio Knowledge Base articles, categories, tags and archives.', 'statute-seo' ),
            'fields'      => array(
                'enable_og_article'    => array(
                    'label'   => __( 'Enable article OG tags', 'statute-seo' ),
                    'help'    => __( 'When on, knowledge base articles include Open Graph article tags (section, tags, published and modified times) for richer social media sharing cards.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'enable_schema'        => array(
                    'label'   => __( 'Enable article schema', 'statute-seo' ),
                    'help'    => __( 'When on, knowledge base articles include article schema markup (TechArticle unless changed below) and FAQPage markup for the questions of any knowledge base FAQ block in them, and knowledge base category, tag and archive pages include CollectionPage markup, so search engines can show them as rich results. The breadcrumb trail follows the category hierarchy either way.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'default_article_type' => array(
                    'label'   => __( 'Default article type', 'statute-seo' ),
                    'help'    => __( 'The schema.org article subtype applied to knowledge base articles. TechArticle suits documentation.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => 'TechArticle',
                    'options' => self::get_article_type_options(),
                ),
            ),
        );
    }

    /**
     * WooCommerce group schema.
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_woocommerce_schema() {
        return array(
            'label'       => __( 'WooCommerce SEO', 'statute-seo' ),
            'description' => __( 'Control SEO settings for WooCommerce products, categories, and shop pages.', 'statute-seo' ),
            'fields'      => array(
                'product_title_format'  => array(
                    'label'   => __( 'Product title format', 'statute-seo' ),
                    'help'    => __( 'Template for the browser title on WooCommerce product pages. Supports product name and site name variables.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '%product_name% - %sitename%',
                ),
                'product_desc_format'   => array(
                    'label'   => __( 'Product description format', 'statute-seo' ),
                    'help'    => __( 'Template for the meta description on product pages. Supports the product short description variable.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '%product_shortdesc%',
                ),
                'category_title_format' => array(
                    'label'   => __( 'Category title format', 'statute-seo' ),
                    'help'    => __( 'Template for the browser title on WooCommerce product category archive pages. Supports term title and site name variables.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '%term_title% Products - %sitename%',
                ),
                'shop_title_format'     => array(
                    'label'   => __( 'Shop page title', 'statute-seo' ),
                    'help'    => __( 'Template for the browser title on the main WooCommerce shop page. Supports the site name variable.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => 'Shop - %sitename%',
                ),
                'enable_product_schema' => array(
                    'label'   => __( 'Enable Product schema', 'statute-seo' ),
                    'help'    => __( 'When on, product pages include Product schema markup so search engines can display price and availability as rich results.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'enable_og_product'     => array(
                    'label'   => __( 'Enable Product OG tags', 'statute-seo' ),
                    'help'    => __( 'When on, product pages include Open Graph product tags (price, currency, availability) for richer social media sharing cards.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
            ),
        );
    }

    /**
     * 404 Monitor group schema.
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_404_monitor_schema() {
        return array(
            'label'       => __( '404 Monitor', 'statute-seo' ),
            'description' => __( 'Configure 404 error logging and redirect settings.', 'statute-seo' ),
            'fields'      => array(
                'mode'                => array(
                    'label'   => __( 'Log mode', 'statute-seo' ),
                    'help'    => __( 'Simple logs only the URL; Advanced also captures the referrer and user agent for deeper diagnosis.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => 'simple',
                    'options' => array(
                        array(
                            'value' => 'simple',
                            'label' => __( 'Simple (URI only)', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'advanced',
                            'label' => __( 'Advanced (full details)', 'statute-seo' ),
                        ),
                    ),
                ),
                'ignore_query_params' => array(
                    'label'   => __( 'Ignore query parameters', 'statute-seo' ),
                    'help'    => __( 'When on, URLs that differ only by query string are grouped as the same 404, reducing noise in the log.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'exclude_patterns'    => array(
                    'label'   => __( 'Exclude patterns', 'statute-seo' ),
                    'help'    => __( 'URL patterns to skip when logging 404 errors. One pattern per line; supports partial matches like /wp-admin/.', 'statute-seo' ),
                    'type'    => 'textarea',
                    'default' => "/wp-admin/\n/wp-includes/\n/favicon.ico",
                ),
                'log_limit'           => array(
                    'label'   => __( 'Maximum log entries', 'statute-seo' ),
                    'help'    => __( 'The 404 log is automatically pruned once it exceeds this number of entries, keeping the database lean.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 1000,
                    'min'     => 10,
                    'max'     => 100000,
                ),
            ),
        );
    }

    /**
     * Broken Link Detection group schema.
     *
     * Settings consumed by the broken link detection service and the daily
     * background scan job.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_broken_links_schema() {
        return array(
            'label'       => __( 'Broken Link Detection', 'statute-seo' ),
            'description' => __( 'Detect 404s and other broken links inside post content and surface them in the editor.', 'statute-seo' ),
            'fields'      => array(
                'enabled'         => array(
                    'label'   => __( 'Enable broken link detection', 'statute-seo' ),
                    'help'    => __( 'When on, links inside post content are checked on save and a daily background scan walks older posts.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'check_external'  => array(
                    'label'   => __( 'Check links and images on other sites', 'statute-seo' ),
                    'help'    => __( 'Off by default. When on, links to other sites in your content are checked alongside links to your own site, and the SEO audit checks images hosted on other sites (content images and the social sharing image), so a request goes to each of those sites. When off, only links and images on your own site are requested.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'posts_per_batch' => array(
                    'label'   => __( 'Posts scanned per daily batch', 'statute-seo' ),
                    'help'    => __( 'Upper bound on posts the daily scan processes in a single run. Lower this on slower hosts.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 50,
                ),
                'cache_days'      => array(
                    'label'   => __( 'URL result cache (days)', 'statute-seo' ),
                    'help'    => __( 'How long a working URL\'s last check is reused before being rechecked, regardless of which post links to it. A broken URL is checked again every time.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 7,
                ),
            ),
        );
    }

    /**
     * Search Console group schema.
     *
     * Connection state (account email, selected property) is *not* in
     * Settings — it lives in the standalone `statute_seo_gsc_connection`
     * option managed by GscService. Settings here only covers user-tunable
     * behaviour like the cache window.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_search_console_schema() {
        return array(
            'label'       => __( 'Search Console', 'statute-seo' ),
            'description' => __( 'Connect Google Search Console to surface clicks, impressions, and index coverage inside WordPress.', 'statute-seo' ),
            'fields'      => array(
                'cache_duration_hours' => array(
                    'label'   => __( 'Cache duration (hours)', 'statute-seo' ),
                    'help'    => __( 'How long fetched search-performance data is reused before requesting fresh numbers from Search Console.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 12,
                ),
            ),
        );
    }

    /**
     * Redirections group schema.
     *
     * Settings consumed by RedirectionService and the redirect processing pipeline.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_redirections_schema() {
        return array(
            'label'       => __( 'Redirections', 'statute-seo' ),
            'description' => __( 'Manage URL redirects, auto-redirect on slug changes, and 404 promotion.', 'statute-seo' ),
            'fields'      => array(
                'enabled'                    => array(
                    'label'   => __( 'Enable redirections', 'statute-seo' ),
                    'help'    => __( 'Master switch for redirect processing. Disable to bypass without losing stored rules.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'auto_redirect_slug_changes' => array(
                    'label'   => __( 'Auto-redirect slug changes', 'statute-seo' ),
                    'help'    => __( 'When a published post slug changes, create a 301 from the old URL to the new one.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'auto_redirect_deleted'      => array(
                    'label'   => __( 'Auto-redirect deleted posts', 'statute-seo' ),
                    'help'    => __( 'When a post is permanently deleted, create a 301 from its URL to the homepage.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'log_hits'                   => array(
                    'label'   => __( 'Log redirect hits', 'statute-seo' ),
                    'help'    => __( 'Record each redirect access (hashed IP, user agent, referer) for analytics.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'log_retention_days'         => array(
                    'label'   => __( 'Hit-log retention (days)', 'statute-seo' ),
                    'help'    => __( 'Older hit-log entries are pruned daily by a background job.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 30,
                ),
                'cache_redirects'            => array(
                    'label'   => __( 'Cache active redirect list', 'statute-seo' ),
                    'help'    => __( 'Cache the active redirect list in a transient (1-hour TTL) to avoid DB queries on every request.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
            ),
        );
    }

    /**
     * Content AI group schema.
     *
     * Settings consumed when calling Statute Cloud AI endpoints for meta
     * generation, related-keyword suggestions, and readability analysis. All
     * fields are provider-agnostic — the cloud translates them per-provider
     * (Gemini, GPT-4o, Anthropic) into the appropriate prompt instructions
     * and sampling parameters. The voice (tone, audience, style notes, words
     * to use or avoid, reading level) is not a setting: it comes from the
     * default voice profile.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_content_ai_schema() {
        return array(
            'label'       => __( 'Content AI', 'statute-seo' ),
            'description' => __( 'How many suggestions the AI returns and how it handles them. Tone, audience and words to use or avoid come from the default voice profile. Suggestions are generated by Statute Cloud and may consume account credits.', 'statute-seo' ),
            'fields'      => array(
                'creativity'               => array(
                    'label'   => __( 'Creativity', 'statute-seo' ),
                    'help'    => __( 'Controls how varied AI output is. Conservative stays close to the source; experimental takes more chances. Statute Cloud maps this to the underlying model temperature.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => 'balanced',
                    'options' => array(
                        array(
                            'value' => 'conservative',
                            'label' => __( 'Conservative — stay close to the content', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'balanced',
                            'label' => __( 'Balanced — a mix of safe and novel options', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'creative',
                            'label' => __( 'Creative — push for fresh angles', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'experimental',
                            'label' => __( 'Experimental — maximum variation', 'statute-seo' ),
                        ),
                    ),
                ),
                'suggestion_count'         => array(
                    'label'   => __( 'Suggestions per request', 'statute-seo' ),
                    'help'    => __( 'How many title and description variants to return per Generate Meta click (3–10). More options means more credits per request.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 3,
                ),
                'length_preference'        => array(
                    'label'   => __( 'Output length', 'statute-seo' ),
                    'help'    => __( 'Hint to the model about how verbose suggestions should be. Concise favors short, punchy variants; detailed favors longer, fuller copy.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => 'balanced',
                    'options' => array(
                        array(
                            'value' => 'concise',
                            'label' => __( 'Concise — short and punchy', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'balanced',
                            'label' => __( 'Balanced — a mix of short and long', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'detailed',
                            'label' => __( 'Detailed — fuller, more descriptive copy', 'statute-seo' ),
                        ),
                    ),
                ),
                'include_emoji'            => array(
                    'label'   => __( 'Allow emoji', 'statute-seo' ),
                    'help'    => __( 'When on, the model may include emoji in titles and descriptions. Off by default — most SEO best practice avoids emoji in meta tags.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'generate_meta_on_publish' => array(
                    'label'   => __( 'Generate a missing title and description on publish', 'statute-seo' ),
                    'help'    => __( 'When on, publishing a post without an SEO title or meta description asks Statute Cloud for them, using the credits it charges per post for titles and descriptions.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'history_retention'        => array(
                    'label'   => __( 'Keep Content AI history', 'statute-seo' ),
                    'help'    => __( 'How long the text the AI wrote stays in the History tab, and how long chats are kept. Older runs and chat messages are deleted once a day. The history is stored on this site only.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => '90',
                    'options' => array(
                        array(
                            'value' => '30',
                            'label' => __( '30 days', 'statute-seo' ),
                        ),
                        array(
                            'value' => '90',
                            'label' => __( '90 days', 'statute-seo' ),
                        ),
                        array(
                            'value' => '180',
                            'label' => __( '180 days', 'statute-seo' ),
                        ),
                        array(
                            'value' => '365',
                            'label' => __( '1 year', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'forever',
                            'label' => __( 'Forever', 'statute-seo' ),
                        ),
                    ),
                ),
            ),
        );
    }

    /**
     * AI images group schema: the house style.
     *
     * Edited on the AI page. The image tools start from the default style,
     * and every AI image request sends the style notes and, when switched on,
     * the social image brand colours, read through {@see ImageHouseStyle}.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_ai_images_schema() {
        return array(
            'label'       => __( 'Images', 'statute-seo' ),
            'description' => __( 'The house style of AI images: the style the image tools start from, and the notes and colours every image follows unless the description says otherwise.', 'statute-seo' ),
            'fields'      => array(
                'default_style'    => array(
                    'label'   => __( 'Default style', 'statute-seo' ),
                    'help'    => __( 'The style the image tools and the article wizard start from. It can be changed for each image.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => ImageHouseStyle::DEFAULT_STYLE,
                    'options' => array(
                        array(
                            'value' => 'photo',
                            'label' => __( 'Photo', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'illustration',
                            'label' => __( 'Illustration', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'flat',
                            'label' => __( 'Flat', 'statute-seo' ),
                        ),
                        array(
                            'value' => '3d',
                            'label' => __( '3D', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'watercolour',
                            'label' => __( 'Watercolour', 'statute-seo' ),
                        ),
                    ),
                ),
                'style_notes'      => array(
                    'label'      => __( 'Style notes', 'statute-seo' ),
                    'help'       => __( 'Optional mood or colour notes for every image, up to 200 characters. For example: warm natural light, earthy colours.', 'statute-seo' ),
                    'type'       => 'string',
                    'default'    => '',
                    'max_length' => ImageHouseStyle::NOTES_MAX,
                ),
                'use_brand_colors' => array(
                    'label'   => __( 'Use brand colours', 'statute-seo' ),
                    'help'    => __( 'When on, images lean towards the brand colours set for social images.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
            ),
        );
    }

    /**
     * Web Stories group schema.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_web_stories_schema() {
        return array(
            'label'       => __( 'Web Stories SEO', 'statute-seo' ),
            'description' => __( 'Control SEO settings for Google Web Stories.', 'statute-seo' ),
            'fields'      => array(
                'title_format'       => array(
                    'label'   => __( 'Story title format', 'statute-seo' ),
                    'help'    => __( 'Template for the browser title on Google Web Story pages. Supports the story title and site name variables.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '%title% - %sitename%',
                ),
                'description_format' => array(
                    'label'   => __( 'Story description format', 'statute-seo' ),
                    'help'    => __( 'Template for the meta description on Web Story pages. Supports the excerpt variable to pull the story summary.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '%excerpt%',
                ),
                'enable_schema'      => array(
                    'label'   => __( 'Enable Article schema for stories', 'statute-seo' ),
                    'help'    => __( 'When on, Web Story pages include Article schema markup, the markup Google recommends for Web Stories.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
            ),
        );
    }

    /**
     * LLM txt output schema.
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_llms_txt_schema() {
        return array(
            'label'       => __( 'LLM txt', 'statute-seo' ),
            'description' => __( 'Configure llms.txt and llms-full.txt output for AI discoverability.', 'statute-seo' ),
            'fields'      => array(
                'enabled'             => array(
                    'label'   => __( 'Enable llms.txt', 'statute-seo' ),
                    'help'    => __( 'When on, a machine-readable llms.txt file is generated at your site root to help AI tools discover your content.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'post_types'          => array(
                    'label'   => __( 'Post types', 'statute-seo' ),
                    'help'    => __( 'Which post types are included in llms.txt. Only selected types will be listed for AI discovery.', 'statute-seo' ),
                    'type'    => 'multiselect',
                    'default' => array( 'post', 'page' ),
                    'options' => array(),
                ),
                'max_posts_per_type'  => array(
                    'label'   => __( 'Max posts per type', 'statute-seo' ),
                    'help'    => __( 'The maximum number of posts to list per post type in llms.txt. Lower values keep the file size manageable.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 100,
                ),
                'include_full_txt'    => array(
                    'label'   => __( 'Enable llms-full.txt', 'statute-seo' ),
                    'help'    => __( 'When on, a second file (llms-full.txt) is generated that includes post content alongside URLs for richer AI indexing.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'max_words_per_entry' => array(
                    'label'   => __( 'Max words per entry (full)', 'statute-seo' ),
                    'help'    => __( 'Maximum number of words included per post in llms-full.txt. Keeps the full file from becoming excessively large.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 2000,
                ),
                'custom_about'        => array(
                    'label'   => __( 'Custom about text', 'statute-seo' ),
                    'help'    => __( 'A short description of your site included at the top of llms.txt. Helps AI tools understand your site purpose at a glance.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'excluded_posts'      => array(
                    'label'   => __( 'Excluded post IDs', 'statute-seo' ),
                    'help'    => __( 'Comma-separated post IDs to omit from llms.txt and llms-full.txt, for example private or sensitive content.', 'statute-seo' ),
                    'type'    => 'string',
                    'default' => '',
                ),
            ),
        );
    }

    /**
     * Crawl Optimization group schema.
     *
     * All toggles default to false so existing installs see no behavioural
     * change. The `recommended` flag marks the eight low-risk cleanups the
     * Settings UI offers as a one-click bulk-enable; feed links, DNS prefetch
     * and global styles are excluded because each can break sites that
     * legitimately rely on them.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_crawl_optimization_schema() {
        return array(
            'label'       => __( 'Crawl Optimization', 'statute-seo' ),
            'description' => __( 'Remove unnecessary tags, scripts, and headers from the HTML head to reduce page bloat and save crawl budget.', 'statute-seo' ),
            'fields'      => array(
                'remove_shortlinks'    => array(
                    'label'       => __( 'Remove shortlinks', 'statute-seo' ),
                    'help'        => __( 'Remove the <link rel="shortlink"> tag and matching HTTP header. Useful when you do not use WordPress short URLs.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_rsd'           => array(
                    'label'       => __( 'Remove RSD link', 'statute-seo' ),
                    'help'        => __( 'Remove the Really Simple Discovery <link rel="EditURI"> tag used by external blogging clients.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_wlw'           => array(
                    'label'       => __( 'Remove WLW manifest', 'statute-seo' ),
                    'help'        => __( 'Remove the Windows Live Writer manifest <link rel="wlwmanifest"> tag. Safe to disable on modern sites.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_generator'     => array(
                    'label'       => __( 'Remove WordPress generator', 'statute-seo' ),
                    'help'        => __( 'Remove the <meta name="generator"> tag that exposes the running WordPress version.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_emoji'         => array(
                    'label'       => __( 'Remove emoji scripts', 'statute-seo' ),
                    'help'        => __( 'Remove the WordPress emoji detection script, styles, and related filters from frontend pages.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_rest_api_link' => array(
                    'label'       => __( 'Remove REST API link', 'statute-seo' ),
                    'help'        => __( 'Remove the <link rel="https://api.w.org/"> tag and matching Link HTTP header. Does not disable the REST API itself.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_oembed'        => array(
                    'label'       => __( 'Remove oEmbed discovery links', 'statute-seo' ),
                    'help'        => __( 'Remove the JSON+XML oEmbed discovery <link> tags used by other sites to auto-embed your URLs.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_adjacent'      => array(
                    'label'       => __( 'Remove adjacent post links', 'statute-seo' ),
                    'help'        => __( 'Remove the <link rel="prev"> / <link rel="next"> tags between sequential single posts.', 'statute-seo' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'recommended' => true,
                ),
                'remove_feed_links'    => array(
                    'label'   => __( 'Remove feed links', 'statute-seo' ),
                    'help'    => __( 'Remove the RSS / Atom feed discovery <link> tags from the head. Disable only if you do not publish feeds.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'remove_dns_prefetch'  => array(
                    'label'   => __( 'Remove DNS prefetch for the emoji CDN', 'statute-seo' ),
                    'help'    => __( 'Strip the dns-prefetch hint to the WordPress.org emoji CDN that WordPress adds to support its CDN-served emoji images.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'remove_global_styles' => array(
                    'label'   => __( 'Remove global styles inline CSS', 'statute-seo' ),
                    'help'    => __( 'Remove the inline global-styles CSS block emitted by block themes. Disable only if your theme does not rely on it.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
            ),
        );
    }

    /**
     * Email Reports group schema.
     *
     * Configures the periodic SEO summary email. Recipients receive
     * a digest of site audit score, 404 counts, top pages, and recent issues
     * on either a weekly or monthly cadence. Scheduling is triggered by
     * Plugin::on_settings_update() when this group changes.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_email_reports_schema() {
        return array(
            'label'       => __( 'Email Reports', 'statute-seo' ),
            'description' => __( 'Periodic SEO health summaries delivered by email.', 'statute-seo' ),
            'fields'      => array(
                'enabled'             => array(
                    'label'   => __( 'Enable email reports', 'statute-seo' ),
                    'help'    => __( 'When on, a recurring SEO summary email is sent to every configured recipient on the chosen schedule.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'frequency'           => array(
                    'label'   => __( 'Frequency', 'statute-seo' ),
                    'help'    => __( 'How often the report runs. Weekly sends every 7 days; monthly sends every 30 days.', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => 'weekly',
                    'options' => array(
                        array(
                            'value' => 'weekly',
                            'label' => __( 'Weekly', 'statute-seo' ),
                        ),
                        array(
                            'value' => 'monthly',
                            'label' => __( 'Monthly', 'statute-seo' ),
                        ),
                    ),
                ),
                'recipients'          => array(
                    'label'     => __( 'Recipients', 'statute-seo' ),
                    'help'      => __( 'Email addresses that receive the report. One per line. Invalid addresses are dropped on save.', 'statute-seo' ),
                    'type'      => 'array',
                    'item_type' => 'email',
                    'default'   => array(),
                ),
                'send_day_of_week'    => array(
                    'label'   => __( 'Send day', 'statute-seo' ),
                    'help'    => __( 'Day of the week the report is sent. Applies to both weekly and monthly schedules (first run lands on this day).', 'statute-seo' ),
                    'type'    => 'select',
                    'default' => '1',
                    'options' => array(
                        array(
                            'value' => '1',
                            'label' => __( 'Monday', 'statute-seo' ),
                        ),
                        array(
                            'value' => '2',
                            'label' => __( 'Tuesday', 'statute-seo' ),
                        ),
                        array(
                            'value' => '3',
                            'label' => __( 'Wednesday', 'statute-seo' ),
                        ),
                        array(
                            'value' => '4',
                            'label' => __( 'Thursday', 'statute-seo' ),
                        ),
                        array(
                            'value' => '5',
                            'label' => __( 'Friday', 'statute-seo' ),
                        ),
                        array(
                            'value' => '6',
                            'label' => __( 'Saturday', 'statute-seo' ),
                        ),
                        array(
                            'value' => '7',
                            'label' => __( 'Sunday', 'statute-seo' ),
                        ),
                    ),
                ),
                'send_hour'           => array(
                    'label'   => __( 'Send hour (24h, site timezone)', 'statute-seo' ),
                    'help'    => __( 'Hour of the day the report runs, in the site timezone. Use 0 for midnight and 23 for 11pm.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => 9,
                ),
                'include_audit_score' => array(
                    'label'   => __( 'Include audit score', 'statute-seo' ),
                    'help'    => __( 'When on, the email shows the latest site-wide health score and its change since the previous report.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'include_404_count'   => array(
                    'label'   => __( 'Include 404 count', 'statute-seo' ),
                    'help'    => __( 'When on, the email shows the number of unresolved 404 errors logged since the previous report.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'include_top_pages'   => array(
                    'label'   => __( 'Include top pages', 'statute-seo' ),
                    'help'    => __( 'When on, the email lists the five highest-scoring pages by SEO score.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
            ),
        );
    }

    /**
     * Default values as nested structure: group_id => [ field_key => default ].
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_defaults() {
        $nested = array();
        foreach ( self::get_schema() as $group_id => $config ) {
            $nested[ $group_id ] = array();
            if ( ! isset( $config['fields'] ) || ! is_array( $config['fields'] ) ) {
                continue;
            }
            foreach ( $config['fields'] as $key => $field ) {
                $nested[ $group_id ][ $key ] = isset( $field['default'] ) ? $field['default'] : '';
            }
        }
        return $nested;
    }

    /**
     * Deep merge two arrays (one level of nesting: group => key => value).
     *
     * @param array<string, array<string, mixed>> $defaults Nested defaults.
     * @param array<string, array<string, mixed>> $stored   Nested stored.
     * @return array<string, array<string, mixed>>
     */
    private static function deep_merge_nested( array $defaults, array $stored ) {
        $out = array();
        foreach ( array_keys( $defaults ) as $group_id ) {
            $def              = isset( $defaults[ $group_id ] ) && is_array( $defaults[ $group_id ] ) ? $defaults[ $group_id ] : array();
            $cur              = isset( $stored[ $group_id ] ) && is_array( $stored[ $group_id ] ) ? $stored[ $group_id ] : array();
            $out[ $group_id ] = array_merge( $def, $cur );
        }
        return $out;
    }

    /**
     * Get stored option merged with defaults. Returns fully nested structure.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_all() {
        return self::merge_defaults( get_option( self::OPTION_KEY, array() ) );
    }

    /**
     * Fill a raw stored option value with the schema defaults.
     *
     * The option stores only values that differ from the defaults, so code
     * that receives the raw option (for example an option update hook) must
     * resolve it through this before reading a setting.
     *
     * @since 1.0.0
     *
     * @param mixed $stored Raw option value.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function merge_defaults( $stored ) {
        return self::deep_merge_nested( self::get_defaults(), is_array( $stored ) ? $stored : array() );
    }

    /**
     * Get values organized by group for REST/Vue. Masks password fields.
     *
     * Post type lists keep only the post types registered on this site, so a
     * default such as Elementor landing pages does not show as an unknown
     * value where Elementor is not active.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_nested_values() {
        $all    = self::get_all();
        $schema = self::get_schema();
        foreach ( array_keys( $all ) as $group_id ) {
            if ( ! isset( $schema[ $group_id ]['fields'] ) ) {
                continue;
            }
            foreach ( $schema[ $group_id ]['fields'] as $key => $field ) {
                if ( isset( $field['type'] ) && 'password' === $field['type'] && isset( $all[ $group_id ][ $key ] ) && '' !== $all[ $group_id ][ $key ] ) {
                    $all[ $group_id ][ $key ] = self::MASK_PLACEHOLDER;
                }
                if ( isset( $field['item_type'] ) && 'post_type' === $field['item_type'] && isset( $all[ $group_id ][ $key ] ) && is_array( $all[ $group_id ][ $key ] ) ) {
                    $all[ $group_id ][ $key ] = TrackedPostTypes::registered( $all[ $group_id ][ $key ] );
                }
            }
        }
        return $all;
    }

    /**
     * Get a single group's values.
     *
     * @param string $group_id Group id (e.g. 'api', 'optimization').
     * @return array<string, mixed>
     */
    public static function get_group( $group_id ) {
        $all = self::get_all();
        return isset( $all[ $group_id ] ) && is_array( $all[ $group_id ] ) ? $all[ $group_id ] : array();
    }

    /**
     * Get a single field value by group and key.
     *
     * @param string $group_id Group id.
     * @param string $field_key Field key.
     * @param mixed  $default_value Default if missing.
     * @return mixed
     */
    public static function get( $group_id, $field_key, $default_value = null ) {
        $group = self::get_group( $group_id );
        return array_key_exists( $field_key, $group ) ? $group[ $field_key ] : $default_value;
    }

    /**
     * Get a single field value directly from the stored option without merging defaults.
     *
     * Use this for internal checks before 'init' to avoid early translation calls.
     * Only values that differ from the schema default are stored, so callers
     * must pass the schema default as the fallback.
     *
     * @since 1.0.0
     *
     * @param string $group_id      Group id.
     * @param string $field_key     Field key.
     * @param mixed  $default_value Fallback if not in stored option.
     *
     * @return mixed
     */
    public static function get_raw( $group_id, $field_key, $default_value = null ) {
        $stored = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $stored ) ) {
            return $default_value;
        }

        return isset( $stored[ $group_id ][ $field_key ] ) ? $stored[ $group_id ][ $field_key ] : $default_value;
    }

    /**
     * Get schema + values for the Vue app. Optionally inject dynamic options (e.g. post types).
     *
     * @since 1.0.0
     *
     * @return array{schema: array, values: array, post_type_options: array, module_registry: array, nav_groups: array}
     */
    public static function get_for_app() {
        $schema            = self::get_schema();
        $post_type_options = array();
        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
            $post_type_options[] = array(
                'value' => $pt->name,
                'label' => $pt->label,
            );
        }
        if ( isset( $schema['optimization']['fields']['post_types'] ) ) {
            $schema['optimization']['fields']['post_types']['options'] = $post_type_options;
        }
        if ( isset( $schema['llms_txt']['fields']['post_types'] ) ) {
            $schema['llms_txt']['fields']['post_types']['options'] = $post_type_options;
        }
        if ( isset( $schema['instant_indexing']['fields']['auto_submit_post_types'] ) ) {
            $schema['instant_indexing']['fields']['auto_submit_post_types']['options'] = $post_type_options;
        }

        $forum_options = array();
        if ( post_type_exists( 'forum' ) ) {
            foreach ( get_posts(
                array(
                    'post_type'      => 'forum',
                    'posts_per_page' => 100,
                    'orderby'        => 'title',
                    'order'          => 'ASC',
                )
            ) as $forum ) {
                $forum_options[] = array(
                    'value' => (string) $forum->ID,
                    'label' => $forum->post_title,
                );
            }
        }
        if ( isset( $schema['bbpress']['fields']['noindex_forums'] ) ) {
            $schema['bbpress']['fields']['noindex_forums']['options'] = $forum_options;
        }
        if ( isset( $schema['acf']['fields']['analyze_fields'] ) ) {
            $schema['acf']['fields']['analyze_fields']['options'] = AcfFieldOptions::get();
        }

        $module_registry = array_values( ModuleRegistry::get_all() );
        $enabled_modules = array();
        foreach ( $module_registry as $module ) {
            if ( ! empty( $module['enabled'] ) ) {
                $enabled_modules[ $module['slug'] ] = true;
            }
        }

        // Server-side `is_hidden` so the Vue admin shows only sections the user
        // can actually configure: module-gated sections disappear when the
        // module is off.
        foreach ( $schema as $group_id => &$group_def ) {
            $group_def['is_hidden'] = ! empty( $group_def['gated_by_module'] )
                && empty( $enabled_modules[ $group_def['gated_by_module'] ] );
        }
        unset( $group_def );

        return array(
            'schema'            => $schema,
            'values'            => self::get_nested_values(),
            'post_type_options' => $post_type_options,
            'module_registry'   => $module_registry,
            'nav_groups'        => self::get_nav_groups(),
        );
    }

    /**
     * Get stored values shaped for export, optionally filtered by group IDs.
     *
     * Returns settings keyed by group, omitting any field declared as `'type' => 'password'`
     * in the schema. When $groups is empty, all schema groups are included.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $groups Optional list of group IDs to include. Empty means all.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_for_export( array $groups = array() ) {
        $all    = self::get_all();
        $schema = self::get_schema();
        $out    = array();

        foreach ( $all as $group_id => $group_values ) {
            if ( ! isset( $schema[ $group_id ] ) ) {
                continue;
            }
            if ( ! empty( $groups ) && ! in_array( $group_id, $groups, true ) ) {
                continue;
            }
            if ( ! is_array( $group_values ) ) {
                continue;
            }

            $group_schema = isset( $schema[ $group_id ]['fields'] ) && is_array( $schema[ $group_id ]['fields'] )
                ? $schema[ $group_id ]['fields']
                : array();
            $out_group    = array();

            foreach ( $group_values as $field_key => $value ) {
                // Schema may declare this field as a password — never export those.
                // Keys not in the schema (dynamic pt_*/tax_* etc.) are preserved.
                if ( isset( $group_schema[ $field_key ]['type'] ) && 'password' === $group_schema[ $field_key ]['type'] ) {
                    continue;
                }
                $out_group[ $field_key ] = $value;
            }

            if ( ! empty( $out_group ) ) {
                $out[ $group_id ] = $out_group;
            }
        }

        return $out;
    }

    /**
     * Update settings from nested payload (group => [ key => value ]). Preserves masked secrets and extra keys per group.
     *
     * A schema field saved at its default value is removed from the stored
     * option instead of being stored, so a stored key always means the user
     * chose a value. Importers rely on this to fill only the settings the
     * user never changed. A stored post type list saved again unchanged is
     * kept, see {@see keeps_stored_post_types()}.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $nested Nested settings by group key.
     *
     * @return void
     */
    public static function update_from_nested( array $nested ) {
        $current = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $current ) ) {
            $current = array();
        }
        $schema           = self::get_schema();
        $defaults         = self::get_defaults();
        $strip_cat_before = ! empty( self::merge_defaults( $current )['general']['strip_category_base'] );

        foreach ( $nested as $group_id => $group_values ) {
            if ( ! is_array( $group_values ) ) {
                continue;
            }
            if ( ! isset( $current[ $group_id ] ) || ! is_array( $current[ $group_id ] ) ) {
                $current[ $group_id ] = array();
            }
            $group_schema = isset( $schema[ $group_id ]['fields'] ) ? $schema[ $group_id ]['fields'] : array();
            foreach ( $group_values as $key => $value ) {
                if ( isset( $group_schema[ $key ] ) && 'password' === ( $group_schema[ $key ]['type'] ?? '' ) && self::MASK_PLACEHOLDER === $value ) {
                    continue;
                }
                if ( array_key_exists( $key, $group_schema ) ) {
                    $sanitized = self::sanitize_field( $key, $value, $group_schema[ $key ] );
                    if ( self::keeps_stored_post_types( $current[ $group_id ], $key, $sanitized, $group_schema[ $key ] ) ) {
                        continue;
                    }
                    if ( self::sanitize_field( $key, $defaults[ $group_id ][ $key ], $group_schema[ $key ] ) === $sanitized ) {
                        unset( $current[ $group_id ][ $key ] );
                    } else {
                        $current[ $group_id ][ $key ] = $sanitized;
                    }
                } else {
                    $current[ $group_id ][ $key ] = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_text_field( (string) $value );
                }
            }
        }

        update_option( self::OPTION_KEY, $current );

        // A change to the sitemap settings group or the module-enable list can
        // turn the sitemap routes on or off. Flag a one-shot rewrite-rules
        // flush so the sitemap URL resolves immediately — consumed on the next
        // init by Plugin::maybe_flush_rewrite_rules().
        // Turning strip category base on or off changes the category rewrite
        // rules, which only take effect after a flush.
        $strip_cat_changed = ! empty( self::merge_defaults( $current )['general']['strip_category_base'] ) !== $strip_cat_before;
        if ( isset( $nested['sitemap'] ) || isset( $nested['modules'] ) || $strip_cat_changed ) {
            update_option( 'statute_seo_flush_rewrite_rules', 1, false );
        }

        // The sitemap reads its exclude lists, post types, author toggle and
        // empty-taxonomy noindex from these groups, and its invalidation hooks
        // only run while the module is on, so re-enabling it must start fresh.
        // llms.txt reads its own group.
        if ( isset( $nested['sitemap'] ) || isset( $nested['optimization'] ) || isset( $nested['titles'] ) || isset( $nested['modules'] ) ) {
            ( new SitemapCache() )->invalidate_all();
        }
        if ( isset( $nested['llms_txt'] ) ) {
            ( new LlmsTxtOutput() )->invalidate_cache();
        }
    }

    /**
     * Whether a save leaves a stored post type list as it is.
     *
     * The default of a post type list depends on the active plugins: it
     * drops types that are not registered, and Licensio Knowledge Base adds
     * its articles. While a plugin is inactive, the owner's stored list can
     * equal the default. Saving it again unchanged must not remove it, or the
     * owner's choice would be lost when the plugin comes back.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $stored    Stored values of the field's group.
     * @param string               $key       Field key.
     * @param mixed                $sanitized Sanitized submitted value.
     * @param array<string, mixed> $field     Schema field config.
     *
     * @return bool True when the stored list is kept unchanged.
     */
    private static function keeps_stored_post_types( array $stored, string $key, $sanitized, array $field ): bool {
        return 'post_type' === ( $field['item_type'] ?? '' )
            && array_key_exists( $key, $stored )
            && self::sanitize_field( $key, $stored[ $key ], $field ) === $sanitized;
    }

    /**
     * Sanitize a single field value by type.
     *
     * Textarea fields keep their line breaks and html fields keep the markup
     * allowed in post content; other text fields are single-line plain text,
     * cut to `max_length` characters when the field sets one. Integer fields
     * are clamped to the field's `min` and `max` when it sets them.
     * Post type lists keep only registered post types, in a fixed order, so on
     * a site without Elementor a saved list matches the default and is not
     * stored, whatever order the types were ticked in.
     *
     * @since 1.0.0
     *
     * @param string $key   Field key.
     * @param mixed  $value Raw value from request.
     * @param array  $field Schema field config (type, default, options, item_type, max_length, min, max).
     *
     * @return mixed Sanitized value.
     */
    public static function sanitize_field( $key, $value, array $field ) {
        unset( $key ); // Field key currently unused; kept for signature stability.
        $type = isset( $field['type'] ) ? $field['type'] : 'string';
        switch ( $type ) {
            case 'boolean':
                return (bool) $value;
            case 'integer':
                $number = isset( $field['min'] ) ? max( (int) $field['min'], (int) $value ) : (int) $value;
                return isset( $field['max'] ) ? min( (int) $field['max'], $number ) : $number;
            case 'multiselect':
            case 'array':
                if ( ! is_array( $value ) ) {
                    $value = is_string( $value ) ? array_filter( array_map( 'trim', explode( ',', $value ) ) ) : array();
                }
                $items = array_values( $value );
                if ( isset( $field['item_type'] ) && 'email' === $field['item_type'] ) {
                    $emails = array();
                    foreach ( $items as $item ) {
                        $email = sanitize_email( is_string( $item ) ? $item : '' );
                        if ( '' !== $email && is_email( $email ) ) {
                            $emails[] = $email;
                        }
                    }
                    return array_values( array_unique( $emails ) );
                }
                if ( isset( $field['item_type'] ) && 'post_type' === $field['item_type'] ) {
                    $types = array_unique( TrackedPostTypes::registered( array_map( 'sanitize_text_field', array_filter( $items, 'is_string' ) ) ) );
                    sort( $types );
                    return $types;
                }
                return array_map( 'sanitize_text_field', $items );
            case 'textarea':
                return sanitize_textarea_field( is_string( $value ) ? $value : '' );
            case 'html':
                return wp_kses_post( is_string( $value ) ? $value : '' );
            case 'select':
            case 'password':
            default:
                $text = sanitize_text_field( is_string( $value ) ? $value : '' );
                return isset( $field['max_length'] ) ? mb_substr( $text, 0, (int) $field['max_length'] ) : $text;
        }
    }
}
