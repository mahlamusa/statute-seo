<?php
namespace StatuteSeo\REST;

use StatuteSeo\Admin\ScoreChipRenderer;
use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Sitemap\SitemapCache;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoints used by the universal SEO drawer to read/write user SEO meta
 * (used on author archive pages).
 *
 * @since 1.0.0
 */
class UserSettingsController {

    /**
     * SEO meta keys the drawer reads and writes for users.
     *
     * Matches the user-meta keys registered in {@see \StatuteSeo\Meta\MetaFields::register_user_meta}.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const EDITABLE_KEYS = array(
        '_statute_seo_title',
        '_statute_seo_meta_description',
        '_statute_seo_robots',
    );

    /**
     * Register user GET/POST settings routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/users/(?P<id>\d+)/settings',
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
     * Permission gate: must be able to edit the user.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $request ): bool {
        $user_id = (int) $request->get_param( 'id' );
        return $user_id > 0 && current_user_can( 'edit_user', $user_id );
    }

    /**
     * Return SEO field values for a single user, plus display label and URL.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return WP_REST_Response
     */
    public function get_settings( WP_REST_Request $request ): WP_REST_Response {
        $user_id = (int) $request->get_param( 'id' );
        $user    = get_userdata( $user_id );
        if ( ! $user ) {
            return new WP_REST_Response( array( 'message' => 'User not found' ), 404 );
        }

        $fields = array();
        foreach ( self::EDITABLE_KEYS as $key ) {
            $fields[ $key ] = get_user_meta( $user_id, $key, true );
        }
        $fields[ RobotsDirectives::META_KEY ] = RobotsDirectives::normalize( $fields[ RobotsDirectives::META_KEY ] );

        return new WP_REST_Response(
            array(
                'fields' => $fields,
                'label'  => $user->display_name,
                'url'    => get_author_posts_url( $user_id ),
                'score'  => ( new ScoreChipRenderer() )->resolve_score( $user_id, 'user' ),
            ),
            200
        );
    }

    /**
     * Persist SEO fields for a single user.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request body should be `{ fields: { key: value, ... } }`.
     *
     * @return WP_REST_Response
     */
    public function save_settings( WP_REST_Request $request ): WP_REST_Response {
        $user_id = (int) $request->get_param( 'id' );
        if ( ! get_userdata( $user_id ) ) {
            return new WP_REST_Response( array( 'message' => 'User not found' ), 404 );
        }

        $fields = $request->get_param( 'fields' );
        if ( ! is_array( $fields ) ) {
            return new WP_REST_Response( array( 'message' => 'Missing fields object' ), 400 );
        }

        foreach ( self::EDITABLE_KEYS as $key ) {
            if ( ! array_key_exists( $key, $fields ) ) {
                continue;
            }
            $value = RobotsDirectives::META_KEY === $key ? RobotsDirectives::normalize( $fields[ $key ] ) : $fields[ $key ];
            update_user_meta( $user_id, $key, $value );
        }

        // Robots meta writes do not fire save_post, so clear the sitemap
        // cache here or a noindex archive stays listed until expiry.
        if ( array_key_exists( RobotsDirectives::META_KEY, $fields ) ) {
            ( new SitemapCache() )->invalidate_all();
        }

        // Recompute and return the meta-completeness score so the drawer's
        // chip + the user-list-table chip can update without a separate fetch.
        $score = ( new ScoreChipRenderer() )->resolve_score( $user_id, 'user' );

        return new WP_REST_Response(
            array(
                'success' => true,
                'score'   => $score,
            ),
            200
        );
    }
}
