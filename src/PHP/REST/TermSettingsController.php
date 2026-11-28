<?php
namespace StatuteSeo\REST;

use StatuteSeo\Admin\ScoreChipRenderer;
use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Utils\TaxonomyLabels;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints used by the universal SEO drawer to read/write term SEO meta.
 *
 * @since 1.0.0
 */
class TermSettingsController {

    /**
     * SEO meta keys the drawer reads and writes for terms.
     *
     * Matches the term-meta keys registered in MetaFields::register_term_meta(),
     * whose sanitizers run when the values are saved.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const EDITABLE_KEYS = array(
        '_statute_seo_title',
        '_statute_seo_meta_description',
        '_statute_seo_focus_keywords',
        '_statute_seo_canonical_url',
        '_statute_seo_robots',
        '_statute_seo_facebook_title',
        '_statute_seo_facebook_description',
        '_statute_seo_facebook_image',
        '_statute_seo_twitter_title',
        '_statute_seo_twitter_description',
        '_statute_seo_twitter_image',
    );

    /**
     * Register term GET/POST settings routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/terms/(?P<id>\d+)/settings',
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
     * Permission gate: must be able to edit the term.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $request ): bool {
        $term_id = (int) $request->get_param( 'id' );
        return $term_id > 0 && current_user_can( 'edit_term', $term_id );
    }

    /**
     * Return SEO field values for a single term, plus display label and URL.
     *
     * `type_label` is the singular label of the term's taxonomy, such as
     * Category or Tag, which the drawer header names the term by.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return WP_REST_Response The fields, label, type label, URL and score, or a 404 when the term does not exist.
     */
    public function get_settings( WP_REST_Request $request ): WP_REST_Response {
        $term_id = (int) $request->get_param( 'id' );
        $term    = get_term( $term_id );
        if ( ! $term || is_wp_error( $term ) ) {
            return new WP_REST_Response( array( 'message' => 'Term not found' ), 404 );
        }

        $fields = array();
        foreach ( self::EDITABLE_KEYS as $key ) {
            $fields[ $key ] = get_term_meta( $term_id, $key, true );
        }
        $fields[ RobotsDirectives::META_KEY ] = RobotsDirectives::normalize( $fields[ RobotsDirectives::META_KEY ] );

        $link = get_term_link( $term );
        return new WP_REST_Response(
            array(
                'fields'     => $fields,
                'label'      => $term->name,
                'type_label' => TaxonomyLabels::singular( $term->taxonomy ),
                'url'        => is_string( $link ) ? $link : '',
                'score'      => ( new ScoreChipRenderer() )->resolve_score( $term_id, 'term' ),
            ),
            200
        );
    }

    /**
     * Persist SEO fields for a single term.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request body should be `{ fields: { key: value, ... } }`.
     *
     * @return WP_REST_Response
     */
    public function save_settings( WP_REST_Request $request ): WP_REST_Response {
        $term_id = (int) $request->get_param( 'id' );
        $term    = get_term( $term_id );
        if ( ! $term || is_wp_error( $term ) ) {
            return new WP_REST_Response( array( 'message' => 'Term not found' ), 404 );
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
            update_term_meta( $term_id, $key, wp_slash( $value ) );
        }

        $score = ( new ScoreChipRenderer() )->resolve_score( $term_id, 'term' );

        return new WP_REST_Response(
            array(
                'success' => true,
                'score'   => $score,
            ),
            200
        );
    }
}
