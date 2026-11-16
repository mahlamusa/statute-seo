<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Modify links in post content: add nofollow to external links, open external links in new window.
 */
class LinkModifier {

    /**
     * Register WordPress hooks.
     *
     * @return void
     */
    public function register_hooks() {
        add_filter( 'the_content', array( $this, 'modify_links' ), 20 );
    }

    /**
     * Modify anchor tags in content based on settings.
     *
     * @param string $content Post content.
     * @return string Modified content.
     */
    public function modify_links( $content ) {
        if ( '' === $content ) {
            return $content;
        }

        $nofollow_external = (bool) Settings::get( 'general', 'nofollow_external_links', false );
        $nofollow_images   = (bool) Settings::get( 'general', 'nofollow_image_links', false );
        $new_window        = (bool) Settings::get( 'general', 'new_window_external_links', false );

        if ( ! $nofollow_external && ! $nofollow_images && ! $new_window ) {
            return $content;
        }

        $site_host = wp_parse_url( home_url(), PHP_URL_HOST );

        return preg_replace_callback(
            '/<a\s[^>]*href\s*=\s*["\'][^"\']*["\'][^>]*>/i',
            function ( $matches ) use ( $nofollow_external, $nofollow_images, $new_window, $site_host ) {
                return $this->process_link( $matches[0], $nofollow_external, $nofollow_images, $new_window, $site_host );
            },
            $content
        );
    }

    /**
     * Process a single anchor tag.
     *
     * @param string $tag            Full anchor tag.
     * @param bool   $nofollow_ext   Whether to nofollow external links.
     * @param bool   $nofollow_img   Whether to nofollow image links.
     * @param bool   $new_window     Whether to open external links in new window.
     * @param string $site_host      Site hostname.
     * @return string Modified anchor tag.
     */
    private function process_link( $tag, $nofollow_ext, $nofollow_img, $new_window, $site_host ) {
        // Extract href.
        if ( ! preg_match( '/href\s*=\s*["\']([^"\']*)["\']/', $tag, $href_match ) ) {
            return $tag;
        }

        $href = $href_match[1];

        // Skip anchors, mailto, tel, javascript, and relative URLs.
        if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript):/i', $href ) ) {
            return $tag;
        }

        $link_host   = wp_parse_url( $href, PHP_URL_HOST );
        $is_external = $link_host && strtolower( $link_host ) !== strtolower( $site_host );

        // Check if this is an image link (contains <img> would be checked at the <a> level).
        $is_image_link = $nofollow_img && preg_match( '/\.(jpe?g|png|gif|webp|svg|bmp|ico)(\?|$)/i', $href );

        $add_nofollow   = false;
        $add_new_window = false;

        if ( $is_external && $nofollow_ext ) {
            $add_nofollow = true;
        }

        if ( $is_image_link ) {
            $add_nofollow = true;
        }

        if ( $is_external && $new_window ) {
            $add_new_window = true;
        }

        if ( ! $add_nofollow && ! $add_new_window ) {
            return $tag;
        }

        // Get existing rel attribute.
        $existing_rel = '';
        if ( preg_match( '/\brel\s*=\s*["\']([^"\']*)["\']/', $tag, $rel_match ) ) {
            $existing_rel = $rel_match[1];
        }

        $rel_values = array_filter( explode( ' ', $existing_rel ) );

        if ( $add_nofollow && ! in_array( 'nofollow', $rel_values, true ) ) {
            $rel_values[] = 'nofollow';
        }

        if ( $add_new_window && ! in_array( 'noopener', $rel_values, true ) ) {
            $rel_values[] = 'noopener';
        }

        // Update or add rel attribute.
        $new_rel = implode( ' ', array_unique( $rel_values ) );
        if ( '' !== $existing_rel ) {
            $tag = preg_replace( '/\brel\s*=\s*["\'][^"\']*["\']/', 'rel="' . esc_attr( $new_rel ) . '"', $tag );
        } elseif ( $new_rel ) {
            $tag = preg_replace( '/(<a\s)/', '$1rel="' . esc_attr( $new_rel ) . '" ', $tag );
        }

        // Add target="_blank" if needed.
        if ( $add_new_window ) {
            if ( ! preg_match( '/\btarget\s*=/', $tag ) ) {
                $tag = preg_replace( '/(<a\s)/', '$1target="_blank" ', $tag );
            }
        }

        return $tag;
    }
}
