<?php
namespace StatuteSeo\Audit;

use StatuteSeo\Frontend\PostSeoMeta;
use StatuteSeo\Services\LinkExtractor;
use StatuteSeo\Settings;
use StatuteSeo\Utils\UrlProbe;
use WP_Post;
use Elementor\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Shared context bag passed to every criterion during a single post audit.
 *
 * Pre-computes expensive values once so individual criterion classes do not
 * repeat work. Also caches HTTP HEAD/GET responses across criteria.
 *
 * @since 1.0.0
 */
class AuditContext {

    /**
     * WordPress locale string (e.g. en_US, es_ES).
     *
     * @var string
     */
    public readonly string $locale;

    /**
     * Two-letter language code derived from locale (e.g. en, es, fr).
     *
     * @var string
     */
    public readonly string $lang;

    /**
     * Primary focus keyword (empty string if not set).
     *
     * @var string
     */
    public readonly string $focus;

    /**
     * Lowercase version of focus keyword.
     *
     * @var string
     */
    public readonly string $focus_lower;

    /**
     * Title the post's page outputs.
     *
     * @var string
     */
    public readonly string $seo_title;

    /**
     * Meta description the post's page outputs, or empty when it prints none.
     *
     * @var string
     */
    public readonly string $meta_desc;

    /**
     * Post slug.
     *
     * @var string
     */
    public readonly string $slug;

    /**
     * Plain-text content (HTML stripped).
     *
     * @var string
     */
    public readonly string $content_text;

    /**
     * Raw HTML content.
     *
     * @var string
     */
    public readonly string $content_html;

    /**
     * Word count of plain-text content.
     *
     * @var int
     */
    public readonly int $word_count;

    /**
     * HTTP HEAD/GET result cache keyed by URL (24h site transients).
     *
     * Array values: array{code: int, size: int|null}.
     *
     * @var array<string, array{code: int, size: int|null}>
     */
    private array $http_cache = array();

    /**
     * Timeout in seconds for HTTP requests.
     *
     * @var int
     */
    private const HTTP_TIMEOUT = 5;

    /**
     * HTTP result code for a URL on another site that was not requested.
     *
     * Images on other sites are only requested once the user turns on
     * Settings > Broken Link Detection > Check links and images on other sites.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const NOT_CHECKED_OTHER_SITE = -2;

    /**
     * Build context from a post, pre-computing shared values.
     *
     * The SEO title and meta description are the ones the post's page
     * outputs, worked out by PostSeoMeta like the front end does. Every
     * scoring path builds this context, so they all score the same text.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post to build context for.
     */
    public function __construct( WP_Post $post ) {
        $this->locale   = (string) get_locale();
        $this->lang     = substr( $this->locale, 0, 2 );
        $focus_keywords = get_post_meta( $post->ID, '_statute_seo_focus_keywords', true );

        $this->seo_title    = PostSeoMeta::title( $post );
        $this->meta_desc    = PostSeoMeta::description( $post );
        $this->focus        = self::resolve_focus( $focus_keywords );
        $this->focus_lower  = mb_strtolower( $this->focus );
        $this->slug         = $post->post_name;
        $this->content_html = $this->extract_content( $post );

        // 1. Space tags so stripped elements don't squish together
        $spaced_html = str_replace( array( '<', '>' ), array( ' <', '> ' ), $this->content_html );
        // 2. Strip all tags (and script/style contents)
        $stripped = wp_strip_all_tags( $spaced_html );
        // 3. Decode entities so &nbsp; becomes a real space character
        $decoded = html_entity_decode( $stripped, ENT_QUOTES, 'UTF-8' );
        // 4. Normalize all whitespace (including unicode NBSP) to a single space
        $this->content_text = trim( (string) preg_replace( '/\s+/u', ' ', $decoded ) );

        $this->word_count = str_word_count( $this->content_text );
    }

    /**
     * Safely extract the rendered HTML content of a post, including third-party builders.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post to extract content from.
     *
     * @return string Rendered HTML content.
     */
    private function extract_content( WP_Post $post ): string {
        $content = $post->post_content;

        // Process WordPress blocks (Gutenberg).
        if ( has_blocks( $content ) ) {
            $content = do_blocks( $content );
        }

        // Elementor integration: extract parsed widget HTML instead of raw shortcodes.
        if ( class_exists( \Elementor\Plugin::class ) && 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
            $elementor = \Elementor\Plugin::$instance;

            // In REST/Admin contexts, the frontend instance may not be loaded yet.
            if ( ! isset( $elementor->frontend ) && class_exists( \Elementor\Frontend::class ) ) {
                $elementor->frontend = new \Elementor\Frontend();
            }

            if ( isset( $elementor->frontend ) && is_callable( array( $elementor->frontend, 'get_builder_content_for_display' ) ) ) {
                // Returns the fully parsed Elementor HTML.
                $builder_content = $elementor->frontend->get_builder_content_for_display( $post->ID );
                if ( ! empty( $builder_content ) ) {
                    $content = $builder_content;
                }
            }
        }

        // Future integrations for Divi, Beaver Builder, etc. can go here.

        /**
         * Filter the post content the audit and content analysis read.
         *
         * Lets integrations add text stored outside the post body, such as
         * custom field values, so it counts towards the on-page checks.
         *
         * @since 1.0.0
         *
         * @param string $content Rendered HTML content of the post.
         * @param int    $post_id Post ID.
         */
        return (string) apply_filters( 'statute_seo_post_content', $content, $post->ID );
    }

