<?php
/**
 * Rank tracking REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\RankingsClient;
use StatuteSeo\Plugin;
use StatuteSeo\Services\RankTracking\FocusKeywordCandidates;
use StatuteSeo\Services\RankTracking\RankTrackingService;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/rank-tracking`: the tracked keywords and their positions.
 *
 * - `GET` `?days=` returns every tracked keyword with its position, change
 *   and history. A cloud failure still returns the keywords, without
 *   positions, plus the mapped error as `cloud_error`.
 * - `POST` `{ keywords, post_id }` starts tracking keywords and returns the overview.
 * - `DELETE` `{ keyword }` stops tracking a keyword and returns the overview.
 * - `GET /candidates` lists focus keywords of published content not tracked yet.
 * - `GET /posts/{id}` `?days=` returns a post's tracked keywords with their
 *   positions, for the editor drawer.
 *
 * Tracked keywords count against the site's plan limit, so managing them
 * needs the Content Optimizer capability or `manage_options`, like keyword
 * research. Reading a post's positions needs the right to edit that post.
 * Cloud errors from adding or removing come back through {@see CloudErrorMapper}.
 *
 * @since 1.0.0
 */
class RankTrackingController {

    /**
     * Most focus keyword candidates returned.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_CANDIDATES = 100;

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        $days = array(
            'type'    => 'integer',
            'default' => RankTrackingService::RANGES[0],
            'enum'    => RankTrackingService::RANGES,
        );

        register_rest_route(
            'statute-seo/v1',
            '/rank-tracking',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_overview' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array( 'days' => $days ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'add_keywords' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'keywords' => array(
                            'type'     => 'array',
                            'required' => true,
                            'items'    => array( 'type' => 'string' ),
                        ),
                        'post_id'  => array(
                            'type'    => 'integer',
                            'default' => 0,
                            'minimum' => 0,
                        ),
                        'days'     => $days,
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'remove_keyword' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'keyword' => array(
                            'type'     => 'string',
                            'required' => true,
                        ),
                        'days'    => $days,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/rank-tracking/candidates',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_candidates' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/rank-tracking/posts/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_post_overview' ),
                'permission_callback' => array( $this, 'check_post_permission' ),
                'args'                => array( 'days' => $days ),
            )
        );
    }

    /**
     * Whether the current user may manage tracked keywords.
     *
     * @since 1.0.0
     *
     * @return bool True when the user has the Content Optimizer capability or can manage options.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may read a post's positions.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the post `id`.
     *
     * @return bool True when the user may edit the post.
     */
    public function check_post_permission( WP_REST_Request $request ): bool {
        return current_user_can( 'edit_post', (int) $request->get_param( 'id' ) );
    }

    /**
     * Return every tracked keyword with its position.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `days`.
     *
     * @return WP_REST_Response The overview.
     */
    public function get_overview( WP_REST_Request $request ): WP_REST_Response {
        return new WP_REST_Response( $this->service()->overview( (int) $request->get_param( 'days' ) ), 200 );
    }

    /**
     * The REST answer for keywords that could not be added.
     *
     * The mapped cloud error, plus for the keyword limit error the plan's
     * limit and the keywords the account tracks across all its sites, when
     * Statute Cloud reports them, so the rank tracking panel can tell whether
     * the account is at its limit.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from adding keywords.
     *
     * @return WP_REST_Response The error answer.
     */
    public static function add_error_response( WP_Error $error ): WP_REST_Response {
        $response = CloudErrorMapper::to_rest_response( $error );
        $data     = $error->get_error_data();
        if ( 'keyword_limit_reached' !== $error->get_error_code() || ! is_array( $data ) ) {
            return $response;
        }

        $body = $response->get_data();
        foreach ( array( 'limit', 'current_active' ) as $key ) {
            if ( isset( $data[ $key ] ) ) {
                $body[ $key ] = (int) $data[ $key ];
            }
        }

        return new WP_REST_Response( $body, $response->get_status() );
    }

    /**
     * Start tracking keywords.
     *
     * A keyword can only be added for a post the user may edit, as the
     * overview shows that post's title.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `keywords`, `post_id` and `days`.
     *
     * @return WP_REST_Response The overview, or the error.
     */
    public function add_keywords( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );
        if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
            return new WP_REST_Response(
                array(
                    'code'    => 'invalid_post',
                    'message' => __( 'You cannot track keywords for this post.', 'statute-seo' ),
                ),
                403
            );
        }

        $service = $this->service();
        $added   = $service->add( (array) $request->get_param( 'keywords' ), $post_id );
        if ( is_wp_error( $added ) ) {
            return self::add_error_response( $added );
        }

        return new WP_REST_Response( $service->overview( (int) $request->get_param( 'days' ) ), 200 );
    }

    /**
     * Stop tracking a keyword.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `keyword` and `days`.
     *
     * @return WP_REST_Response The overview, or the mapped error.
     */
    public function remove_keyword( WP_REST_Request $request ): WP_REST_Response {
        $service = $this->service();
        $removed = $service->remove( (string) $request->get_param( 'keyword' ) );
        if ( is_wp_error( $removed ) ) {
            return CloudErrorMapper::to_rest_response( $removed );
        }

        return new WP_REST_Response( $service->overview( (int) $request->get_param( 'days' ) ), 200 );
    }

    /**
     * Return focus keywords not tracked yet.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response `{ candidates: [{ keyword, post_id, post_title }] }`.
     */
    public function get_candidates(): WP_REST_Response {
        $candidates = ( new FocusKeywordCandidates() )->find( array_map( 'strval', array_keys( RankTrackingStore::all() ) ), self::MAX_CANDIDATES );

        return new WP_REST_Response( array( 'candidates' => $candidates ), 200 );
    }

    /**
     * Return a post's tracked keywords with their positions.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the post `id` and `days`.
     *
     * @return WP_REST_Response The post's overview.
     */
    public function get_post_overview( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );
        $focus   = get_post_meta( $post_id, '_statute_seo_focus_keywords', true );

        return new WP_REST_Response(
            $this->service()->for_post( $post_id, is_array( $focus ) ? $focus : array(), (int) $request->get_param( 'days' ) ),
            200
        );
    }

    /**
     * The rank tracking service for this site.
     *
     * @since 1.0.0
     *
     * @return RankTrackingService Service.
     */
    private function service(): RankTrackingService {
        return new RankTrackingService( new RankingsClient( Plugin::get_instance()->get_cloud_api() ), home_url( '/' ) );
    }
}
