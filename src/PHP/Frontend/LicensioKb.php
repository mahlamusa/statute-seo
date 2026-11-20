<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Meta\PrimaryTerm;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Settings;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Licensio Knowledge Base SEO integration.
 *
 * Holds the detection helpers the core output classes call for knowledge base
 * articles, categories, tags, the article archive and the search results page.
 *
 * @since 1.0.0
 */
class LicensioKb {

    /**
     * The knowledge base article post type.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const POST_TYPE = 'licensio_article';

    /**
     * The hierarchical knowledge base category taxonomy.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TAXONOMY_CATEGORY = 'licensio_category';

    /**
     * The knowledge base tag taxonomy.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TAXONOMY_TAG = 'licensio_tag';

    /**
     * Term meta key holding the attachment ID of a category image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CATEGORY_IMAGE_META_KEY = 'licensio_image_id';

    /**
     * Cached module enabled state.
     *
     * @since 1.0.0
     *
     * @var bool|null
     */
    private static $enabled = null;

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        ( new LicensioKbBreadcrumbs() )->register_hooks();
        ( new LicensioKbFaqSchema( new LicensioKbFaqReader() ) )->register_hooks();
    }

    /**
     * Check if the Licensio KB module is enabled and Licensio KB is active.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_module_enabled(): bool {
        if ( null === self::$enabled ) {
            self::$enabled = ModuleRegistry::is_enabled( 'licensio-kb' ) && function_exists( 'licensio_kb' );
        }
        return self::$enabled;
    }

    /**
     * Check if the module is on and its schema setting allows knowledge base schema.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_schema_enabled(): bool {
        return self::is_module_enabled() && (bool) Settings::get( 'licensio_kb', 'enable_schema', true );
    }

    /**
     * Get the schema type of a knowledge base article.
     *
     * A schema type picked on the post through the Rich Snippet module wins.
     * Otherwise the article takes the module's default article type.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Schema type, such as TechArticle, or `none` when the post turns schema off.
     */
    public static function get_article_schema_type( $post_id ): string {
        $type = RichSnippet::is_module_enabled() ? get_post_meta( (int) $post_id, '_statute_seo_schema_type', true ) : '';
        if ( is_string( $type ) && '' !== $type ) {
            return $type;
        }

        return (string) Settings::get( 'licensio_kb', 'default_article_type', 'TechArticle' );
    }

    /**
     * Check if a post is a knowledge base article.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool
     */
    public static function is_kb_article( $post_id ): bool {
        return self::is_module_enabled() && self::POST_TYPE === get_post_type( $post_id );
    }

    /**
     * Check if the current page is a knowledge base category or tag archive.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_kb_taxonomy(): bool {
        return self::is_module_enabled() && is_tax( array( self::TAXONOMY_CATEGORY, self::TAXONOMY_TAG ) );
    }

    /**
     * Check if the current page is the knowledge base article archive.
     *
     * A knowledge base search also queries the article post type, so WordPress
     * flags it as the post type archive too. Search pages are left to
     * {@see self::is_kb_search()}.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_kb_archive(): bool {
        return self::is_module_enabled() && is_post_type_archive( self::POST_TYPE ) && ! is_search();
    }

    /**
     * Check if the current page shows knowledge base search results.
     *
     * Licensio KB serves its results on the core search page, with the
     * `post_type` query var set to the article post type (as a string or in an
     * array), and ranks that main query itself.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_kb_search(): bool {
        if ( ! self::is_module_enabled() || ! is_search() ) {
            return false;
        }

        $post_type = get_query_var( 'post_type' );

        return is_array( $post_type )
            ? in_array( self::POST_TYPE, $post_type, true )
            : self::POST_TYPE === $post_type;
    }

    /**
     * Get the primary knowledge base category of an article.
     *
     * The primary `licensio_category` chosen through Statute SEO's primary
     * term meta wins while it is still assigned to the article. Otherwise the
     * deepest assigned `licensio_category` term wins, counting depth as the
     * number of ancestors. When two or more assigned terms are equally deep,
     * the one with the lowest term ID wins, so the result is stable however
     * the terms are ordered.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article post ID.
     *
     * @return WP_Term|null The primary category, or null when the article has none.
     */
    public static function get_primary_category( $post_id ) {
        $terms = get_the_terms( (int) $post_id, self::TAXONOMY_CATEGORY );
        if ( ! is_array( $terms ) || empty( $terms ) ) {
            return null;
        }

        $primary = PrimaryTerm::find( $terms, (int) $post_id, self::TAXONOMY_CATEGORY );
        if ( null !== $primary ) {
            return $primary;
        }

        $primary_depth = -1;
        foreach ( $terms as $term ) {
            if ( ! $term instanceof WP_Term ) {
                continue;
            }

            $depth = count( get_ancestors( $term->term_id, self::TAXONOMY_CATEGORY, 'taxonomy' ) );
            if ( $depth > $primary_depth || ( $depth === $primary_depth && $term->term_id < $primary->term_id ) ) {
                $primary       = $term;
                $primary_depth = $depth;
            }
        }

        return $primary;
    }

    /**
     * Get the image URL of a knowledge base category.
     *
     * @since 1.0.0
     *
     * @param WP_Term|int $term Category term or term ID.
     *
     * @return string The full size image URL, or an empty string when the category has no image.
     */
    public static function get_category_image( $term ): string {
        $term_id = $term instanceof WP_Term ? $term->term_id : (int) $term;
        if ( $term_id <= 0 ) {
            return '';
        }

        $attachment_id = absint( get_term_meta( $term_id, self::CATEGORY_IMAGE_META_KEY, true ) );
        if ( 0 === $attachment_id ) {
            return '';
        }

        $url = wp_get_attachment_url( $attachment_id );

        return is_string( $url ) ? $url : '';
    }
}
