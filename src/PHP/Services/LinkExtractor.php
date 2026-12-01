<?php
namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Service class for extracting and classifying links from HTML content.
 *
 * @since 1.0.0
 */
class LinkExtractor {

    const IGNORED_PROTOCOLS = 'javascript|mailto|tel|skype|sms';

    /**
     * Parse HTML content and extract classified link data.
     *
     * @param string $content       Post HTML content.
     * @param bool   $include_links Whether to include full link details (slower due to DB lookups).
     * @return array{links: array, internal_count: int, external_count: int}
     */
    public static function extract( string $content, bool $include_links = false ): array {
        $result = array(
            'links'          => array(),
            'internal_count' => 0,
            'external_count' => 0,
        );

        if ( '' === $content ) {
            return $result;
        }

        $prepared = self::strip_unsafe_blocks( $content );
        if ( '' === $prepared ) {
            return $result;
        }

        $site_host = wp_parse_url( home_url(), PHP_URL_HOST );

        if ( preg_match_all( '/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $prepared, $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) {
                $url  = $match[1];
                $type = self::classify_url( $url, (string) $site_host );

                if ( 'ignored' === $type ) {
                    continue;
                }

                if ( 'internal' === $type ) {
                    ++$result['internal_count'];
                } else {
                    ++$result['external_count'];
                }

                if ( $include_links ) {
                    $text           = wp_strip_all_tags( $match[2] );
                    $target_post_id = 'internal' === $type ? self::resolve_post_id( $url ) : null;

                    $result['links'][] = array(
                        'url'            => $url,
                        'type'           => $type,
                        'text'           => $text,
                        'target_post_id' => $target_post_id,
                    );
                }
            }
        }

        return $result;
    }

    /**
     * Strip script and style blocks from HTML before parsing.
     *
     * @param string $content HTML content.
     * @return string Content without scripts/styles.
     */
    private static function strip_unsafe_blocks( string $content ): string {
        return (string) preg_replace( '/<(script|style)[^>]*>.*?<\/\1>/is', '', $content );
    }

    /**
     * Classify a URL as internal, external, or ignored.
     *
     * Also used by the SEO audit to tell images on this site from images on
     * other sites, which it only requests once the user opts in.
     *
     * @since 1.0.0
     *
     * @param string $url       The URL to classify.
     * @param string $site_host The host of the current site.
     *
     * @return string 'internal', 'external', or 'ignored'.
     */
    public static function classify_url( string $url, string $site_host ): string {
        $url = trim( $url );

        // Ignored protocols or empty hrefs.
        if ( '' === $url || '#' === $url[0] ) {
            return 'ignored';
        }

        if ( preg_match( '/^(' . self::IGNORED_PROTOCOLS . '):/i', $url ) ) {
            return 'ignored';
        }

        $parsed_host = wp_parse_url( $url, PHP_URL_HOST );

        // Relative URLs have no host, treat as internal.
        if ( ! $parsed_host ) {
            // If it's protocol-relative like //example.com, parse again.
            if ( str_starts_with( $url, '//' ) ) {
                $parsed_host = wp_parse_url( 'http:' . $url, PHP_URL_HOST );
                if ( ! $parsed_host ) {
                    return 'internal';
                }
            } else {
                return 'internal';
            }
        }

        // Case-insensitive host comparison.
        if ( strtolower( (string) $parsed_host ) === strtolower( $site_host ) ) {
            return 'internal';
        }

        // The www. prefix check (if site_host lacks it, but url has it, or vice versa).
        if ( self::without_www( (string) $parsed_host ) === self::without_www( $site_host ) ) {
            return 'internal';
        }

        return 'external';
    }

    /**
     * Lowercase a host and drop a leading www. label.
     *
     * Only the whole www. label is removed, so web.example.com stays
     * web.example.com and w.example.com does not become example.com.
     *
     * @since 1.0.0
     *
     * @param string $host Host name.
     *
     * @return string Host without a leading www. label.
     */
    private static function without_www( string $host ): string {
        $host = strtolower( $host );

        return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
    }

    /**
     * Resolve an internal URL to a WordPress post ID.
     *
     * @param string $url The internal URL.
     * @return int|null Post ID if found, otherwise null.
     */
    private static function resolve_post_id( string $url ): ?int {
        $post_id = url_to_postid( $url );
        return $post_id > 0 ? $post_id : null;
    }
}
