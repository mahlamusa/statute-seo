<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Audit\ImageAltAttribute;
use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Image SEO module: automatically adds missing alt and title attributes
 * to images in post content for better accessibility and SEO.
 */
class ImageSeo {

    /**
     * Lazy-load attributes to check for image URLs (in priority order).
     */
    private const LAZY_ATTRS = array(
        'data-src',
        'data-layzr',
        'data-ct-lazy',
        'nitro-lazy-srcset',
    );

    /**
     * Placeholder format for temporarily replacing script/style blocks.
     */
    private const BLOCK_PLACEHOLDER = '__STATUTE_SEO_BLOCK_%d__';

    /**
     * Cached settings for the current request.
     *
     * @var array|null
     */
    private $settings;

    /**
     * Cached post data for variable replacement.
     *
     * @var array<int, array{title: string, category: string}>
     */
    private $post_data_cache = array();

    /**
     * Register WordPress hooks.
     */
    public function register_hooks(): void {
        // Priority 11 runs after WordPress's autoembed (priority 10).
        add_filter( 'the_content', array( $this, 'filter_content' ), 11 );
        add_filter( 'post_thumbnail_html', array( $this, 'filter_thumbnail' ), 11, 2 );

        if ( class_exists( 'WooCommerce' ) ) {
            add_filter( 'woocommerce_single_product_image_thumbnail_html', array( $this, 'filter_woocommerce_image' ), 11 );
        }
    }

    /**
     * Process the_content filter.
     *
     * @param string $content Post content HTML.
     *
     * @return string
     */
    public function filter_content( string $content ): string {
        $post_id = get_the_ID();
        return $post_id ? $this->process_html( $content, (int) $post_id ) : $content;
    }

    /**
     * Process post_thumbnail_html filter.
     *
     * @param string $html    Thumbnail HTML.
     * @param int    $post_id Post ID.
     *
     * @return string
     */
    public function filter_thumbnail( string $html, int $post_id ): string {
        return $post_id ? $this->add_missing_attributes( $html, $post_id ) : $html;
    }

    /**
     * Process woocommerce_single_product_image_thumbnail_html filter.
     *
     * @param string $html WooCommerce product image HTML.
     *
     * @return string
     */
    public function filter_woocommerce_image( string $html ): string {
        $post_id = get_the_ID();
        return $post_id ? $this->add_missing_attributes( $html, (int) $post_id ) : $html;
    }

    /**
     * Process all <img> tags in HTML, excluding those inside script/style blocks.
     *
     * Uses placeholder replacement to safely skip script/style content,
     * then restores it unchanged after processing images.
     *
     * @param string $content HTML content to scan.
     * @param int    $post_id Post ID providing context for variable replacement.
     *
     * @return string
     */
    private function process_html( string $content, int $post_id ): string {
        if ( '' === $content ) {
            return $content;
        }

        $blocks   = array();
        $block_id = 0;

        // Replace script/style blocks with placeholders to avoid processing images inside them.
        $prepared = preg_replace_callback(
            '/<(script|style)[^>]*>.*?<\/\1>/is',
            function ( $matches ) use ( &$blocks, &$block_id ) {
                $blocks[ $block_id ] = $matches[0];
                return sprintf( self::BLOCK_PLACEHOLDER, $block_id++ );
            },
            $content
        );

        if ( null === $prepared ) {
            return $content;
        }

        // Process images in the remaining content.
        $processed = preg_replace_callback(
            '/<img\s+([^>]*)\/?>/iU',
            function ( $matches ) use ( $post_id ) {
                return $this->add_missing_attributes( $matches[0], $post_id );
            },
            $prepared
        );

        if ( null === $processed ) {
            return $content;
        }

        // Restore script/style blocks.
        foreach ( $blocks as $id => $block ) {
            $processed = str_replace( sprintf( self::BLOCK_PLACEHOLDER, $id ), $block, $processed );
        }

        return $processed;
    }

    /**
     * Add missing alt and/or title attributes to a single <img> tag.
     *
     * The block editor saves alt="" when no alt text was written, so an empty
     * alt counts as missing and is filled in. An image explicitly marked
     * decorative (an empty alt with role="presentation", role="none" or
     * aria-hidden="true") keeps its empty alt. Title attributes are added
     * only when absent.
     *
     * @since 1.0.0
     *
     * @param string $html    The <img> tag HTML.
     * @param int    $post_id Post ID providing context for variable replacement.
     *
     * @return string
     */
    private function add_missing_attributes( string $html, int $post_id ): string {
        $settings = $this->get_settings();

        if ( ! $settings['add_alt'] && ! $settings['add_title'] ) {
            return $html;
        }

        $post_data = $this->get_post_data( $post_id );
        $filename  = $this->extract_filename( $html );

        if ( $settings['add_alt'] && ImageAltAttribute::is_missing( $html ) ) {
            $value = $this->replace_variables( $settings['alt_format'], $post_data, $filename );
            $html  = $this->inject_attribute( $this->remove_attribute( $html, 'alt' ), 'alt', $value );
        }

        if ( $settings['add_title'] && ! $this->has_attribute( $html, 'title' ) ) {
            $value = $this->replace_variables( $settings['title_format'], $post_data, $filename );
            $html  = $this->inject_attribute( $html, 'title', $value );
        }

        return $html;
    }

