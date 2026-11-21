<?php
/**
 * What an AI image is about.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Frontend\ProtectedPost;
use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the `context` an AI image request sends to Statute Cloud.
 *
 * The browser sends what only the editor knows: the live title, the focus
 * keyword and introduction the article wizard has, or the heading and text
 * of a section. The site adds the rest from the saved post, so the browser
 * does not have to send article text: the title (not for an auto-draft), the
 * first focus keyword, the excerpt (the post excerpt or the start of the
 * content; not for a section image), the post type and, for a WooCommerce
 * product, its name, categories and short description. A value from the
 * browser wins over the saved one.
 *
 * A password protected post sends no body text: the excerpt, the section
 * heading and text and the product short description are left out, even
 * when the browser sent them, so the image is drawn from the title, focus
 * keyword, post type and product name and categories only.
 *
 * Every field is cleaned the way Statute Cloud reads it (tags stripped,
 * whitespace collapsed, cut to its limit, the excerpt to 120 words and the
 * section text to 150), and the whole context is kept within the 2,000
 * characters Statute Cloud accepts: the excerpt is shortened first, then
 * the section text, the product description and the product categories.
 * Empty fields are left out.
 *
 * @since 1.0.0
 */
class ImageContextBuilder {

    /**
     * Most characters of all context fields together.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CHARS = 2000;

    /**
     * Most characters of each text field the browser may send.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    public const CLIENT_FIELDS = array(
        'title'           => 255,
        'focus_keyword'   => 120,
        'excerpt'         => 3000,
        'section_heading' => 255,
        'section_text'    => 3000,
    );

    /**
     * Most words kept of the fields Statute Cloud cuts by words.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private const WORDS = array(
        'excerpt'      => 120,
        'section_text' => 150,
    );

    /**
     * Most characters of a product name.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PRODUCT_NAME_MAX = 200;

    /**
     * Most characters of a product short description.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PRODUCT_DESCRIPTION_MAX = 600;

    /**
     * Most product categories, and the most characters of each.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private const PRODUCT_CATEGORIES = array( 10, 100 );

    /**
     * Product facts reader.
     *
     * @since 1.0.0
     *
     * @var ProductContext
     */
    private ProductContext $products;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ProductContext $products Product facts reader.
     */
    public function __construct( ProductContext $products ) {
        $this->products = $products;
    }

    /**
     * Build the context.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $client  Fields the browser sent: title, focus_keyword, excerpt, section_heading and section_text.
     * @param int                  $post_id Post the image is for, which the user may edit; 0 for none.
     *
     * @return array<string, mixed> Context with only the fields that are set; `product` holds `name`, `categories` and `short_description`.
     */
    public function build( array $client, int $post_id ): array {
        $context = array();
        foreach ( self::CLIENT_FIELDS as $key => $max ) {
            $context[ $key ] = $this->field( $key, $client[ $key ] ?? '', $max );
        }

        $post = $post_id > 0 ? get_post( $post_id ) : null;
        if ( $post ) {
            $has_password = ProtectedPost::is_protected( $post );
            if ( $has_password ) {
                // Body text the browser sent stays on the site too.
                $context['excerpt']         = '';
                $context['section_heading'] = '';
                $context['section_text']    = '';
            }
            $saved = array(
                'title'         => 'auto-draft' === $post->post_status ? '' : $post->post_title,
                'focus_keyword' => $this->focus_keyword( $post_id ),
                // A section image is about its section, not the whole article.
                'excerpt'       => '' !== $context['section_heading'] ? '' : $this->excerpt( ProtectedPost::excerpt( $post ), ProtectedPost::content( $post ) ),
            );
            foreach ( $saved as $key => $value ) {
                if ( '' === $context[ $key ] ) {
                    $context[ $key ] = $this->field( $key, $value, self::CLIENT_FIELDS[ $key ] );
                }
            }
            $context['post_type'] = $this->post_type( (string) $post->post_type );
            $context['product']   = 'product' === $context['post_type'] ? $this->product( $post_id, $has_password ) : array();
        }

        return $this->fit( array_filter( $context ) );
    }

    /**
     * The number of characters Statute Cloud counts for a context.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $context Context from {@see self::build()}.
     *
     * @return int Characters of every field together, the categories joined with commas.
     */
    public static function length( array $context ): int {
        $product = $context['product'] ?? array();
        $parts   = array_merge(
            array_diff_key( $context, array( 'product' => true ) ),
            array(
                $product['name'] ?? '',
                implode( ', ', $product['categories'] ?? array() ),
                $product['short_description'] ?? '',
            )
        );

        return mb_strlen( implode( '', $parts ) );
    }

