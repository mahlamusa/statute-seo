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
                        'type'    => 'password',
                        'default' => '',
                    ),
                    'openai_model'   => array(
                        'label'   => __( 'OpenAI Model', 'seo-maestro' ),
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
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'post_types'    => array(
                        'label'   => __( 'Post types', 'seo-maestro' ),
                        'type'    => 'multiselect',
                        'default' => array( 'post', 'page' ),
                        'options' => array(),
                    ),
                    'geo_targeting' => array(
                        'label'   => __( 'Geo-targeting', 'seo-maestro' ),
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
                        'type'    => 'string',
                        'default' => '%forum_title% - %sitename%',
                    ),
                    'topic_title'    => array(
                        'label'   => __( 'Topic title format', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%topic_title% | %forum_title%',
                    ),
                    'noindex_forums' => array(
                        'label'   => __( 'Noindex forums', 'seo-maestro' ),
                        'type'    => 'multiselect',
                        'default' => array(),
                        'options' => array(),
                    ),
                    'enable_schema'  => array(
                        'label'   => __( 'Enable QAPage schema', 'seo-maestro' ),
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
                        'type'    => 'string',
                        'default' => '%user_name% - %sitename%',
                    ),
                    'member_description' => array(
                        'label'   => __( 'Member profile description', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => 'View %user_name% profile on %sitename%.',
                    ),
                    'group_title'        => array(
                        'label'   => __( 'Group title', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%group_name% - %sitename%',
                    ),
                    'group_description'  => array(
                        'label'   => __( 'Group description', 'seo-maestro' ),
                        'type'    => 'string',
                        'default' => '%group_description%',
                    ),
                    'noindex_members'    => array(
                        'label'   => __( 'Noindex member profiles', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'noindex_groups'     => array(
                        'label'   => __( 'Noindex groups', 'seo-maestro' ),
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'noindex_activity'   => array(
                        'label'   => __( 'Noindex activity streams', 'seo-maestro' ),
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
                    'label'   => 'Robots global',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'advanced_robots_global'     => array(
                    'label'   => 'Advanced robots global',
                    'type'    => 'array',
                    'default' => $default_arr,
                ),
                'noindex_empty_taxonomies'   => array(
                    'label'   => 'Noindex empty taxonomies',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'title_separator'            => array(
                    'label'   => 'Title separator',
                    'type'    => 'string',
                    'default' => '-',
                ),
                'rewrite_title'              => array(
                    'label'   => 'Rewrite title',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'capitalize_titles'          => array(
                    'label'   => 'Capitalize titles',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'homepage_title'             => array(
                    'label'   => 'Homepage title',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_description'       => array(
                    'label'   => 'Homepage description',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_custom_robots'     => array(
                    'label'   => 'Homepage custom robots',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'homepage_robots'            => array(
                    'label'   => 'Homepage robots',
                    'type'    => 'array',
                    'default' => $default_arr,
                ),
                'homepage_advanced_robots'   => array(
                    'label'   => 'Homepage advanced robots',
                    'type'    => 'array',
                    'default' => $default_arr,
                ),
                'disable_author_archives'    => array(
                    'label'   => 'Disable author archives',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'url_author_base'            => array(
                    'label'   => 'Author base',
                    'type'    => 'string',
                    'default' => 'author',
                ),
                'author_archive_title'       => array(
                    'label'   => 'Author archive title',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'author_archive_description' => array(
                    'label'   => 'Author archive description',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'disable_date_archives'      => array(
                    'label'   => 'Disable date archives',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'date_archive_title'         => array(
                    'label'   => 'Date archive title',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                '404_title'                  => array(
                    'label'   => '404 title',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'search_title'               => array(
                    'label'   => 'Search title',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'noindex_search'             => array(
                    'label'   => 'Noindex search',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'noindex_paginated_pages'    => array(
                    'label'   => 'Noindex paginated pages',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'knowledgegraph_type'        => array(
                    'label'   => 'Knowledge graph type',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'website_name'               => array(
                    'label'   => 'Website name',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'twitter_card_type'          => array(
                    'label'   => 'Twitter card type',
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
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'nofollow_external_links'   => array(
                    'label'   => 'Nofollow external links',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'nofollow_image_links'      => array(
                    'label'   => 'Nofollow image links',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'new_window_external_links' => array(
                    'label'   => 'Open external links in new window',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'breadcrumbs'               => array(
                    'label'   => 'Breadcrumbs',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'breadcrumbs_separator'     => array(
                    'label'   => 'Breadcrumbs separator',
                    'type'    => 'string',
                    'default' => '-',
                ),
                'breadcrumbs_home'          => array(
                    'label'   => 'Breadcrumbs home',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'breadcrumbs_home_label'    => array(
                    'label'   => 'Breadcrumbs home label',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'google_verify'             => array(
                    'label'   => 'Google verification',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'bing_verify'               => array(
                    'label'   => 'Bing verification',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'frontend_seo_score'        => array(
                    'label'   => 'Frontend SEO score',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'rss_before_content'        => array(
                    'label'   => 'RSS before content',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'rss_after_content'         => array(
                    'label'   => 'RSS after content',
                    'type'    => 'string',
                    'default' => $default_str,
                ),
                'delete_data_on_uninstall'  => array(
                    'label'   => __( 'Delete all data on uninstall', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => false,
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
                    'type'    => 'integer',
                    'default' => 200,
                ),
                'include_images'         => array(
                    'label'   => 'Include images',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'include_featured_image' => array(
                    'label'   => 'Include featured image',
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'exclude_posts'          => array(
                    'label'   => 'Exclude posts',
                    'type'    => 'string',
                    'default' => '',
                ),
                'exclude_terms'          => array(
                    'label'   => 'Exclude terms',
                    'type'    => 'string',
                    'default' => '',
                ),
                'html_sitemap'           => array(
                    'label'   => 'HTML sitemap',
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'html_sitemap_display'   => array(
                    'label'   => 'HTML sitemap display',
                    'type'    => 'string',
                    'default' => '',
                ),
                'authors_sitemap'        => array(
                    'label'   => 'Authors sitemap',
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
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'api_key'                => array(
                    'label'   => __( 'IndexNow API key', 'seo-maestro' ),
                    'type'    => 'password',
                    'default' => '',
                ),
                'auto_submit_post_types' => array(
                    'label'   => __( 'Auto-submit post types', 'seo-maestro' ),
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
            'description' => __( 'Automatically add missing alt text and title attributes. Use %title%, %1$filename%, %2$category%, %3$sitename% as variables.', 'seo-maestro' ),
            'fields'      => array(
                'add_alt'      => array(
                    'label'   => __( 'Add missing alt text', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'alt_format'   => array(
                    'label'   => __( 'Alt text format', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%title%',
                ),
                'add_title'    => array(
                    'label'   => __( 'Add missing title attributes', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => false,
                ),
                'title_format' => array(
                    'label'   => __( 'Title format', 'seo-maestro' ),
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
                    'type'    => 'select',
                    'default' => 'LocalBusiness',
                    'options' => $business_types,
                ),
                'business_name'    => array(
                    'label'   => __( 'Business name', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'legal_name'       => array(
                    'label'   => __( 'Legal name', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'description'      => array(
                    'label'   => __( 'Business description', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'logo_id'          => array(
                    'label'   => __( 'Logo ID', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'street_address'   => array(
                    'label'   => __( 'Street address', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_locality' => array(
                    'label'   => __( 'City', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_region'   => array(
                    'label'   => __( 'State/Province', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'postal_code'      => array(
                    'label'   => __( 'Postal code', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'address_country'  => array(
                    'label'   => __( 'Country code', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => 'US',
                ),
                'telephone'        => array(
                    'label'   => __( 'Phone number', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'email'            => array(
                    'label'   => __( 'Email', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'website'          => array(
                    'label'   => __( 'Website URL', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'geo_latitude'     => array(
                    'label'   => __( 'Latitude', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'geo_longitude'    => array(
                    'label'   => __( 'Longitude', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'opening_hours'    => array(
                    'label'   => __( 'Opening hours', 'seo-maestro' ),
                    'type'    => 'array',
                    'default' => array(),
                ),
                'price_range'      => array(
                    'label'   => __( 'Price range', 'seo-maestro' ),
                    'type'    => 'select',
                    'default' => '',
                    'options' => $price_ranges,
                ),
                'same_as'          => array(
                    'label'   => __( 'Social profile URLs', 'seo-maestro' ),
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
                    'type'    => 'string',
                    'default' => '%product_name% - %sitename%',
                ),
                'product_desc_format'   => array(
                    'label'   => __( 'Product description format', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%product_shortdesc%',
                ),
                'category_title_format' => array(
                    'label'   => __( 'Category title format', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%term_title% Products - %sitename%',
                ),
                'shop_title_format'     => array(
                    'label'   => __( 'Shop page title', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => 'Shop - %sitename%',
                ),
                'enable_product_schema' => array(
                    'label'   => __( 'Enable Product schema', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'enable_og_product'     => array(
                    'label'   => __( 'Enable Product OG tags', 'seo-maestro' ),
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
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'exclude_patterns'    => array(
                    'label'   => __( 'Exclude patterns', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => "/wp-admin/\n/wp-includes/\n/favicon.ico",
                ),
                'log_limit'           => array(
                    'label'   => __( 'Maximum log entries', 'seo-maestro' ),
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
                    'type'    => 'string',
                    'default' => '%title% - %sitename%',
                ),
                'description_format' => array(
                    'label'   => __( 'Story description format', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '%excerpt%',
                ),
                'enable_schema'      => array(
                    'label'   => __( 'Enable WebStory schema', 'seo-maestro' ),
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
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'post_types'          => array(
                    'label'   => __( 'Post types', 'seo-maestro' ),
                    'type'    => 'multiselect',
                    'default' => array( 'post', 'page' ),
                    'options' => array(),
                ),
                'max_posts_per_type'  => array(
                    'label'   => __( 'Max posts per type', 'seo-maestro' ),
                    'type'    => 'integer',
                    'default' => 100,
                ),
                'include_full_txt'    => array(
                    'label'   => __( 'Enable llms-full.txt', 'seo-maestro' ),
                    'type'    => 'boolean',
                    'default' => true,
                ),
                'max_words_per_entry' => array(
                    'label'   => __( 'Max words per entry (full)', 'seo-maestro' ),
                    'type'    => 'integer',
                    'default' => 2000,
                ),
                'custom_about'        => array(
                    'label'   => __( 'Custom about text', 'seo-maestro' ),
                    'type'    => 'string',
                    'default' => '',
                ),
                'excluded_posts'      => array(
                    'label'   => __( 'Excluded post IDs', 'seo-maestro' ),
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
     * @param string $group_id  Group id.
     * @param string $field_key Field key.
     * @param mixed  $default   Fallback if not in stored option.
     * @return mixed
     */
    public static function get_raw( $group_id, $field_key, $default = null ) {
        $stored = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $stored ) ) {
            return $default;
        }

        return isset( $stored[ $group_id ][ $field_key ] ) ? $stored[ $group_id ][ $field_key ] : $default;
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
