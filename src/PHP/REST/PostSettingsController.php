<?php
namespace SeoMaestro\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoints used by the universal SEO drawer to read/write post SEO meta.
 *
 * Mirrors the term and user controllers' shape so the drawer can talk to all
 * three object types through one client.
 *
 * @since 1.0.0
 */
class PostSettingsController {

    /**
     * SEO meta keys the drawer reads and writes for posts.
     *
     * Matches the post-meta keys registered in {@see \SeoMaestro\Meta\MetaFields}.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const EDITABLE_KEYS = array(
        '_seo_maestro_title',
        '_seo_maestro_meta_description',
        '_seo_maestro_focus_keywords',
        '_seo_maestro_h1_tag',
        '_seo_maestro_geo_target',
        '_seo_maestro_pillar_content',
        '_seo_maestro_canonical_url',
        '_seo_maestro_robots_noindex',
        '_seo_maestro_robots_nofollow',
        '_seo_maestro_schema_type',
        '_seo_maestro_facebook_title',
        '_seo_maestro_facebook_description',
        '_seo_maestro_facebook_image',
        '_seo_maestro_twitter_title',
        '_seo_maestro_twitter_description',
        '_seo_maestro_twitter_image',
    );

    /**
     * Register routes used by the universal drawer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
            '/posts/(?P<id>\d+)/settings',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_settings' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'save_settings' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
            )
        );
    }

    /**
     * Permission gate: must be able to edit the post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $request ): bool {
        $post_id = (int) $request->get_param( 'id' );
        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }

    /**
     * Return SEO field values for a single post, plus display label and URL.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return WP_REST_Response
     */
    public function get_settings( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );
        $post    = get_post( $post_id );
        if ( ! $post ) {
            return new WP_REST_Response( array( 'message' => 'Post not found' ), 404 );
        }

        $fields = array();
        foreach ( self::EDITABLE_KEYS as $key ) {
            $fields[ $key ] = get_post_meta( $post_id, $key, true );
        }

        return new WP_REST_Response(
            array(
                'fields' => $fields,
                'label'  => $post->post_title,
                'url'    => get_permalink( $post_id ),
            ),
            200
        );
    }

    /**
     * Persist SEO fields for a single post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request body should be `{ fields: { key: value, ... } }`.
     *
     * @return WP_REST_Response
     */
    public function save_settings( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );
        if ( ! get_post( $post_id ) ) {
            return new WP_REST_Response( array( 'message' => 'Post not found' ), 404 );
        }

        $fields = $request->get_param( 'fields' );
        if ( ! is_array( $fields ) ) {
            return new WP_REST_Response( array( 'message' => 'Missing fields object' ), 400 );
        }

        foreach ( self::EDITABLE_KEYS as $key ) {
            if ( ! array_key_exists( $key, $fields ) ) {
                continue;
            }
            update_post_meta( $post_id, $key, $fields[ $key ] );
        }

        return new WP_REST_Response( array( 'success' => true ), 200 );
    }
}
