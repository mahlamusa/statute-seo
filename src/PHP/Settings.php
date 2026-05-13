<?php
namespace SeoMaestro;

use SeoMaestro\Services\ModuleRegistry;

/**
 * Nested settings schema and get/set. Single storage model: option[group_id][field_key] = value.
 * No flat keys; no backward compatibility.
 */
class Settings {

    const OPTION_KEY = 'seo_maestro_settings';

    const MASK_PLACEHOLDER = '********';

    /**
     * Nested schema: group_id => [ 'label', 'description'?, 'fields' => [ field_key => [ 'label', 'type', 'default', 'options'? ] ] ].
     *
     * @return array<string, array{label: string, description?: string, fields: array}>
     */
    public static function get_schema() {
        return array(
            'api'              => array(
                'label'       => __( 'API Keys', 'seo-maestro' ),
                'description' => __( 'Configure API keys for AI and external audit services.', 'seo-maestro' ),
                'fields'      => array(
                    'openai_api_key' => array(
                        'label'   => __( 'OpenAI API key', 'seo-maestro' ),
                        'help'    => __( 'Paste your secret key from platform.openai.com. Used to power AI content optimization and meta generation.', 'seo-maestro' ),
                        'type'    => 'password',
                        'default' => '',
                    ),
                    'openai_model'   => array(
                        'label'   => __( 'OpenAI Model', 'seo-maestro' ),
                        'help'    => __( 'The OpenAI model used for all AI suggestions. GPT-4o gives the best quality; GPT-3.5 Turbo is faster and cheaper.', 'seo-maestro' ),
                        'type'    => 'select',
                        'default' => 'gpt-4o',
                        'options' => array(
                            array(
                                'value' => 'gpt-4o',
                                'label' => 'GPT-4o',
                            ),
                            array(
                                'value' => 'gpt-4o-mini',
                                'label' => 'GPT-4o Mini',
                            ),
                            array(
                                'value' => 'gpt-4-turbo',
                                'label' => 'GPT-4 Turbo',
                            ),
                            array(
                                'value' => 'gpt-3.5-turbo',
                                'label' => 'GPT-3.5 Turbo',
                            ),
                        ),
                    ),
                    'rate_limit'     => array(
                        'label'   => __( 'API calls per user per hour', 'seo-maestro' ),
                        'help'    => __( 'Maximum number of AI optimization requests a single user can make per hour, preventing runaway API costs.', 'seo-maestro' ),
                        'type'    => 'integer',
                        'default' => 10,
                    ),
                ),
            ),
            'optimization'     => array(
                'label'       => __( 'Optimization', 'seo-maestro' ),
                'description' => __( 'Control how and where optimizations are applied.', 'seo-maestro' ),
                'fields'      => array(
                    'auto_apply'    => array(
                        'label'   => __( 'Auto-apply optimizations', 'seo-maestro' ),
                        'help'    => __( 'When on, AI-suggested meta titles and descriptions are saved automatically without manual confirmation.', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'post_types'    => array(
                        'label'   => __( 'Post types', 'seo-maestro' ),
                        'help'    => __( 'Which post types appear in the SEO optimization queue. Only selected types will be analyzed and scored.', 'seo-maestro' ),
                        'type'    => 'multiselect',
                        'default' => array( 'post', 'page' ),
                        'options' => array(),
                    ),
                    'geo_targeting' => array(
                        'label'   => __( 'Geo-targeting', 'seo-maestro' ),
                        'help'    => __( 'When on, AI suggestions account for the local business location set in Local SEO, tailoring content to that region.', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => true,
                    ),
                ),
            ),
            'titles'           => self::get_titles_schema(),
            'general'          => self::get_general_schema(),
            'sitemap'          => self::get_sitemap_schema(),
            'llms_txt'         => self::get_llms_txt_schema(),
            'image_seo'        => self::get_image_seo_schema(),
            'woocommerce'      => self::get_woocommerce_schema(),
            'rich_snippet'     => self::get_rich_snippet_schema(),
            'local_seo'        => self::get_local_seo_schema(),
            '404_monitor'      => self::get_404_monitor_schema(),
            'web_stories'      => self::get_web_stories_schema(),
            'instant_indexing' => self::get_instant_indexing_schema(),
            'modules'          => array(
                'label'       => __( 'Modules', 'seo-maestro' ),
                'description' => __( 'Enabled Rank Math–style modules (array of slugs).', 'seo-maestro' ),
                'fields'      => array(
                    'enabled' => array(
                        'label'   => __( 'Enabled modules', 'seo-maestro' ),
                        'help'    => __( 'List of active plugin modules, one slug per line. Disabling a module turns off all of its features site-wide.', 'seo-maestro' ),
                        'type'    => 'array',
                        'default' => array(),
                    ),
                ),
            ),
            'acf'              => array(
                'label'       => __( 'ACF Integration', 'seo-maestro' ),
                'description' => __( 'Control which ACF fields are included in SEO content analysis.', 'seo-maestro' ),
                'fields'      => array(
                    'analyze_fields' => array(
                        'label'   => __( 'Fields to analyze', 'seo-maestro' ),
                        'help'    => __( 'Which ACF custom fields are included when calculating SEO scores. Choose "all" or select specific fields.', 'seo-maestro' ),
                        'type'    => 'multiselect',
                        'default' => array( 'all' ),
                        'options' => array(),
                    ),
                ),
            ),
            'bbpress'          => array(
                'label'       => __( 'bbPress SEO', 'seo-maestro' ),
                'description' => __( 'Control SEO settings for bbPress forums, topics, and replies.', 'seo-maestro' ),
                'fields'      => array(
                    'forum_title'    => array(
                        'label'   => __( 'Forum title format', 'seo-maestro' ),
                        'help'    => __( 'Template for the browser title on individual forum pages. Supports the same variables as other title format fields.', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%forum_title% - %sitename%',
                    ),
                    'topic_title'    => array(
                        'label'   => __( 'Topic title format', 'seo-maestro' ),
                        'help'    => __( 'Template for the browser title on individual topic pages. Supports topic and forum name variables.', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%topic_title% | %forum_title%',
                    ),
                    'noindex_forums' => array(
                        'label'   => __( 'Noindex forums', 'seo-maestro' ),
                        'help'    => __( 'Forums selected here will carry a noindex directive so search engines do not index them.', 'seo-maestro' ),
                        'type'    => 'multiselect',
                        'default' => array(),
                        'options' => array(),
                    ),
                    'enable_schema'  => array(
                        'label'   => __( 'Enable QAPage schema', 'seo-maestro' ),
                        'help'    => __( 'When on, topic pages output QAPage schema markup, which can earn rich results in Google Search.', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => true,
                    ),
                ),
            ),
            'buddypress'       => array(
                'label'       => __( 'BuddyPress SEO', 'seo-maestro' ),
                'description' => __( 'Control SEO settings for BuddyPress members, groups, and activity.', 'seo-maestro' ),
                'fields'      => array(
                    'member_title'       => array(
                        'label'   => __( 'Member profile title', 'seo-maestro' ),
                        'help'    => __( 'Template for the browser title on BuddyPress member profile pages. Supports user name and site name variables.', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%user_name% - %sitename%',
                    ),
                    'member_description' => array(
                        'label'   => __( 'Member profile description', 'seo-maestro' ),
                        'help'    => __( 'Default meta description for member profile pages when no bio is available.', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => 'View %user_name% profile on %sitename%.',
                    ),
                    'group_title'        => array(
                        'label'   => __( 'Group title', 'seo-maestro' ),
                        'help'    => __( 'Template for the browser title on BuddyPress group pages. Supports group name and site name variables.', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%group_name% - %sitename%',
                    ),
                    'group_description'  => array(
                        'label'   => __( 'Group description', 'seo-maestro' ),
                        'help'    => __( 'Default meta description for BuddyPress group pages when no group description is available.', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%group_description%',
                    ),
                    'noindex_members'    => array(
                        'label'   => __( 'Noindex member profiles', 'seo-maestro' ),
                        'help'    => __( 'When on, member profile pages carry a noindex directive so search engines do not index individual profiles.', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'noindex_groups'     => array(
                        'label'   => __( 'Noindex groups', 'seo-maestro' ),
                        'help'    => __( 'When on, BuddyPress group pages carry a noindex directive so they are excluded from search results.', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'noindex_activity'   => array(
                        'label'   => __( 'Noindex activity streams', 'seo-maestro' ),
                        'help'    => __( 'When on, activity stream pages carry a noindex directive, preventing low-value stream URLs from appearing in search results.', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => true,
                    ),
                ),
            ),
        );
    }

    /**
     * Titles group schema (Rank Math field ids). Dynamic pt_* / tax_* keys are preserved on save.
     *
     * @return array{label: string, fields: array}
     */
    private static function get_titles_schema() {
        $default_str = '';
        $default_arr = array();
        return array(
            'label'  => __( 'Titles & Meta', 'seo-maestro' ),
            'fields' => array(
                'robots_global'              => array(
                    'label'   => 'Default robots meta',
                    'help'    => 'Default value for the robots meta tag emitted in every page\'s head. This is a per-page directive, separate from the site-wide /robots.txt file edited under Status > Tools > Robots.txt.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'advanced_robots_global'     => array(
                    'label'   => 'Advanced robots meta',
                    'help'    => 'Extra robots-meta directives applied site-wide, one per line. These are per-page meta tags, not entries in /robots.txt.',
                    'type'    => 'array',
                    'default' => $default_arr,
                ),
                'noindex_empty_taxonomies'   => array(
                    'label'   => 'Noindex empty taxonomies',
                    'help'    => 'When on, category and tag archive pages with no published posts carry a noindex directive, keeping thin pages out of search results.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'title_separator'            => array(
                    'label'   => 'Title separator',
                    'help'    => 'The character placed between the page title and site name in the browser tab, for example "My Post - My Site".',
                    'type'    => 'string',
                    'default' => '-',
                ),
                'rewrite_title'              => array(
                    'label'   => 'Rewrite title',
                    'help'    => 'When on, SEO Maestro replaces the default WordPress title with the format you configure here.',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'capitalize_titles'          => array(
                    'label'   => 'Capitalize titles',
                    'help'    => 'When on, each word in automatically generated titles is capitalized (title case).',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'homepage_title'             => array(
                    'label'   => 'Homepage title',
                    'help'    => 'The SEO title shown in browser tabs and search results for your front page. Leave blank to use the WordPress site title.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_description'       => array(
                    'label'   => 'Homepage description',
                    'help'    => 'The meta description for your front page. Appears in search result snippets; aim for 120-160 characters.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_custom_robots'     => array(
                    'label'   => 'Homepage custom robots',
                    'help'    => 'Custom robots meta value applied only to the front page, overriding the site-wide default.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_robots'            => array(
                    'label'   => 'Homepage robots',
                    'help'    => 'Robots directives for the front page, one per line. These override the global robots setting only for the homepage.',
                    'type'    => 'array',
                    'default' => $default_arr,
                ),
                'homepage_advanced_robots'   => array(
                    'label'   => 'Homepage advanced robots',
                    'help'    => 'Advanced robots directives for the front page, one per line, such as max-snippet or max-image-preview.',
                    'type'    => 'array',
                    'default' => $default_arr,
                ),
                'disable_author_archives'    => array(
                    'label'   => 'Disable author archives',
                    'help'    => 'When on, author archive pages redirect to the homepage so search engines do not index thin author listing pages.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'url_author_base'            => array(
                    'label'   => 'Author base',
                    'help'    => 'The URL segment used for author archive pages, for example "author" produces /author/username/.',
                    'type'    => 'string',
                    'default' => 'author',
                ),
                'author_archive_title'       => array(
                    'label'   => 'Author archive title',
                    'help'    => 'Template for the browser title on author archive pages. Use variables like %user_name% and %sitename%.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'author_archive_description' => array(
                    'label'   => 'Author archive description',
                    'help'    => 'Default meta description for author archive pages when the author has no biography.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'disable_date_archives'      => array(
                    'label'   => 'Disable date archives',
                    'help'    => 'When on, date-based archive pages redirect to the homepage, preventing duplicate content from yearly and monthly URLs.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'date_archive_title'         => array(
                    'label'   => 'Date archive title',
                    'help'    => 'Template for the browser title on date archive pages such as /2024/01/. Use %date% and %sitename%.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                '404_title'                  => array(
                    'label'   => '404 title',
                    'help'    => 'The browser title shown on your 404 error page. Use %sitename% to include the site name.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'search_title'               => array(
                    'label'   => 'Search title',
                    'help'    => 'Template for the browser title on search results pages. Use %search_query% to include the search term.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'noindex_search'             => array(
                    'label'   => 'Noindex search',
                    'help'    => 'When on, internal search result pages carry a noindex directive so they do not appear in search engines.',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'noindex_paginated_pages'    => array(
                    'label'   => 'Noindex paginated pages',
                    'help'    => 'When on, page 2 and beyond of archive or post pagination carry a noindex directive.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'knowledgegraph_type'        => array(
                    'label'   => 'Knowledge graph type',
                    'help'    => 'Whether this site represents a Person or an Organization in the Google knowledge graph and schema output.',
                    'type'    => 'select',
                    'default' => 'Organization',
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
                'website_name'               => array(
                    'label'   => 'Website name',
                    'help'    => 'The official name of this website used in schema markup and the knowledge graph. Defaults to the WordPress site title.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'twitter_card_type'          => array(
                    'label'   => 'Twitter card type',
                    'help'    => 'The Twitter (X) card style used when pages are shared. "summary_large_image" shows a full-width image above the description.',
                    'type'    => 'string',
                    'default' => 'summary_large_image',
                ),
            ),
        );
    }

    /**
     * General group schema (Rank Math field ids).
     *
     * @return array{label: string, fields: array}
     */
    private static function get_general_schema() {
        $default_str = '';
        $default_arr = array();
        return array(
            'label'  => __( 'General', 'seo-maestro' ),
            'fields' => array(
                'strip_category_base'       => array(
                    'label'   => 'Strip category base',
                    'help'    => 'When on, removes the /category/ prefix from category URLs, turning /category/news/ into /news/.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'nofollow_external_links'   => array(
                    'label'   => 'Nofollow external links',
                    'help'    => 'When on, adds rel="nofollow" to all outbound links in post content, signalling to search engines not to pass ranking credit.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'nofollow_image_links'      => array(
                    'label'   => 'Nofollow image links',
                    'help'    => 'When on, adds rel="nofollow" to links that wrap images, in addition to the general external link setting.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'new_window_external_links' => array(
                    'label'   => 'Open external links in new window',
                    'help'    => 'When on, adds target="_blank" to outbound links so visitors are not navigated away from your site.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'breadcrumbs'               => array(
                    'label'   => 'Breadcrumbs',
                    'help'    => 'When on, enables the breadcrumb trail feature. Use the seo_maestro_breadcrumbs() template tag to display it in your theme.',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'breadcrumbs_separator'     => array(
                    'label'   => 'Breadcrumbs separator',
                    'help'    => 'The character placed between breadcrumb items, for example "/" produces Home / Category / Post.',
                    'type'    => 'string',
                    'default' => '-',
                ),
                'breadcrumbs_home'          => array(
                    'label'   => 'Breadcrumbs home',
                    'help'    => 'The URL the home breadcrumb item links to. Leave blank to use the site URL.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'breadcrumbs_home_label'    => array(
                    'label'   => 'Breadcrumbs home label',
                    'help'    => 'The text label for the first breadcrumb item. Defaults to "Home" when left blank.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'google_verify'             => array(
                    'label'   => 'Google verification',
                    'help'    => 'Paste the meta tag content value from Google Search Console to verify site ownership. Only the content attribute value is needed.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'bing_verify'               => array(
                    'label'   => 'Bing verification',
                    'help'    => 'Paste the meta tag content value from Bing Webmaster Tools to verify site ownership. Only the content attribute value is needed.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'frontend_seo_score'        => array(
                    'label'   => 'Frontend SEO score',
                    'help'    => 'When on, displays a small SEO score badge on the frontend for logged-in editors, useful for reviewing content quality without visiting the admin.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'rss_before_content'        => array(
                    'label'   => 'RSS before content',
                    'help'    => 'HTML snippet injected before post content in your RSS feed, useful for adding a notice or link back to the original post.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'rss_after_content'         => array(
                    'label'   => 'RSS after content',
                    'help'    => 'HTML snippet injected after post content in your RSS feed, useful for adding a byline or copyright notice.',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'delete_data_on_uninstall'  => array(
                    'label'   => __( 'Delete all data on uninstall', 'seo-maestro' ),
                    'help'    => __( 'When on, all plugin settings and post meta are permanently removed when the plugin is deleted. Leave off to preserve data between reinstalls.', 'seo-maestro' ),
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
            'label'  => __( 'Sitemap', 'seo-maestro' ),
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
                'html_sitemap'           => array(
                    'label'   => 'HTML sitemap',
                    'help'    => 'When on, generates a human-readable HTML sitemap page you can embed in your site using the provided shortcode.',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'html_sitemap_display'   => array(
                    'label'   => 'HTML sitemap display',
                    'help'    => 'Controls how the HTML sitemap is organized, for example grouped by post type or as a flat list.',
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
            'label'       => __( 'Instant Indexing', 'seo-maestro' ),
            'description' => __( 'Submit URLs to search engines via the IndexNow protocol when content changes.', 'seo-maestro' ),
            'fields'      => array(
                'enabled'                => array(
                    'label'   => __( 'Enable Instant Indexing', 'seo-maestro' ),
                    'help'    => __( 'When on, published or updated URLs are automatically submitted to Bing, Yandex, and other IndexNow-compatible search engines.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'api_key'                => array(
                    'label'   => __( 'IndexNow API key', 'seo-maestro' ),
                    'help'    => __( 'Your IndexNow API key. Generate one at bing.com/indexnow and paste it here; the matching key file is created automatically.', 'seo-maestro' ),
                    'type'    => 'password',
                    'default' => '',
                ),
                'auto_submit_post_types' => array(
                    'label'   => __( 'Auto-submit post types', 'seo-maestro' ),
                    'help'    => __( 'Only URLs belonging to the selected post types are automatically submitted when published or updated.', 'seo-maestro' ),
                    'type'    => 'multiselect',
                    'default' => array( 'post', 'page' ),
                    'options' => array(),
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
            'label'       => __( 'Image SEO', 'seo-maestro' ),
            'description' => __( 'Automatically add missing alt text and title attributes. Supports title, filename, category, and site name variables.', 'seo-maestro' ),
            'fields'      => array(
                'add_alt'      => array(
                    'label'   => __( 'Add missing alt text', 'seo-maestro' ),
                    'help'    => __( 'When on, images that have no alt attribute automatically receive one based on the format template below.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'alt_format'   => array(
                    'label'   => __( 'Alt text format', 'seo-maestro' ),
                    'help'    => __( 'Template used to generate missing alt text. Supports the title, filename, category, and site name variables.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%title%',
                ),
                'add_title'    => array(
                    'label'   => __( 'Add missing title attributes', 'seo-maestro' ),
                    'help'    => __( 'When on, images that have no title attribute automatically receive one based on the title format template below.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'title_format' => array(
                    'label'   => __( 'Title format', 'seo-maestro' ),
                    'help'    => __( 'Template used to generate missing image title attributes. Supports the title, filename, category, and site name variables.', 'seo-maestro' ),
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
                'value' => 'Doctor',
                'label' => 'Doctor',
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
                'value' => 'GymOrFitnessCenter',
                'label' => 'GymOrFitnessCenter',
            ),
            array(
                'value' => 'Lawyer',
                'label' => 'Lawyer',
            ),
            array(
                'value' => 'Accounting Firm',
                'label' => 'Accounting Firm',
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
                'value' => '$$$$',
                'label' => '$$$$\n',
            ),
            array(
                'value' => '$$$$',
                'label' => '$$$$\n',
            ),
        );

        return array(
            'label'       => __( 'Local SEO', 'seo-maestro' ),
            'description' => __( 'Configure your local business information for LocalBusiness schema and Google Maps integration.', 'seo-maestro' ),
            'fields'      => array(
                'business_type'    => array(
                    'label'   => __( 'Business type', 'seo-maestro' ),
                    'help'    => __( 'The schema.org business category used in LocalBusiness markup. Choose the type that best describes your business.', 'seo-maestro' ),
                    'type'    => 'select',
                    'default' => 'LocalBusiness',
                    'options' => $business_types,
                ),
                'business_name'    => array(
                    'label'   => __( 'Business name', 'seo-maestro' ),
                    'help'    => __( 'The trading name of your business as it appears to customers, used in LocalBusiness schema markup.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'legal_name'       => array(
                    'label'   => __( 'Legal name', 'seo-maestro' ),
                    'help'    => __( 'The officially registered legal name of your business, if different from the trading name. Used in schema markup.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'description'      => array(
                    'label'   => __( 'Business description', 'seo-maestro' ),
                    'help'    => __( 'A short description of what your business does, included in LocalBusiness schema markup.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'logo_id'          => array(
                    'label'   => __( 'Logo ID', 'seo-maestro' ),
                    'help'    => __( 'The WordPress media library attachment ID of your business logo, used in schema markup and the knowledge graph.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'street_address'   => array(
                    'label'   => __( 'Street address', 'seo-maestro' ),
                    'help'    => __( 'Your business street address, included in LocalBusiness schema to help customers and search engines locate you.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_locality' => array(
                    'label'   => __( 'City', 'seo-maestro' ),
                    'help'    => __( 'The city or town where your business is located, used in the schema postal address.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_region'   => array(
                    'label'   => __( 'State/Province', 'seo-maestro' ),
                    'help'    => __( 'The state, province, or region where your business is located, used in the schema postal address.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'postal_code'      => array(
                    'label'   => __( 'Postal code', 'seo-maestro' ),
                    'help'    => __( 'The postal or ZIP code of your business address, used in the schema postal address.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_country'  => array(
                    'label'   => __( 'Country code', 'seo-maestro' ),
                    'help'    => __( 'Two-letter ISO country code for your business location, for example US, GB, or ZA.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => 'US',
                ),
                'telephone'        => array(
                    'label'   => __( 'Phone number', 'seo-maestro' ),
                    'help'    => __( 'Your business phone number in international format, included in LocalBusiness schema and Google Maps panels.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'email'            => array(
                    'label'   => __( 'Email', 'seo-maestro' ),
                    'help'    => __( 'The public contact email address for your business, included in LocalBusiness schema markup.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'website'          => array(
                    'label'   => __( 'Website URL', 'seo-maestro' ),
                    'help'    => __( 'The primary URL of your business website, used in LocalBusiness schema. Defaults to your site URL if left blank.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'geo_latitude'     => array(
                    'label'   => __( 'Latitude', 'seo-maestro' ),
                    'help'    => __( 'The decimal latitude of your business location, used in geo schema markup for map integrations.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'geo_longitude'    => array(
                    'label'   => __( 'Longitude', 'seo-maestro' ),
                    'help'    => __( 'The decimal longitude of your business location, used in geo schema markup for map integrations.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'opening_hours'    => array(
                    'label'   => __( 'Opening hours', 'seo-maestro' ),
                    'help'    => __( 'Business opening hours, one entry per line in schema.org format, for example "Mo-Fr 09:00-17:00".', 'seo-maestro' ),
                    'type'    => 'array',
                    'default' => array(),
                ),
                'price_range'      => array(
                    'label'   => __( 'Price range', 'seo-maestro' ),
                    'help'    => __( 'Approximate price range of your business using dollar signs. Shown in schema markup and may appear in search knowledge panels.', 'seo-maestro' ),
                    'type'    => 'select',
                    'default' => '',
                    'options' => $price_ranges,
                ),
                'same_as'          => array(
                    'label'   => __( 'Social profile URLs', 'seo-maestro' ),
                    'help'    => __( 'Your business social profile URLs, one per line. Included in schema sameAs to connect your site with social media profiles.', 'seo-maestro' ),
                    'type'    => 'array',
                    'default' => array(),
                ),
            ),
        );
    }

    /**
     * Rich Snippet group schema.
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_rich_snippet_schema() {
        return array(
            'label'       => __( 'Rich Snippet', 'seo-maestro' ),
            'description' => __( 'Control schema markup and rich snippet settings.', 'seo-maestro' ),
            'fields'      => array(
                'default_article_type'  => array(
                    'label'   => __( 'Default article type', 'seo-maestro' ),
                    'help'    => __( 'The schema.org article subtype applied to posts by default. Choose BlogPosting for blogs, NewsArticle for news sites, or TechArticle for technical content.', 'seo-maestro' ),
                    'type'    => 'select',
                    'default' => 'Article',
                    'options' => array(
                        array(
                            'value' => 'Article',
                            'label' => 'Article',
                        ),
                        array(
                            'value' => 'BlogPosting',
                            'label' => 'BlogPosting',
                        ),
                        array(
                            'value' => 'NewsArticle',
                            'label' => 'NewsArticle',
                        ),
                        array(
                            'value' => 'TechArticle',
                            'label' => 'TechArticle',
                        ),
                    ),
                ),
                'enable_product_schema' => array(
                    'label'   => __( 'Enable Product schema for WooCommerce', 'seo-maestro' ),
                    'help'    => __( 'When on, WooCommerce product pages include Product schema markup, enabling price and availability rich results in search.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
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
            'label'       => __( 'WooCommerce SEO', 'seo-maestro' ),
            'description' => __( 'Control SEO settings for WooCommerce products, categories, and shop pages.', 'seo-maestro' ),
            'fields'      => array(
                'product_title_format'  => array(
                    'label'   => __( 'Product title format', 'seo-maestro' ),
                    'help'    => __( 'Template for the browser title on WooCommerce product pages. Supports product name and site name variables.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%product_name% - %sitename%',
                ),
                'product_desc_format'   => array(
                    'label'   => __( 'Product description format', 'seo-maestro' ),
                    'help'    => __( 'Template for the meta description on product pages. Supports the product short description variable.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%product_shortdesc%',
                ),
                'category_title_format' => array(
                    'label'   => __( 'Category title format', 'seo-maestro' ),
                    'help'    => __( 'Template for the browser title on WooCommerce product category archive pages. Supports term title and site name variables.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%term_title% Products - %sitename%',
                ),
                'shop_title_format'     => array(
                    'label'   => __( 'Shop page title', 'seo-maestro' ),
                    'help'    => __( 'Template for the browser title on the main WooCommerce shop page. Supports the site name variable.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => 'Shop - %sitename%',
                ),
                'enable_product_schema' => array(
                    'label'   => __( 'Enable Product schema', 'seo-maestro' ),
                    'help'    => __( 'When on, product pages include Product schema markup so search engines can display price and availability as rich results.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'enable_og_product'     => array(
                    'label'   => __( 'Enable Product OG tags', 'seo-maestro' ),
                    'help'    => __( 'When on, product pages include Open Graph product tags (price, currency, availability) for richer social media sharing cards.', 'seo-maestro' ),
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
            'label'       => __( '404 Monitor', 'seo-maestro' ),
            'description' => __( 'Configure 404 error logging and redirect settings.', 'seo-maestro' ),
            'fields'      => array(
                'mode'                => array(
                    'label'   => __( 'Log mode', 'seo-maestro' ),
                    'help'    => __( 'Simple logs only the URL; Advanced also captures referrer, user agent, and IP address for deeper diagnosis.', 'seo-maestro' ),
                    'type'    => 'select',
                    'default' => 'simple',
                    'options' => array(
                        array(
                            'value' => 'simple',
                            'label' => __( 'Simple (URI only)', 'seo-maestro' ),
                        ),
                        array(
                            'value' => 'advanced',
                            'label' => __( 'Advanced (full details)', 'seo-maestro' ),
                        ),
                    ),
                ),
                'ignore_query_params' => array(
                    'label'   => __( 'Ignore query parameters', 'seo-maestro' ),
                    'help'    => __( 'When on, URLs that differ only by query string are grouped as the same 404, reducing noise in the log.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'exclude_patterns'    => array(
                    'label'   => __( 'Exclude patterns', 'seo-maestro' ),
                    'help'    => __( 'URL patterns to skip when logging 404 errors. One pattern per line; supports partial matches like /wp-admin/.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => "/wp-admin/\n/wp-includes/\n/favicon.ico",
                ),
                'log_limit'           => array(
                    'label'   => __( 'Maximum log entries', 'seo-maestro' ),
                    'help'    => __( 'The 404 log is automatically pruned once it exceeds this number of entries, keeping the database lean.', 'seo-maestro' ),
                    'type'    => 'integer',
                    'default' => 1000,
                ),
            ),
        );
    }

    /**
     * Web Stories group schema.
     *
     * @return array{label: string, description: string, fields: array}
     */
    private static function get_web_stories_schema() {
        return array(
            'label'       => __( 'Web Stories SEO', 'seo-maestro' ),
            'description' => __( 'Control SEO settings for Google Web Stories.', 'seo-maestro' ),
            'fields'      => array(
                'title_format'       => array(
                    'label'   => __( 'Story title format', 'seo-maestro' ),
                    'help'    => __( 'Template for the browser title on Google Web Story pages. Supports the story title and site name variables.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%title% - %sitename%',
                ),
                'description_format' => array(
                    'label'   => __( 'Story description format', 'seo-maestro' ),
                    'help'    => __( 'Template for the meta description on Web Story pages. Supports the excerpt variable to pull the story summary.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%excerpt%',
                ),
                'enable_schema'      => array(
                    'label'   => __( 'Enable WebStory schema', 'seo-maestro' ),
                    'help'    => __( 'When on, Web Story pages include WebStory schema markup, which may improve how they appear in Google Discover.', 'seo-maestro' ),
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
            'label'       => __( 'LLM txt', 'seo-maestro' ),
            'description' => __( 'Configure llms.txt and llms-full.txt output for AI discoverability.', 'seo-maestro' ),
            'fields'      => array(
                'enabled'             => array(
                    'label'   => __( 'Enable llms.txt', 'seo-maestro' ),
                    'help'    => __( 'When on, a machine-readable llms.txt file is generated at your site root to help AI tools discover your content.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'post_types'          => array(
                    'label'   => __( 'Post types', 'seo-maestro' ),
                    'help'    => __( 'Which post types are included in llms.txt. Only selected types will be listed for AI discovery.', 'seo-maestro' ),
                    'type'    => 'multiselect',
                    'default' => array( 'post', 'page' ),
                    'options' => array(),
                ),
                'max_posts_per_type'  => array(
                    'label'   => __( 'Max posts per type', 'seo-maestro' ),
                    'help'    => __( 'The maximum number of posts to list per post type in llms.txt. Lower values keep the file size manageable.', 'seo-maestro' ),
                    'type'    => 'integer',
                    'default' => 100,
                ),
                'include_full_txt'    => array(
                    'label'   => __( 'Enable llms-full.txt', 'seo-maestro' ),
                    'help'    => __( 'When on, a second file (llms-full.txt) is generated that includes post content alongside URLs for richer AI indexing.', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'max_words_per_entry' => array(
                    'label'   => __( 'Max words per entry (full)', 'seo-maestro' ),
                    'help'    => __( 'Maximum number of words included per post in llms-full.txt. Keeps the full file from becoming excessively large.', 'seo-maestro' ),
                    'type'    => 'integer',
                    'default' => 2000,
                ),
                'custom_about'        => array(
                    'label'   => __( 'Custom about text', 'seo-maestro' ),
                    'help'    => __( 'A short description of your site included at the top of llms.txt. Helps AI tools understand your site purpose at a glance.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'excluded_posts'      => array(
                    'label'   => __( 'Excluded post IDs', 'seo-maestro' ),
                    'help'    => __( 'Comma-separated post IDs to omit from llms.txt and llms-full.txt, for example private or sensitive content.', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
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
     * @return array<string, array<string, mixed>>
     */
    public static function get_all() {
        $stored = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }
        $defaults = self::get_defaults();
        return self::deep_merge_nested( $defaults, $stored );
    }

    /**
     * Get values organized by group for REST/Vue. Masks password fields.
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
     * Use this for internal checks before 'init' to avoid early translation calls.
     *
     * @param string $group_id      Group id.
     * @param string $field_key     Field key.
     * @param mixed  $default_value Fallback if not in stored option.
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
     * @return array{schema: array, values: array, post_type_options?: array}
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

        return array(
            'schema'            => $schema,
            'values'            => self::get_nested_values(),
            'post_type_options' => $post_type_options,
            'module_registry'   => array_values( ModuleRegistry::get_all() ),
        );
    }

    /**
     * Update settings from nested payload (group => [ key => value ]). Preserves masked secrets and extra keys per group.
     *
     * @param array<string, array<string, mixed>> $nested Nested settings by group key.
     * @return void
     */
    public static function update_from_nested( array $nested ) {
        $current = self::get_all();
        $schema  = self::get_schema();

        foreach ( $nested as $group_id => $group_values ) {
            if ( ! is_array( $group_values ) ) {
                continue;
            }
            if ( ! isset( $current[ $group_id ] ) ) {
                $current[ $group_id ] = array();
            }
            $group_schema = isset( $schema[ $group_id ]['fields'] ) ? $schema[ $group_id ]['fields'] : array();
            foreach ( $group_values as $key => $value ) {
                if ( isset( $group_schema[ $key ] ) && 'password' === ( $group_schema[ $key ]['type'] ?? '' ) && self::MASK_PLACEHOLDER === $value ) {
                    continue;
                }
                if ( array_key_exists( $key, $group_schema ) ) {
                    $current[ $group_id ][ $key ] = self::sanitize_field( $key, $value, $group_schema[ $key ] );
                } else {
                    $current[ $group_id ][ $key ] = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_text_field( (string) $value );
                }
            }
        }

        update_option( self::OPTION_KEY, $current );
    }

    /**
     * Sanitize a single field value by type.
     *
     * @param string $key   Field key.
     * @param mixed  $value Raw value from request.
     * @param array  $field Schema field config (type, default, options).
     * @return mixed Sanitized value.
     */
    public static function sanitize_field( $key, $value, array $field ) {
        $type = isset( $field['type'] ) ? $field['type'] : 'string';
        switch ( $type ) {
            case 'boolean':
                return (bool) $value;
            case 'integer':
                return (int) $value;
            case 'multiselect':
            case 'array':
                if ( ! is_array( $value ) ) {
                    return is_string( $value ) ? array_map( 'sanitize_text_field', array_filter( explode( ',', $value ) ) ) : array();
                }
                return array_map( 'sanitize_text_field', array_values( $value ) );
            case 'select':
            case 'password':
            default:
                return sanitize_text_field( is_string( $value ) ? $value : '' );
        }
    }
}
