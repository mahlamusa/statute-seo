<?php
/**
 * Names the post SEO abilities give the SEO fields of a post.
 *
 * @package StatuteSeo\Abilities\PostSeo
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\PostSeo;

use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Frontend\TwitterCardType;
use StatuteSeo\Meta\RobotsDirectives;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the field names AI agents use (`title`, `description`, ...) to the
 * post meta keys the drawer saves, with each field's JSON Schema and type.
 *
 * The read ability returns every field; the update ability takes the
 * writable ones. The social images are read only: the drawer saves each
 * image with its attachment ID, which an agent has no way to pick.
 *
 * @since 1.0.0
 */
final class PostSeoFieldMap {

    /**
     * Robots directives an agent may set.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const ROBOTS = array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' );

    /**
     * Fields by name: meta key, value type and whether agents may write it.
     *
     * @since 1.0.0
     *
     * @var array<string, array{key: string, type: string, writable: bool}>
     */
    private const FIELDS = array(
        'title'                => array(
            'key'      => '_statute_seo_title',
            'type'     => 'string',
            'writable' => true,
        ),
        'description'          => array(
            'key'      => '_statute_seo_meta_description',
            'type'     => 'string',
            'writable' => true,
        ),
        'focus_keywords'       => array(
            'key'      => '_statute_seo_focus_keywords',
            'type'     => 'list',
            'writable' => true,
        ),
        'pillar_content'       => array(
            'key'      => '_statute_seo_pillar_content',
            'type'     => 'boolean',
            'writable' => true,
        ),
        'canonical_url'        => array(
            'key'      => '_statute_seo_canonical_url',
            'type'     => 'string',
            'writable' => true,
        ),
        'robots'               => array(
            'key'      => RobotsDirectives::META_KEY,
            'type'     => 'list',
            'writable' => true,
        ),
        'schema_type'          => array(
            'key'      => '_statute_seo_schema_type',
            'type'     => 'string',
            'writable' => true,
        ),
        'facebook_title'       => array(
            'key'      => '_statute_seo_facebook_title',
            'type'     => 'string',
            'writable' => true,
        ),
        'facebook_description' => array(
            'key'      => '_statute_seo_facebook_description',
            'type'     => 'string',
            'writable' => true,
        ),
        'facebook_image'       => array(
            'key'      => '_statute_seo_facebook_image',
            'type'     => 'string',
            'writable' => false,
        ),
        'twitter_title'        => array(
            'key'      => '_statute_seo_twitter_title',
            'type'     => 'string',
            'writable' => true,
        ),
        'twitter_description'  => array(
            'key'      => '_statute_seo_twitter_description',
            'type'     => 'string',
            'writable' => true,
        ),
        'twitter_image'        => array(
            'key'      => '_statute_seo_twitter_image',
            'type'     => 'string',
            'writable' => false,
        ),
        'twitter_card_type'    => array(
            'key'      => TwitterCardType::META_KEY,
            'type'     => 'string',
            'writable' => true,
        ),
    );

    /**
     * The fields of a post by name, typed for the output schema.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $meta Values by meta key, as the post SEO fields service reads them.
     *
     * @return array<string, mixed> Values by field name.
     */
    public function to_fields( array $meta ): array {
        $fields = array();
        foreach ( self::FIELDS as $name => $field ) {
            $fields[ $name ] = self::typed( $field['type'], $meta[ $field['key'] ] ?? '' );
        }

        return $fields;
    }

    /**
     * Writable fields by meta key, for the post SEO fields service to save.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $fields Values by field name; unknown and read-only names are dropped.
     *
     * @return array<string, mixed> Values by meta key.
     */
    public function to_meta( array $fields ): array {
        $meta = array();
        foreach ( $fields as $name => $value ) {
            if ( isset( self::FIELDS[ $name ] ) && self::FIELDS[ $name ]['writable'] ) {
                $meta[ self::FIELDS[ $name ]['key'] ] = $value;
            }
        }

        return $meta;
    }

    /**
     * JSON Schema of the fields object.
     *
     * @since 1.0.0
     *
     * @param bool $writable True for the update input: writable fields only, with length limits and descriptions.
     *
     * @return array<string, mixed> Object schema.
     */
    public function schema( bool $writable ): array {
        $properties = array();
        foreach ( self::FIELDS as $name => $field ) {
            if ( $writable && ! $field['writable'] ) {
                continue;
            }
            $properties[ $name ] = $writable ? self::input_property( $name ) : self::output_property( $name, $field['type'] );
        }

        $schema = array(
            'type'                 => 'object',
            'properties'           => $properties,
            'additionalProperties' => false,
        );
        if ( $writable ) {
            $schema['minProperties'] = 1;
        } else {
            $schema['required'] = array_keys( $properties );
        }

        return $schema;
    }