    /**
     * Check if an attribute exists on an <img> tag.
     *
     * @param string $html The <img> tag HTML.
     * @param string $attr Attribute name to look for.
     *
     * @return bool
     */
    private function has_attribute( string $html, string $attr ): bool {
        return (bool) preg_match( '/\s' . preg_quote( $attr, '/' ) . '\s*=\s*["\'][^"\']*["\']/', $html );
    }

    /**
     * Remove an attribute from an <img> tag.
     *
     * @since 1.0.0
     *
     * @param string $html The <img> tag HTML.
     * @param string $attr Attribute name to remove.
     *
     * @return string The tag without the attribute.
     */
    private function remove_attribute( string $html, string $attr ): string {
        return preg_replace( '/\s' . preg_quote( $attr, '/' ) . '\s*=\s*(["\'])[^"\']*\1/i', '', $html, 1 ) ?? $html;
    }

    /**
     * Inject an attribute into an <img> tag.
     *
     * The attribute goes in through a callback, not a replacement string, so
     * a $0 or a backslash in the value, such as from a post title, is kept as
     * text instead of being read as a back-reference.
     *
     * @since 1.0.0
     *
     * @param string $img_tag   The <img> tag HTML.
     * @param string $attr_name Attribute to inject (e.g. `alt`).
     * @param string $value     Raw attribute value; escaped before injection.
     *
     * @return string The tag with the attribute added.
     */
    private function inject_attribute( string $img_tag, string $attr_name, string $value ): string {
        $attribute = $attr_name . '="' . esc_attr( $value ) . '" ';
        return preg_replace_callback(
            '/<img\s/i',
            static function ( array $matches ) use ( $attribute ): string {
                return $matches[0] . $attribute;
            },
            $img_tag,
            1
        ) ?? $img_tag;
    }

    /**
     * Get cached settings for image SEO.
     *
     * @return array{add_alt: bool, alt_format: string, add_title: bool, title_format: string}
     */
    private function get_settings(): array {
        if ( null === $this->settings ) {
            $this->settings = array(
                'add_alt'      => (bool) Settings::get( 'image_seo', 'add_alt', true ),
                'alt_format'   => (string) Settings::get( 'image_seo', 'alt_format', '%title%' ),
                'add_title'    => (bool) Settings::get( 'image_seo', 'add_title', false ),
                'title_format' => (string) Settings::get( 'image_seo', 'title_format', '%title%' ),
            );
        }
        return $this->settings;
    }

    /**
     * Get cached post data for variable replacement.
     *
     * @param int $post_id Post ID.
     *
     * @return array{title: string, category: string, sitename: string}
     */
    private function get_post_data( int $post_id ): array {
        if ( ! isset( $this->post_data_cache[ $post_id ] ) ) {
            $this->post_data_cache[ $post_id ] = array(
                'title'    => get_the_title( $post_id ),
                'category' => $this->get_first_category( $post_id ),
                'sitename' => get_bloginfo( 'name' ),
            );
        }
        return $this->post_data_cache[ $post_id ];
    }

    /**
     * Replace %variables% in format strings.
     *
     * @param string $format    Format string with %title%/%filename%/%category%/%sitename% placeholders.
     * @param array  $post_data Post context as returned by {@see get_post_data()}.
     * @param string $filename  Image filename (without path or extension).
     *
     * @return string
     */
    private function replace_variables( string $format, array $post_data, string $filename ): string {
        $replacements = array(
            '%title%'    => $post_data['title'],
            '%filename%' => $filename,
            '%category%' => $post_data['category'],
            '%sitename%' => $post_data['sitename'],
        );

        return str_replace( array_keys( $replacements ), array_values( $replacements ), $format );
    }

    /**
     * Extract the image filename (without extension) from an <img> tag.
     *
     * Checks lazy-load attributes first, then falls back to src.
     *
     * @param string $img_tag The <img> tag HTML.
     *
     * @return string Readable filename, or empty string when none found.
     */
    private function extract_filename( string $img_tag ): string {
        foreach ( self::LAZY_ATTRS as $attr ) {
            if ( preg_match( '/' . preg_quote( $attr, '/' ) . '\s*=\s*["\']([^"\']+)["\']/', $img_tag, $m ) ) {
                $url = $m[1];
                // nitro-lazy-srcset may contain a srcset list; take the first URL.
                if ( 'nitro-lazy-srcset' === $attr ) {
                    $parts = preg_split( '/[\s,]+/', trim( $url ) );
                    $url   = $parts[0] ?? '';
                }
                $name = $this->filename_from_url( $url );
                if ( '' !== $name ) {
                    return $name;
                }
            }
        }

        // Fall back to src.
        if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/', $img_tag, $m ) ) {
            return $this->filename_from_url( $m[1] );
        }

        return '';
    }

    /**
     * Extract filename without path or extension from a URL.
     *
     * Converts hyphens/underscores to spaces for readable alt text.
     *
     * @param string $url Image URL or path.
     *
     * @return string
     */
    private function filename_from_url( string $url ): string {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( ! $path ) {
            $path = $url;
        }
        $basename = basename( $path );
        $no_ext   = preg_replace( '/\.[^.]+$/', '', $basename );
        $readable = str_replace( array( '-', '_' ), ' ', (string) $no_ext );
        return trim( $readable );
    }

    /**
     * Get the name of the first category assigned to a post.
     *
     * @param int $post_id Post ID.
     *
     * @return string
     */
    private function get_first_category( int $post_id ): string {
        $categories = get_the_category( $post_id );
        if ( ! empty( $categories ) && isset( $categories[0]->name ) ) {
            return $categories[0]->name;
        }
        return '';
    }
}
