<?php
namespace StatuteSeo\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Registration and sanitization for SEO post, term, and user meta keys.
 *
 * @since 1.0.0
 */
class MetaFields {

    /**
     * Priority of the term meta registration on `init`.
     *
     * Last, so every taxonomy other plugins register on `init` exists.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TERM_META_PRIORITY = PHP_INT_MAX;

    /**
     * Register the SEO post and user meta keys, and hook the term meta keys.
     *
     * Runs on plugins_loaded, before translations may load, so it must not
     * read the merged settings: they build the translated settings schema.
     * Term meta waits for the end of `init`, because plugins register their
     * taxonomies on `init`, after plugins_loaded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function register(): void {
        $sanitizers        = self::sanitizers();
        $string_sanitize   = $sanitizers['string'];
        $textarea_sanitize = $sanitizers['textarea'];
        $url_sanitize      = $sanitizers['url'];
        $array_sanitize    = $sanitizers['array'];
        $bool_sanitize     = $sanitizers['bool'];

        $post_meta_keys = array(
            '_statute_seo_title'                => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_meta_description'     => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_focus_keywords'       => array(
                'type'     => 'array',
                'sanitize' => array( __CLASS__, 'sanitize_keywords' ),
                'auth'     => 'edit_post',
            ),
            '_statute_seo_internal_links'       => array(
                'type'     => 'integer',
                'sanitize' => 'absint',
                'auth'     => 'edit_post',
            ),
            '_statute_seo_external_links'       => array(
                'type'     => 'integer',
                'sanitize' => 'absint',
                'auth'     => 'edit_post',
            ),
            '_statute_seo_pillar_content'       => array(
                'type'     => 'boolean',
                'sanitize' => $bool_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_score'                => array(
                'type'     => 'integer',
                'sanitize' => 'absint',
                'auth'     => 'edit_post',
            ),
            '_statute_seo_last_audit'           => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_audit_data'           => array(
                'type'     => 'string',
                'sanitize' => 'wp_kses_post',
                'auth'     => 'edit_post',
            ),
            '_statute_seo_optimization_log'     => array(
                'type'     => 'string',
                'sanitize' => 'wp_kses_post',
                'auth'     => 'edit_post',
            ),
            '_statute_seo_last_optimization'    => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_migrated_from'        => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_original_title'       => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_original_description' => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_canonical_url'        => array(
                'type'     => 'string',
                'sanitize' => $url_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_robots'               => array(
                'type'     => 'array',
                'sanitize' => $array_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_advanced_robots'      => array(
                'type'     => 'array',
                'sanitize' => $array_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_facebook_title'       => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_facebook_description' => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_facebook_image'       => array(
                'type'     => 'string',
                'sanitize' => $url_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_facebook_image_id'    => array(
                'type'     => 'integer',
                'sanitize' => 'absint',
                'auth'     => 'edit_post',
            ),
            '_statute_seo_twitter_title'        => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_twitter_description'  => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_twitter_image'        => array(
                'type'     => 'string',
                'sanitize' => $url_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_twitter_image_id'     => array(
                'type'     => 'integer',
                'sanitize' => 'absint',
                'auth'     => 'edit_post',
            ),
            '_statute_seo_twitter_use_facebook' => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_breadcrumb_title'     => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_twitter_card_type'    => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_exclude_sitemap'      => array(
                'type'     => 'boolean',
                'sanitize' => $bool_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_lock_modified_date'   => array(
                'type'     => 'boolean',
                'sanitize' => $bool_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_schema_type'          => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_schema_data'          => array(
                'type'     => 'string',
                'sanitize' => function ( $value ) {
                    if ( ! is_string( $value ) ) {
                        return '';
                    }
                    $decoded = json_decode( $value, true );
                    return is_array( $decoded ) ? wp_json_encode( $decoded, JSON_UNESCAPED_SLASHES ) : $value;
                },
                'auth'     => 'edit_post',
            ),
            '_statute_seo_brand'                => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
            '_statute_seo_mpn'                  => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
                'auth'     => 'edit_post',
            ),
        );

        $editable_in_rest = array(
            '_statute_seo_title',
            '_statute_seo_meta_description',
            '_statute_seo_focus_keywords',
            '_statute_seo_pillar_content',
            '_statute_seo_canonical_url',
            '_statute_seo_schema_type',
            '_statute_seo_facebook_title',
            '_statute_seo_facebook_description',
            '_statute_seo_facebook_image',
            '_statute_seo_twitter_title',
            '_statute_seo_twitter_description',
            '_statute_seo_twitter_image',
        );

        foreach ( $post_meta_keys as $key => $args ) {
            $show_in_rest = in_array( $key, $editable_in_rest, true );

            // When showing array types in REST, we must supply schema.items to avoid WP notices.
            if ( $show_in_rest && 'array' === $args['type'] ) {
                $show_in_rest = array(
                    'schema' => array(
                        'type'  => 'array',
                        'items' => array( 'type' => 'string' ),
                    ),
                );
            }

            register_post_meta(
                '',
                $key,
                array(
                    'type'              => $args['type'],
                    'single'            => true,
                    'sanitize_callback' => $args['sanitize'],
                    'auth_callback'     => function ( $allowed, $meta_key, $post_id ) use ( $args ) {
                        return current_user_can( $args['auth'], $post_id );
                    },
                    'show_in_rest'      => $show_in_rest,
                )
            );

        }

        self::register_user_meta( $string_sanitize, $textarea_sanitize, $url_sanitize, $array_sanitize );

        add_action( 'init', array( __CLASS__, 'register_term_meta' ), self::TERM_META_PRIORITY );
    }

    /**
     * The shared meta sanitizers, keyed by kind.
     *
     * @since 1.0.0
     *
     * @return array<string, callable> The `string`, `textarea`, `url`, `array` and `bool` sanitizers.
     */
    private static function sanitizers(): array {
        return array(
            'string'   => function ( $value ) {
                return is_string( $value ) ? sanitize_text_field( $value ) : '';
            },
            'textarea' => function ( $value ) {
                return is_string( $value ) ? sanitize_textarea_field( $value ) : '';
            },
            'url'      => function ( $value ) {
                return is_string( $value ) ? esc_url_raw( $value ) : '';
            },
            'array'    => function ( $value ) {
                if ( ! is_array( $value ) ) {
                    return array();
                }
                return array_map( 'sanitize_text_field', array_values( $value ) );
            },
            'bool'     => function ( $value ) {
                return (bool) $value;
            },
        );
    }