    /**
     * Shorten the context to the most characters Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $context Context.
     *
     * @return array<string, mixed> The context, within {@see self::MAX_CHARS}.
     */
    private function fit( array $context ): array {
        foreach ( array( 'excerpt', 'section_text' ) as $key ) {
            $context = $this->shorten( $context, $key );
        }
        if ( isset( $context['product'] ) ) {
            $product = $context['product'];
            $over    = self::length( $context ) - self::MAX_CHARS;
            if ( $over > 0 && isset( $product['short_description'] ) ) {
                $product['short_description'] = Sanitizer::truncate_words( $product['short_description'], max( 0, mb_strlen( $product['short_description'] ) - $over ) );
            }
            while ( ! empty( $product['categories'] ) && self::length( array( 'product' => $product ) + $context ) > self::MAX_CHARS ) {
                array_pop( $product['categories'] );
            }
            $context['product'] = array_filter( $product );
        }

        return array_filter( $context );
    }

    /**
     * Shorten one text field by what the context is over, at a word.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $context Context.
     * @param string               $key     Field to shorten.
     *
     * @return array<string, mixed> The context.
     */
    private function shorten( array $context, string $key ): array {
        $over = self::length( $context ) - self::MAX_CHARS;
        if ( $over > 0 && isset( $context[ $key ] ) ) {
            $context[ $key ] = Sanitizer::truncate_words( $context[ $key ], max( 0, mb_strlen( $context[ $key ] ) - $over ) );
        }

        return $context;
    }

    /**
     * A text field as Statute Cloud reads it.
     *
     * @since 1.0.0
     *
     * @param string $key   Field name.
     * @param mixed  $value Raw value.
     * @param int    $max   Most characters.
     *
     * @return string Plain text on one line.
     */
    private function field( string $key, $value, int $max ): string {
        $text = $this->text( $value, $max );
        if ( isset( self::WORDS[ $key ] ) && '' !== $text ) {
            $text = implode( ' ', array_slice( explode( ' ', $text ), 0, self::WORDS[ $key ] ) );
        }

        return $text;
    }

    /**
     * Plain text on one line, cut to a length.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     * @param int   $max   Most characters.
     *
     * @return string Text.
     */
    private function text( $value, int $max ): string {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $value ) ) );

        return Sanitizer::truncate_words( $text, $max );
    }

    /**
     * The first focus keyword of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Keyword, or an empty string.
     */
    private function focus_keyword( int $post_id ): string {
        $keywords = get_post_meta( $post_id, '_statute_seo_focus_keywords', true );
        $keywords = is_array( $keywords ) ? array_values( array_filter( $keywords, 'is_string' ) ) : array();

        return $keywords[0] ?? '';
    }

    /**
     * The excerpt of a post, or the start of its content.
     *
     * @since 1.0.0
     *
     * @param string $excerpt Post excerpt.
     * @param string $content Post content.
     *
     * @return string Text; cut by {@see self::field()}.
     */
    private function excerpt( string $excerpt, string $content ): string {
        if ( '' !== trim( $excerpt ) ) {
            return $excerpt;
        }

        return mb_substr( strip_shortcodes( $content ), 0, self::CLIENT_FIELDS['excerpt'] * 4 );
    }

    /**
     * A post type in the shape Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type.
     *
     * @return string Post type, or an empty string.
     */
    private function post_type( string $post_type ): string {
        return 1 === preg_match( '/^[a-z0-9_-]{1,40}$/', $post_type ) ? $post_type : '';
    }

    /**
     * The product fields of a WooCommerce product.
     *
     * @since 1.0.0
     *
     * @param int  $post_id      Product ID.
     * @param bool $has_password Whether the product is password protected, which leaves out its short description.
     *
     * @return array<string, mixed> `name`, `categories` and `short_description` that are set; empty when it is not a product.
     */
    private function product( int $post_id, bool $has_password ): array {
        $facts = $this->products->for_product( $post_id );
        if ( null === $facts ) {
            return array();
        }

        $categories = array();
        foreach ( explode( ',', $facts['categories'] ) as $name ) {
            $name = $this->text( $name, self::PRODUCT_CATEGORIES[1] );
            if ( '' !== $name ) {
                $categories[] = $name;
            }
        }

        return array_filter(
            array(
                'name'              => $this->text( $facts['product_name'], self::PRODUCT_NAME_MAX ),
                'categories'        => array_slice( $categories, 0, self::PRODUCT_CATEGORIES[0] ),
                'short_description' => $has_password ? '' : $this->text( $facts['short_description'], self::PRODUCT_DESCRIPTION_MAX ),
            )
        );
    }
}