    /**
     * A stored value as its field type.
     *
     * @since 1.0.0
     *
     * @param string $type  `string`, `boolean` or `list`.
     * @param mixed  $value Stored value.
     *
     * @return string|bool|string[] Typed value.
     */
    private static function typed( string $type, $value ) {
        if ( 'boolean' === $type ) {
            return (bool) $value;
        }
        if ( 'list' === $type ) {
            // Focus keywords imported from another SEO plugin may be one comma separated string.
            $list = is_array( $value ) ? $value : explode( ',', is_string( $value ) ? $value : '' );

            return array_values(
                array_filter(
                    array_map( 'trim', array_filter( $list, 'is_string' ) ),
                    static function ( string $item ): bool {
                        return '' !== $item;
                    }
                )
            );
        }

        return is_string( $value ) ? $value : '';
    }

    /**
     * Output schema of one field.
     *
     * @since 1.0.0
     *
     * @param string $name Field name.
     * @param string $type `string`, `boolean` or `list`.
     *
     * @return array<string, mixed> Property schema.
     */
    private static function output_property( string $name, string $type ): array {
        if ( 'list' === $type ) {
            return array(
                'type'  => 'array',
                'items' => array( 'type' => 'string' ),
            );
        }
        if ( 'schema_type' === $name ) {
            return array(
                'type'        => 'string',
                'description' => sprintf(
                    /* translators: %s: comma separated schema types, such as none, Article, FAQ. */
                    __( 'Schema type the post picked; an empty string means the default for the post type. statute-seo/update-post-seo accepts an empty string or one of %s. A type imported from another SEO plugin can be outside that list: leave schema_type out of an update to keep it.', 'statute-seo' ),
                    implode( ', ', array_filter( self::schema_types() ) )
                ),
            );
        }

        return array( 'type' => $type );
    }

    /**
     * Input schema of one writable field.
     *
     * @since 1.0.0
     *
     * @param string $name Field name.
     *
     * @return array<string, mixed> Property schema.
     */
    private static function input_property( string $name ): array {
        switch ( $name ) {
            case 'focus_keywords':
                return array(
                    'type'        => 'array',
                    'items'       => array(
                        'type'      => 'string',
                        'minLength' => 1,
                        'maxLength' => 100,
                    ),
                    'maxItems'    => 5,
                    'description' => __( 'Focus keywords, the first one the main keyword. Up to 5. An empty list removes them.', 'statute-seo' ),
                );
            case 'robots':
                return array(
                    'type'        => 'array',
                    'items'       => array(
                        'type' => 'string',
                        'enum' => self::ROBOTS,
                    ),
                    'uniqueItems' => true,
                    'description' => __( 'Robots directives of the post. The list replaces the saved one; an empty list lets search engines index and follow the post.', 'statute-seo' ),
                );
            case 'pillar_content':
                return array(
                    'type'        => 'boolean',
                    'description' => __( 'Whether the post is pillar (cornerstone) content.', 'statute-seo' ),
                );
            case 'twitter_card_type':
                return array(
                    'type'        => 'string',
                    'enum'        => array_merge( array( '' ), TwitterCardType::POST_TYPES ),
                    'description' => __( 'X (Twitter) card type; an empty string uses the site default.', 'statute-seo' ),
                );
            case 'canonical_url':
                return array(
                    'type'        => 'string',
                    'maxLength'   => 2048,
                    'description' => __( 'Canonical URL; an empty string uses the post URL.', 'statute-seo' ),
                );
            case 'schema_type':
                return array(
                    'type'        => 'string',
                    'enum'        => self::schema_types(),
                    'description' => __( 'Schema type of the post, one of the article types (Article, BlogPosting, NewsArticle, TechArticle) or the other types Statute SEO builds, such as FAQ, HowTo or Recipe; none outputs no article schema, and an empty string uses the default for the post type. Any other value is refused, including a type imported from another SEO plugin that statute-seo/get-post-seo reports, so leave schema_type out to keep such a type. A type is output only while the Rich Snippet module is on.', 'statute-seo' ),
                );
            case 'description':
            case 'facebook_description':
            case 'twitter_description':
                return array(
                    'type'        => 'string',
                    'maxLength'   => 1000,
                    'description' => __( 'Text; an empty string falls back to the template or the meta description.', 'statute-seo' ),
                );
            default:
                return array(
                    'type'        => 'string',
                    'maxLength'   => 300,
                    'description' => __( 'Text; an empty string falls back to the title template.', 'statute-seo' ),
                );
        }
    }

    /**
     * Schema types the update input accepts.
     *
     * An empty string for the post type default, none for no article schema,
     * and the article and complex types the schema output builds.
     *
     * @since 1.0.0
     *
     * @return string[] Schema types.
     */
    private static function schema_types(): array {
        return array_merge( array( '', 'none' ), RichSnippet::article_types(), RichSnippet::complex_types() );
    }
}