    /**
     * Register term meta keys (title, description, focus_keywords, canonical, robots, social, breadcrumb_title).
     *
     * Registered for every public taxonomy, including the ones other plugins
     * register on `init`, so each key gets its sanitizer whichever taxonomy
     * the term is in. Hooked on `init` by {@see MetaFields::register()}.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function register_term_meta(): void {
        $sanitizers        = self::sanitizers();
        $string_sanitize   = $sanitizers['string'];
        $textarea_sanitize = $sanitizers['textarea'];
        $url_sanitize      = $sanitizers['url'];
        $array_sanitize    = $sanitizers['array'];
        $bool_sanitize     = $sanitizers['bool'];

        $term_keys  = array(
            '_statute_seo_title'                => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
            ),
            '_statute_seo_meta_description'     => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
            ),
            '_statute_seo_focus_keywords'       => array(
                'type'     => 'array',
                'sanitize' => array( __CLASS__, 'sanitize_keywords' ),
            ),
            '_statute_seo_canonical_url'        => array(
                'type'     => 'string',
                'sanitize' => $url_sanitize,
            ),
            '_statute_seo_robots'               => array(
                'type'     => 'array',
                'sanitize' => $array_sanitize,
            ),
            '_statute_seo_advanced_robots'      => array(
                'type'     => 'array',
                'sanitize' => $array_sanitize,
            ),
            '_statute_seo_facebook_title'       => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
            ),
            '_statute_seo_facebook_description' => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
            ),
            '_statute_seo_facebook_image'       => array(
                'type'     => 'string',
                'sanitize' => $url_sanitize,
            ),
            '_statute_seo_twitter_title'        => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
            ),
            '_statute_seo_twitter_description'  => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
            ),
            '_statute_seo_twitter_image'        => array(
                'type'     => 'string',
                'sanitize' => $url_sanitize,
            ),
            '_statute_seo_breadcrumb_title'     => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
            ),
            '_statute_seo_exclude_sitemap'      => array(
                'type'     => 'boolean',
                'sanitize' => $bool_sanitize,
            ),
        );
        $taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
        foreach ( $term_keys as $key => $args ) {
            $show_in_rest = true;

            // When showing array types in REST, we must supply schema.items to avoid WP notices.
            if ( 'array' === $args['type'] ) {
                $show_in_rest = array(
                    'schema' => array(
                        'type'  => 'array',
                        'items' => array( 'type' => 'string' ),
                    ),
                );
            }

            foreach ( $taxonomies as $taxonomy ) {
                register_term_meta(
                    $taxonomy,
                    $key,
                    array(
                        'type'              => $args['type'],
                        'single'            => true,
                        'sanitize_callback' => $args['sanitize'],
                        'auth_callback'     => function ( $allowed, $meta_key, $term_id ) {
                            return current_user_can( 'edit_term', $term_id );
                        },
                        'show_in_rest'      => $show_in_rest,
                    )
                );
            }
        }
    }

    /**
     * Register user meta keys (title, meta_description, canonical, robots) for author archives.
     *
     * @since 1.0.0
     *
     * @param callable $string_sanitize   String sanitizer.
     * @param callable $textarea_sanitize Textarea sanitizer.
     * @param callable $url_sanitize      URL sanitizer.
     * @param callable $array_sanitize    Array sanitizer.
     *
     * @return void
     */
    private static function register_user_meta( $string_sanitize, $textarea_sanitize, $url_sanitize, $array_sanitize ): void {
        $user_keys = array(
            '_statute_seo_title'            => array(
                'type'     => 'string',
                'sanitize' => $string_sanitize,
            ),
            '_statute_seo_meta_description' => array(
                'type'     => 'string',
                'sanitize' => $textarea_sanitize,
            ),
            '_statute_seo_canonical_url'    => array(
                'type'     => 'string',
                'sanitize' => $url_sanitize,
            ),
            '_statute_seo_robots'           => array(
                'type'     => 'array',
                'sanitize' => $array_sanitize,
            ),
        );
        foreach ( $user_keys as $key => $args ) {
            register_meta(
                'user',
                $key,
                array(
                    'type'              => $args['type'],
                    'single'            => true,
                    'sanitize_callback' => $args['sanitize'],
                    'auth_callback'     => function ( $allowed, $meta_key, $user_id ) {
                        return current_user_can( 'edit_user', $user_id );
                    },
                    'show_in_rest'      => false,
                )
            );
        }
    }

    /**
     * Sanitize focus keywords meta (max 5, comma or array).
     *
     * @param mixed $value Comma-separated string or array.
     * @return array<int, string>
     */
    public static function sanitize_keywords( $value ) {
        if ( ! is_array( $value ) ) {
            $value = is_string( $value ) ? array_map( 'trim', explode( ',', $value ) ) : array();
        }
        return array_slice( array_map( 'sanitize_text_field', array_filter( $value ) ), 0, 5 );
    }
}