    /**
     * Perform a cached HEAD request against a URL.
     *
     * A HEAD response with a 4xx or 5xx status, or a failed HEAD request, is
     * retried with GET through {@see UrlProbe::request()} and the GET result
     * is returned, so servers that reject HEAD are not reported as broken.
     * Results are stored in a 24-hour site transient keyed by URL.
     * On timeout, returns code -1 so callers can emit an info result.
     * A URL on another site is not requested, and returns code
     * {@see self::NOT_CHECKED_OTHER_SITE}, unless the user opted in to
     * checking links and images on other sites. Once they have, URLs on other
     * sites are requested with the safe request functions, which refuse
     * local and private addresses.
     *
     * @since 1.0.0
     *
     * @param string $url URL to probe.
     *
     * @return array{code: int, size: int|null} HTTP result.
     */
    public function head( string $url ): array {
        return $this->http_request( $url, 'HEAD' );
    }

    /**
     * Perform a cached GET request against a URL and return the body.
     *
     * @since 1.0.0
     *
     * @param string $url URL to fetch.
     *
     * @return array{code: int, body: string, size: int|null} HTTP result.
     */
    public function get( string $url ): array {
        $transient_key = 'statute_seo_http_' . md5( 'GET_' . $url );
        $cached        = get_site_transient( $transient_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $response = wp_remote_get(
            $url,
            array(
                'timeout'   => self::HTTP_TIMEOUT,
                'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
                'headers'   => array( 'X-Statute-SEO-Audit' => '1' ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return array(
                'code' => -1,
                'body' => '',
                'size' => null,
            );
        }

        $result = array(
            'code' => (int) wp_remote_retrieve_response_code( $response ),
            'body' => (string) wp_remote_retrieve_body( $response ),
            'size' => null,
        );

        set_site_transient( $transient_key, $result, DAY_IN_SECONDS );

        return $result;
    }

    /**
     * Perform a cached HEAD request with a GET fallback (internal helper).
     *
     * @since 1.0.0
     *
     * @param string $url    URL.
     * @param string $method HTTP method (HEAD or GET).
     *
     * @return array{code: int, size: int|null} HTTP result.
     */
    private function http_request( string $url, string $method ): array {
        $own_site = self::is_own_site( $url );
        if ( ! $own_site && ! (bool) Settings::get( 'broken_links', 'check_external', false ) ) {
            return array(
                'code' => self::NOT_CHECKED_OTHER_SITE,
                'size' => null,
            );
        }

        if ( isset( $this->http_cache[ $url ] ) ) {
            return $this->http_cache[ $url ];
        }

        $transient_key = 'statute_seo_http_' . md5( $method . '_' . $url );
        $cached        = get_site_transient( $transient_key );
        if ( is_array( $cached ) ) {
            $this->http_cache[ $url ] = $cached;
            return $cached;
        }

        $response = UrlProbe::request(
            $url,
            array(
                'timeout'   => self::HTTP_TIMEOUT,
                'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
                'headers'   => array( 'X-Statute-SEO-Audit' => '1' ),
            ),
            // Other sites go through the safe request functions, which refuse
            // local and private addresses; this site may itself be on one.
            ! $own_site
        );

        if ( is_wp_error( $response ) ) {
            $result = array(
                'code' => -1,
                'size' => null,
            );
        } else {
            $content_length = wp_remote_retrieve_header( $response, 'content-length' );
            $result         = array(
                'code' => (int) wp_remote_retrieve_response_code( $response ),
                'size' => is_numeric( $content_length ) ? (int) $content_length : null,
            );
        }

        set_site_transient( $transient_key, $result, DAY_IN_SECONDS );
        $this->http_cache[ $url ] = $result;

        return $result;
    }

    /**
     * Whether a URL is on this site.
     *
     * A URL is on this site when its host is the host of the home or
     * WordPress address, or when it is relative. The audit requests URLs on
     * other sites only when Settings > Broken Link Detection > Check links and
     * images on other sites is on, which is off by default.
     *
     * @since 1.0.0
     *
     * @param string $url URL to check.
     *
     * @return bool True when the URL is on this site.
     */
    private static function is_own_site( string $url ): bool {
        foreach ( array( home_url(), site_url() ) as $site_url ) {
            $site_host = (string) wp_parse_url( $site_url, PHP_URL_HOST );
            if ( 'external' !== LinkExtractor::classify_url( $url, $site_host ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve primary focus keyword from meta value.
     *
     * Also used by the bulk titles and descriptions tool to check AI
     * suggestions against the same keyword the audit uses.
     *
     * @since 1.0.0
     *
     * @param mixed $focus_keywords Raw meta value.
     *
     * @return string Primary keyword or empty string.
     */
    public static function resolve_focus( mixed $focus_keywords ): string {
        if ( is_array( $focus_keywords ) && ! empty( $focus_keywords ) ) {
            return sanitize_text_field( (string) reset( $focus_keywords ) );
        }
        if ( is_string( $focus_keywords ) && '' !== $focus_keywords ) {
            return sanitize_text_field( $focus_keywords );
        }
        return '';
    }
}
