<?php
/**
 * TemplateVariableConverter — translate competitor title/description template variables to Statute SEO syntax.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Convert title and description template variables from other SEO plugins.
 *
 * Each competitor uses its own placeholder syntax for dynamic values in title and
 * description templates: Yoast wraps tokens in %%double percents%%, SEOPress and AIOSEO
 * use the same shape with slightly different names, and Rank Math already uses the
 * single-percent shape that Statute SEO normalizes on. This converter takes a raw
 * template and a source plugin key and returns the equivalent Statute SEO template.
 *
 * Unknown tokens are passed through unchanged so that operators retain control over
 * any literal text or custom variables they have configured.
 *
 * @since 1.0.0
 */
class TemplateVariableConverter {

    /**
     * Yoast SEO placeholder map.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $yoast_map = array(
        '%%title%%'            => '%title%',
        '%%sitename%%'         => '%sitename%',
        '%%sitedesc%%'         => '%tagline%',
        '%%sep%%'              => '%sep%',
        '%%page%%'             => '%page%',
        '%%pagenumber%%'       => '%page%',
        '%%pagetotal%%'        => '%page%',
        '%%category%%'         => '%category%',
        '%%primary_category%%' => '%primary_category%',
        '%%tag%%'              => '%tag%',
        '%%term_title%%'       => '%term_title%',
        '%%term_description%%' => '%term_description%',
        '%%excerpt%%'          => '%excerpt%',
        '%%excerpt_only%%'     => '%excerpt%',
        '%%date%%'             => '%date%',
        '%%modified%%'         => '%modified%',
        '%%name%%'             => '%author%',
        '%%user_description%%' => '%author_description%',
        '%%searchphrase%%'     => '%search_query%',
        '%%pt_single%%'        => '%post_type%',
        '%%pt_plural%%'        => '%post_type%',
        '%%caption%%'          => '%caption%',
    );

    /**
     * SEOPress placeholder map.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $seopress_map = array(
        '%%sitetitle%%'             => '%sitename%',
        '%%tagline%%'               => '%tagline%',
        '%%post_title%%'            => '%title%',
        '%%post_excerpt%%'          => '%excerpt%',
        '%%post_date%%'             => '%date%',
        '%%post_modified_date%%'    => '%modified%',
        '%%post_author%%'           => '%author%',
        '%%post_category%%'         => '%category%',
        '%%post_tag%%'              => '%tag%',
        '%%_category_title%%'       => '%term_title%',
        '%%_category_description%%' => '%term_description%',
        '%%tag_title%%'             => '%term_title%',
        '%%tag_description%%'       => '%term_description%',
        '%%term_title%%'            => '%term_title%',
        '%%term_description%%'      => '%term_description%',
        '%%search_keywords%%'       => '%search_query%',
        '%%current_pagination%%'    => '%page%',
        '%%sep%%'                   => '%sep%',
        '%%currentday%%'            => '%date%',
        '%%currentmonth%%'          => '%date%',
        '%%currentyear%%'           => '%date%',
        '%%author_first_name%%'     => '%author%',
        '%%author_last_name%%'      => '%author%',
    );

    /**
     * Rank Math placeholder map.
     *
     * Rank Math already uses the single-percent placeholder syntax that Statute SEO
     * normalizes on, so most tokens pass through unchanged. The map exists to handle
     * the few variables Rank Math names differently from us.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $rankmath_map = array(
        '%name%'             => '%author%',
        '%user_description%' => '%author_description%',
        '%pt_single%'        => '%post_type%',
        '%pt_plural%'        => '%post_type%',
        '%seo_title%'        => '%title%',
        '%seo_description%'  => '%excerpt%',
        '%customterm%'       => '%term_title%',
        '%searchphrase%'     => '%search_query%',
        '%currentday%'       => '%date%',
        '%currentmonth%'     => '%date%',
        '%currentyear%'      => '%date%',
        '%currenttime%'      => '%date%',
        '%currentdate%'      => '%date%',
    );

    /**
     * SureRank placeholder map.
     *
     * SureRank uses the single-percent `%token%` syntax with its own naming
     * conventions. We normalise to the equivalent Statute SEO tokens so migrated
     * values resolve correctly after import.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $surerank_map = array(
        // Site-level tokens.
        '%site_name%'    => '%sitename%',
        '%tagline%'      => '%tagline%',
        '%separator%'    => '%sep%',
        // SureRank uses %sep% too, but some templates use %separator%.
        '%sep%'          => '%sep%',
        // Post-level tokens.
        '%title%'        => '%title%',
        '%content%'      => '%excerpt%',
        '%excerpt%'      => '%excerpt%',
        '%author%'       => '%author%',
        '%date%'         => '%date%',
        // Taxonomy tokens.
        '%description%'  => '%term_description%',
        '%term_title%'   => '%term_title%',
        // Misc.
        '%search_query%' => '%search_query%',
        '%page%'         => '%page%',
        '%currentdate%'  => '%date%',
        '%currentday%'   => '%date%',
        '%currentmonth%' => '%date%',
        '%currentyear%'  => '%date%',
        '%currenttime%'  => '%date%',
        // Tokens that have no Statute SEO equivalent — map to empty so they
        // don't leak into the stored string as literal text.
        '%site_url%'     => '',
        '%org_name%'     => '',
        '%org_logo%'     => '',
        '%org_url%'      => '',
        '%parent%'       => '',
    );

    /**
     * AIOSEO placeholder map.
     *
     * AIOSEO uses single-hash tokens such as `#post_title` and `#site_title` in
     * settings stored to the database, so we strip the hash and translate the
     * remainder to a Statute SEO variable.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $aioseo_map = array(
        '#post_title'           => '%title%',
        '#site_title'           => '%sitename%',
        '#tagline'              => '%tagline%',
        '#separator_sa'         => '%sep%',
        '#separator'            => '%sep%',
        '#post_excerpt'         => '%excerpt%',
        '#post_excerpt_only'    => '%excerpt%',
        '#post_content'         => '%excerpt%',
        '#post_date'            => '%date%',
        '#post_year'            => '%date%',
        '#post_month'           => '%date%',
        '#post_day'             => '%date%',
        '#post_modified_date'   => '%modified%',
        '#author_name'          => '%author%',
        '#author_first_name'    => '%author%',
        '#author_last_name'     => '%author%',
        '#author_bio'           => '%author_description%',
        '#categories'           => '%category%',
        '#tags'                 => '%tag%',
        '#taxonomy_title'       => '%term_title%',
        '#taxonomy_description' => '%term_description%',
        '#search_term'          => '%search_query%',
        '#current_page'         => '%page%',
    );

    /**
     * Convert a template string from a competitor plugin to Statute SEO syntax.
     *
     * @since 1.0.0
     *
     * @param string $template   The raw template value as stored by the source plugin.
     * @param string $plugin_key Source plugin key. Recognised values: 'yoast', 'aio', 'aioseo', 'seopress', 'rankmath', 'surerank'.
     *
     * @return string The converted template. Unknown plugin keys return the input unchanged.
     */
    public static function convert( string $template, string $plugin_key ): string {
        if ( '' === $template ) {
            return $template;
        }

        $map = self::get_map( $plugin_key );
        if ( empty( $map ) ) {
            return $template;
        }

        return strtr( $template, $map );
    }

    /**
     * Get the variable map for a given source plugin key.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key Source plugin key.
     *
     * @return array<string, string>
     */
    private static function get_map( string $plugin_key ): array {
        switch ( $plugin_key ) {
            case 'yoast':
                return self::$yoast_map;
            case 'seopress':
                return self::$seopress_map;
            case 'rankmath':
                return self::$rankmath_map;
            case 'surerank':
                return self::$surerank_map;
            case 'aio':
            case 'aioseo':
                return self::$aioseo_map;
            default:
                return array();
        }
    }
}
