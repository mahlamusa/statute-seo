<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Utils\ArchiveCanonical;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;
use WP_Query;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Licensio Knowledge Base collection pages.
 *
 * Builds the canonical URL and the CollectionPage structured data of the
 * knowledge base category and tag archives and the knowledge base article
 * archive.
 *
 * @since 1.0.0
 */
class LicensioKbCollection {

    /**
     * Get the canonical URL of the knowledge base article archive.
     *
     * The archive lists the top-level categories on every page, so page 2 and
     * later point at page 1.
     *
     * @since 1.0.0
     *
     * @return string Archive URL, or an empty string when the post type has no archive.
     */
    public static function archive_url(): string {
        $url = get_post_type_archive_link( LicensioKb::POST_TYPE );

        return is_string( $url ) ? $url : '';
    }

    /**
     * Get the CollectionPage entity of the current knowledge base collection page.
     *
     * @since 1.0.0
     *
     * @return array CollectionPage entity, or an empty array on any other page.
     */
    public static function get_schema(): array {
        if ( LicensioKb::is_kb_taxonomy() ) {
            $term = get_queried_object();

            return $term instanceof WP_Term ? self::get_term_schema( $term ) : array();
        }

        if ( LicensioKb::is_kb_archive() ) {
            return self::get_archive_schema();
        }

        return array();
    }

    /**
     * Build the CollectionPage of a knowledge base category or tag archive.
     *
     * The name and description come from the term's SEO title and meta
     * description, falling back to the term name and description. hasPart
     * lists the articles shown on the current page.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Category or tag term.
     *
     * @return array CollectionPage entity, or an empty array when the term has no URL.
     */
    private static function get_term_schema( WP_Term $term ): array {
        $url = ArchiveCanonical::term( $term );
        if ( '' === $url ) {
            return array();
        }

        $name = get_term_meta( $term->term_id, '_statute_seo_title', true );
        $name = is_string( $name ) && '' !== $name ? TitleTemplate::resolve_title_template( $name, $term ) : $term->name;

        $description = get_term_meta( $term->term_id, '_statute_seo_meta_description', true );
        $description = is_string( $description ) && '' !== $description
            ? TitleTemplate::resolve_description_template( $description, $term )
            : wp_strip_all_tags( $term->description );

        $schema = self::collection_page( $url, $name, $description, self::get_article_parts() );

        if ( LicensioKb::TAXONOMY_CATEGORY === $term->taxonomy ) {
            $image = LicensioKb::get_category_image( $term );
            if ( '' !== $image ) {
                $schema['image'] = array(
                    '@type' => 'ImageObject',
                    'url'   => $image,
                );
            }
        }

        return $schema;
    }

    /**
     * Build the CollectionPage of the knowledge base article archive.
     *
     * Its parts are the top-level categories the archive shows, keeping
     * parents whose articles all sit in subcategories.
     *
     * @since 1.0.0
     *
     * @return array CollectionPage entity, or an empty array when the post type has no archive.
     */
    private static function get_archive_schema(): array {
        $url = self::archive_url();
        if ( '' === $url ) {
            return array();
        }

        $terms = get_terms(
            array(
                'taxonomy'   => LicensioKb::TAXONOMY_CATEGORY,
                'parent'     => 0,
                'hide_empty' => true,
            )
        );

        $parts = array();
        foreach ( is_array( $terms ) ? $terms : array() as $term ) {
            $link = $term instanceof WP_Term ? get_term_link( $term ) : '';
            if ( ! is_string( $link ) || '' === $link ) {
                continue;
            }

            $parts[] = array(
                '@type' => 'CollectionPage',
                '@id'   => $link . '#webpage',
                'name'  => SchemaOutput::plain_text( $term->name ),
                'url'   => $link,
            );
        }

        return self::collection_page( $url, (string) post_type_archive_title( '', false ), wp_strip_all_tags( get_the_post_type_description() ), $parts );
    }

    /**
     * Reference the articles of the main query as parts of the collection.
     *
     * Reads the posts the main query already loaded, so classic and block
     * themes describe the same articles without a second query. Each
     * reference carries the @id and @type of the article's own entity, and
     * articles whose schema type is not an article type are left out since
     * they have no article entity.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, string>> Article references.
     */
    private static function get_article_parts(): array {
        global $wp_query;

        if ( ! $wp_query instanceof WP_Query || empty( $wp_query->posts ) ) {
            return array();
        }

        $parts = array();
        foreach ( $wp_query->posts as $post ) {
            if ( ! $post instanceof WP_Post || LicensioKb::POST_TYPE !== $post->post_type ) {
                continue;
            }

            $type = self::get_article_type( $post->ID );
            if ( ! RichSnippet::is_article_type( $type ) ) {
                continue;
            }

            $parts[] = array(
                '@type'    => $type,
                '@id'      => SchemaOutput::get_article_id( $post->ID ),
                'headline' => SchemaOutput::plain_text( get_the_title( $post ) ),
                'url'      => SchemaOutput::get_post_canonical( $post->ID ),
            );
        }

        return $parts;
    }

    /**
     * Get the schema type of a knowledge base article's own entity.
     *
     * A schema type picked on the post through the Rich Snippet module wins.
     * Otherwise the article takes the module's default article type, the same
     * rule the article page applies.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article post ID.
     *
     * @return string Schema type, such as TechArticle, or `none` when the post turns schema off.
     */
    private static function get_article_type( int $post_id ): string {
        $type = RichSnippet::is_module_enabled() ? get_post_meta( $post_id, '_statute_seo_schema_type', true ) : '';
        if ( is_string( $type ) && '' !== $type ) {
            return $type;
        }

        return (string) Settings::get( 'licensio_kb', 'default_article_type', 'TechArticle' );
    }

    /**
     * Assemble a CollectionPage entity.
     *
     * @since 1.0.0
     *
     * @param string $url         Canonical URL of the current page.
     * @param string $name        Page name.
     * @param string $description Page description; left out when empty.
     * @param array  $parts       Entities the collection contains; left out when empty.
     *
     * @return array CollectionPage entity.
     */
    private static function collection_page( string $url, string $name, string $description, array $parts ): array {
        $schema = array(
            '@type'    => 'CollectionPage',
            '@id'      => $url . '#webpage',
            'url'      => $url,
            'name'     => SchemaOutput::plain_text( $name ),
            'isPartOf' => array(
                '@id' => home_url( '/#website' ),
            ),
        );

        if ( '' !== $description ) {
            $schema['description'] = SchemaOutput::plain_text( $description );
        }

        if ( ! empty( $parts ) ) {
            $schema['hasPart'] = $parts;
        }

        return $schema;
    }
}
