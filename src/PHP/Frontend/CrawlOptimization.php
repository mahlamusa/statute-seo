<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Crawl Optimization: strip WordPress head and HTTP-header bloat on the frontend.
 *
 * Each toggle in the `crawl_optimization` settings group unhooks a WP default
 * so the corresponding tag/script/header never reaches the response. All
 * defaults are false — installs see no change until the user opts in.
 *
 * @since 1.0.0
 */
class CrawlOptimization {

    /**
     * Map of toggle key => list of [ hook, callback, priority ] action removals.
     *
     * Each tuple is passed straight to remove_action(). Toggles whose removal
     * requires multiple unrelated calls (emoji, dns_prefetch) are handled by
     * dedicated methods rather than added here.
     *
     * @var array<string, array<int, array{0:string,1:string,2:int}>>
     */
    private const HOOK_REMOVALS = array(
        'remove_shortlinks'    => array(
            array( 'wp_head', 'wp_shortlink_wp_head', 10 ),
            array( 'template_redirect', 'wp_shortlink_header', 11 ),
        ),
        'remove_rsd'           => array(
            array( 'wp_head', 'rsd_link', 10 ),
        ),
        'remove_wlw'           => array(
            array( 'wp_head', 'wlwmanifest_link', 10 ),
        ),
        'remove_generator'     => array(
            array( 'wp_head', 'wp_generator', 10 ),
        ),
        'remove_rest_api_link' => array(
            array( 'wp_head', 'rest_output_link_wp_head', 10 ),
            array( 'template_redirect', 'rest_output_link_header', 11 ),
        ),
        'remove_oembed'        => array(
            array( 'wp_head', 'wp_oembed_add_discovery_links', 10 ),
        ),
        'remove_adjacent'      => array(
            array( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 ),
        ),
        'remove_feed_links'    => array(
            array( 'wp_head', 'feed_links', 2 ),
            array( 'wp_head', 'feed_links_extra', 3 ),
        ),
        'remove_global_styles' => array(
            array( 'wp_enqueue_scripts', 'wp_enqueue_global_styles', 10 ),
            array( 'wp_footer', 'wp_enqueue_global_styles', 1 ),
        ),
    );

    /**
     * Register hook removals for every enabled toggle.
     *
     * Frontend-only. Runs on plugins_loaded, before translations may load, so
     * the toggles are read from the stored option: the merged settings build
     * the translated settings schema. Every toggle defaults to off, so a
     * toggle missing from the stored option is off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        if ( is_admin() ) {
            return;
        }

        foreach ( self::HOOK_REMOVALS as $key => $removals ) {
            if ( ! self::enabled( $key ) ) {
                continue;
            }
            foreach ( $removals as $tuple ) {
                remove_action( $tuple[0], $tuple[1], $tuple[2] );
            }
        }

        if ( self::enabled( 'remove_emoji' ) ) {
            $this->remove_emoji();
        }

        if ( self::enabled( 'remove_dns_prefetch' ) ) {
            $this->filter_dns_prefetch();
        }
    }

    /**
     * Whether a crawl optimization toggle is on in the stored settings.
     *
     * @since 1.0.0
     *
     * @param string $key Toggle key in the `crawl_optimization` group.
     *
     * @return bool True when the stored toggle is on.
     */
    private static function enabled( string $key ): bool {
        return ! empty( Settings::get_raw( 'crawl_optimization', $key, false ) );
    }

    /**
     * Strip the emoji detection script, styles, related filters, and the
     * TinyMCE plugin entry.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function remove_emoji(): void {
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'wp_print_styles', 'print_emoji_styles' );
        remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
        remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
        remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

        add_filter(
            'tiny_mce_plugins',
            static function ( $plugins ) {
                if ( ! is_array( $plugins ) ) {
                    return $plugins;
                }
                return array_values( array_diff( $plugins, array( 'wpemoji' ) ) );
            }
        );

        add_filter( 'emoji_svg_url', '__return_false' );
    }

    /**
     * Strip the dns-prefetch hint to s.w.org from wp_resource_hints output.
     *
     * Runs independently of the emoji removal — sites that keep emoji on but
     * want to drop the prefetch can still toggle this alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function filter_dns_prefetch(): void {
        add_filter(
            'wp_resource_hints',
            static function ( $urls, $relation_type ) {
                if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
                    return $urls;
                }
                return array_values(
                    array_filter(
                        $urls,
                        static function ( $url ) {
                            $href = is_array( $url ) ? ( $url['href'] ?? '' ) : $url;
                            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Names the core emoji CDN host only to remove its dns-prefetch hint; nothing is loaded from it.
                            return false === strpos( (string) $href, 's.w.org' );
                        }
                    )
                );
            },
            10,
            2
        );
    }
}
