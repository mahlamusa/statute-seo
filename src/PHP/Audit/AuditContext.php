<?php
namespace StatuteSeo\Audit;

use StatuteSeo\Utils\TitleTemplate;
use WP_Post;
use Elementor\Plugin;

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
     * Effective SEO title (custom or post title).
     *
     * @var string
     */
    public readonly string $seo_title;

    /**
     * Effective meta description (custom or excerpt).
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
     * Build context from a post, pre-computing shared values.
     *
     * @since 1.0.0 Added $meta_overrides so callers can score against simulated
     *              meta (e.g. global-template title/description) when a post has
     *              no per-post value of its own.
     *
     * @param WP_Post              $post           Post to build context for.
     * @param array<string, mixed> $meta_overrides Optional. Meta values keyed by
     *                                             meta key that take precedence
     *                                             over stored meta only when the
     *                                             stored value is empty. Supports
     *                                             `_statute_seo_title` and
     *                                             `_statute_seo_meta_description`.
     */
    public function __construct( WP_Post $post, array $meta_overrides = array() ) {
        $this->locale   = (string) get_locale();
        $this->lang     = substr( $this->locale, 0, 2 );
        $seo_title      = get_post_meta( $post->ID, '_statute_seo_title', true );
        $meta_desc      = get_post_meta( $post->ID, '_statute_seo_meta_description', true );
        $focus_keywords = get_post_meta( $post->ID, '_statute_seo_focus_keywords', true );

        // A per-post value always wins; the override only fills an empty gap so
        // template-driven pages are scored against what actually renders.
        if ( ( ! is_string( $seo_title ) || '' === $seo_title ) && ! empty( $meta_overrides['_statute_seo_title'] ) ) {
            $seo_title = (string) $meta_overrides['_statute_seo_title'];
        }
        if ( ( ! is_string( $meta_desc ) || '' === $meta_desc ) && ! empty( $meta_overrides['_statute_seo_meta_description'] ) ) {
            $meta_desc = (string) $meta_overrides['_statute_seo_meta_description'];
        }

        $effective_title = is_string( $seo_title ) && '' !== $seo_title ? $seo_title : $post->post_title;
        $effective_desc  = is_string( $meta_desc ) ? $meta_desc : (string) $post->post_excerpt;

        // Resolve %title%/%sep%/%sitename%/%excerpt% so every criterion scores
        // the title/description that actually renders, not the literal template
        // tokens a user may have inserted as chips in the drawer. Assigned once
        // — seo_title/meta_desc are readonly.
        $this->seo_title    = TitleTemplate::resolve_title_template( $effective_title, $post );
        $this->meta_desc    = TitleTemplate::resolve_description_template( $effective_desc, $post );
        $this->focus        = $this->resolve_focus( $focus_keywords );
        $this->focus_lower  = mb_strtolower( $this->focus );
        $this->slug         = $post->post_name;
        $this->content_html = $this->extract_content( $post );
        // Replace brackets with spaces to prevent words from squishing when tags are stripped
        $html_spaced        = str_replace( array( '<', '>' ), array( ' <', '> ' ), $this->content_html );
        $this->content_text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html_spaced ) ) );
        $this->word_count   = str_word_count( $this->content_text );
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
            } else {
                // Fallback: extract text directly from Elementor data if frontend fails.
                $data = get_post_meta( $post->ID, '_elementor_data', true );
                if ( is_string( $data ) && '' !== $data ) {
                    $elements = json_decode( $data, true );
                    if ( is_array( $elements ) ) {
                        // Elementor data is a tree. For basic keyword detection, serializing the JSON
                        // values and stripping non-text keys is a highly robust fallback.
                        $content = wp_strip_all_tags( $this->extract_elementor_text( $elements ) );
                    }
                }
            }
        }

        // Future integrations for Divi, Beaver Builder, etc. can go here.

        return $content;
    }

    /**
     * Recursively extract raw text from Elementor widget data.
     *
     * @since 1.0.0
     *
     * @param array $elements Elementor JSON tree.
     *
     * @return string Extracted text.
     */
    private function extract_elementor_text( array $elements ): string {
        $text = '';
        foreach ( $elements as $node ) {
            if ( isset( $node['settings'] ) && is_array( $node['settings'] ) ) {
                // Common text fields in Elementor widgets
                foreach ( array( 'title', 'editor', 'text', 'html', 'description' ) as $key ) {
                    if ( ! empty( $node['settings'][ $key ] ) && is_string( $node['settings'][ $key ] ) ) {
                        $text .= ' ' . $node['settings'][ $key ];
                    }
                }
            }
            if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
                $text .= ' ' . $this->extract_elementor_text( $node['elements'] );
            }
        }
        return $text;
    }

    /**
     * Perform a cached HEAD request against a URL.
     *
     * Results are stored in a 24-hour site transient keyed by URL.
     * On timeout, returns code -1 so callers can emit an info result.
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
                'sslverify' => false,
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
     * Perform a cached HEAD request (internal helper).
     *
     * @since 1.0.0
     *
     * @param string $url    URL.
     * @param string $method HTTP method (HEAD or GET).
     *
     * @return array{code: int, size: int|null} HTTP result.
     */
    private function http_request( string $url, string $method ): array {
        if ( isset( $this->http_cache[ $url ] ) ) {
            return $this->http_cache[ $url ];
        }

        $transient_key = 'statute_seo_http_' . md5( $method . '_' . $url );
        $cached        = get_site_transient( $transient_key );
        if ( is_array( $cached ) ) {
            $this->http_cache[ $url ] = $cached;
            return $cached;
        }

        $response = wp_remote_head(
            $url,
            array(
                'timeout'   => self::HTTP_TIMEOUT,
                'sslverify' => false,
                'headers'   => array( 'X-Statute-SEO-Audit' => '1' ),
            )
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
     * Resolve primary focus keyword from meta value.
     *
     * @since 1.0.0
     *
     * @param mixed $focus_keywords Raw meta value.
     *
     * @return string Primary keyword or empty string.
     */
    private function resolve_focus( mixed $focus_keywords ): string {
        if ( is_array( $focus_keywords ) && ! empty( $focus_keywords ) ) {
            return sanitize_text_field( (string) reset( $focus_keywords ) );
        }
        if ( is_string( $focus_keywords ) && '' !== $focus_keywords ) {
            return sanitize_text_field( $focus_keywords );
        }
        return '';
    }
}
