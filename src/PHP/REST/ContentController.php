<?php
namespace SeoMaestro\REST;

use SeoMaestro\Jobs\OptimizeContentJob;
use SeoMaestro\Jobs\RunAuditJob;
use SeoMaestro\Plugin;
use SeoMaestro\Services\AiAuditMapper;
use SeoMaestro\Utils\Logger;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoints for content (posts) listing, audit, and optimize.
 */
class ContentController {

    /**
     * Register posts and post action routes.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
            '/posts',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_posts' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'page' => array(
                        'type'    => 'integer',
                        'default' => 1,
                    ),
                ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/posts/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_post' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'id' => array(
                        'validate_callback' => function ( $v ) {
                        return is_numeric( $v ); },
                    ),
                ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/posts/(?P<id>\d+)/seo-score',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_seo_score' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/posts/(?P<id>\d+)/audit',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'audit_post' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'async' => array(
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/posts/(?P<id>\d+)/ai-audit',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'receive_ai_audit' ),
                'permission_callback' => array( $this, 'check_ai_audit_permission' ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/posts/(?P<id>\d+)/optimize',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'optimize_post' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/posts/bulk-optimize',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'bulk_optimize' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'post_ids' => array(
                        'type'  => 'array',
                        'items' => array( 'type' => 'integer' ),
                    ),
                ),
            )
        );
    }

    /**
     * List posts with SEO data (paginated).
     *
     * @param WP_REST_Request $request Request with optional page param.
     * @return WP_REST_Response
     */
    public function get_posts( WP_REST_Request $request ) {
        $post_types = \SeoMaestro\Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }
        $page = (int) $request->get_param( 'page' );
        if ( $page < 1 ) {
            $page = 1;
        }

        $query = new WP_Query(
            array(
                'post_type'      => $post_types,
                'posts_per_page' => 50,
                'paged'          => $page,
                'post_status'    => 'publish',
            )
        );

        $posts = array();
        foreach ( $query->posts as $post ) {
            $posts[] = $this->format_post( $post );
        }

        return new WP_REST_Response(
            array(
                'posts' => $posts,
                'total' => $query->found_posts,
                'pages' => $query->max_num_pages,
            ),
            200
        );
    }

    /**
     * Get a single post with SEO data.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function get_post( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        $post    = get_post( $post_id );
        if ( ! $post ) {
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }
        return new WP_REST_Response( $this->format_post( $post ), 200 );
    }

    /**
     * Get SEO score for a post.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function get_seo_score( WP_REST_Request $request ) {
        $post_id    = (int) $request->get_param( 'id' );
        $score      = (int) get_post_meta( $post_id, '_seo_maestro_score', true );
        $audit_data = get_post_meta( $post_id, '_seo_maestro_audit_data', true );
        $findings   = array();
        $criteria   = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
        );
        if ( is_array( $audit_data ) ) {
            if ( ! empty( $audit_data['findings'] ) ) {
                $findings = $audit_data['findings'];
            }
            if ( ! empty( $audit_data['criteria'] ) && is_array( $audit_data['criteria'] ) ) {
                $criteria = array_merge( $criteria, $audit_data['criteria'] );
            }
        }
        return new WP_REST_Response(
            array(
                'score'       => $score > 0 ? $score : 0,
                'lastUpdated' => get_post_meta( $post_id, '_seo_maestro_last_audit', true ),
                'findings'    => $findings,
                'criteria'    => $criteria,
            ),
            200
        );
    }

    /**
     * Run audit for a post and return findings.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function audit_post( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        $async   = (bool) $request->get_param( 'async' );

        if ( ! get_post( $post_id ) ) {
            Logger::log( 'audit_request', 'error', array( 'post_id' => $post_id, 'message' => 'Post not found' ) );
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        if ( $async ) {
            $queued_key = 'seo_maestro_audit_queued_';
            if ( get_transient( $queued_key . $post_id ) ) {
                return new WP_REST_Response(
                    array(
                        'success' => true,
                        'queued'  => true,
                        'message' => __( 'Audit already queued.', 'seo-maestro' ),
                    ),
                    202
                );
            }
            if ( function_exists( 'as_enqueue_async_action' ) ) {
                as_enqueue_async_action( 'seo_maestro_run_audit_post', array( $post_id ) );
                set_transient( $queued_key . $post_id, 1, 30 );
                Logger::log( 'audit_request', 'queued', array( 'post_id' => $post_id ) );
            } else {
                RunAuditJob::execute( $post_id );
            }
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'queued'  => true,
                    'message' => __( 'Audit queued. Local results will appear shortly; AI results when the service calls back.', 'seo-maestro' ),
                ),
                202
            );
        }

        RunAuditJob::execute( $post_id );
        $audit = get_post_meta( $post_id, '_seo_maestro_audit_data', true );

        return new WP_REST_Response(
            array(
                'success' => true,
                'audit'   => is_array( $audit ) ? $audit : array(),
            ),
            200
        );
    }

    /**
     * Receive AI audit JSON from webhook callback and merge into post audit.
     *
     * @param WP_REST_Request $request Request with id param; body = full AI audit JSON.
     * @return WP_REST_Response
     */
    public function receive_ai_audit( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        if ( ! get_post( $post_id ) ) {
            Logger::log( 'audit_ai_callback', 'error', array( 'post_id' => $post_id, 'message' => 'Post not found' ) );
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        $body = $request->get_body();
        if ( $body === '' ) {
            Logger::log( 'audit_ai_callback', 'error', array( 'post_id' => $post_id, 'message' => 'Empty body' ) );
            return new WP_REST_Response( array( 'error' => 'Empty body' ), 400 );
        }
        $payload = json_decode( $body, true );
        if ( ! is_array( $payload ) ) {
            Logger::log( 'audit_ai_callback', 'error', array( 'post_id' => $post_id, 'message' => 'Invalid JSON' ) );
            return new WP_REST_Response( array( 'error' => 'Invalid JSON' ), 400 );
        }

        Logger::log( 'audit_ai_callback', 'received', array( 'post_id' => $post_id ) );

        $ai_criteria = AiAuditMapper::map_webhook_to_criteria( $payload );
        if ( empty( $ai_criteria ) ) {
            Logger::log( 'audit_ai_callback', 'error', array( 'post_id' => $post_id, 'message' => 'No seo_checklist in payload' ) );
            return new WP_REST_Response( array( 'error' => 'No seo_checklist in technical_audit or content_audit' ), 400 );
        }

        $audit_data   = get_post_meta( $post_id, '_seo_maestro_audit_data', true );
        $existing     = is_array( $audit_data ) && ! empty( $audit_data['criteria'] ) ? $audit_data['criteria'] : array();
        $base_sections = array(
            'basic_seo'          => array(),
            'additional'         => array(),
            'title_readability'  => array(),
            'content_readability' => array(),
        );
        $existing = array_merge( $base_sections, $existing );
        $merged_criteria = AiAuditMapper::merge_criteria( $existing, $ai_criteria );

        $ai_score = AiAuditMapper::get_score_from_payload( $payload );
        if ( null !== $ai_score ) {
            $score = $ai_score;
        } else {
            $total  = 0;
            $passed = 0;
            foreach ( $merged_criteria as $items ) {
                foreach ( $items as $c ) {
                    if ( isset( $c['status'] ) && $c['status'] === 'info' ) {
                        continue;
                    }
                    $total++;
                    if ( isset( $c['status'] ) && $c['status'] === 'pass' ) {
                        $passed++;
                    }
                }
            }
            $score = $total > 0 ? (int) round( ( $passed / $total ) * 100 ) : 0;
            $score = max( 0, min( 100, $score ) );
        }

        $audit = is_array( $audit_data ) ? $audit_data : array();
        $audit['score']    = $score;
        $audit['criteria'] = $merged_criteria;
        $audit['date']     = current_time( 'mysql' );
        $audit['findings'] = isset( $audit['findings'] ) ? $audit['findings'] : array();

        if ( ! empty( $payload['technical_audit']['quick_wins'] ) || ! empty( $payload['technical_audit']['opportunities'] ) ) {
            $audit['findings'] = array_merge(
                $audit['findings'],
                array_map(
                    function ( $item ) {
                        return is_array( $item ) && isset( $item['issue'] ) ? $item['issue'] . ': ' . ( isset( $item['fix'] ) ? $item['fix'] : '' ) : '';
                    },
                    array_merge(
                        isset( $payload['technical_audit']['quick_wins'] ) ? $payload['technical_audit']['quick_wins'] : array(),
                        isset( $payload['technical_audit']['opportunities'] ) ? $payload['technical_audit']['opportunities'] : array()
                    )
                )
            );
        }

        update_post_meta( $post_id, '_seo_maestro_audit_data', $audit );
        update_post_meta( $post_id, '_seo_maestro_score', (int) $score );
        update_post_meta( $post_id, '_seo_maestro_last_audit', current_time( 'mysql' ) );

        Logger::log( 'audit_ai_callback', 'success', array( 'post_id' => $post_id, 'score' => $score ) );

        return new WP_REST_Response( array( 'success' => true, 'score' => $score ), 200 );
    }

    /**
     * Permission for AI audit callback: allow manage_options or filter (e.g. secret key).
     *
     * @param WP_REST_Request $request Request object.
     * @return bool
     */
    public function check_ai_audit_permission( WP_REST_Request $request ) {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        return (bool) apply_filters( 'seo_maestro_ai_audit_allow_callback', false, $request );
    }

    /**
     * Queue or run optimization for a post.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function optimize_post( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        if ( ! get_post( $post_id ) ) {
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( 'seo_maestro_optimize_post', array( $post_id ) );
        } else {
            OptimizeContentJob::execute( $post_id );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => 'Optimization queued',
            ),
            202
        );
    }

    /**
     * Queue optimization for multiple posts.
     *
     * @param WP_REST_Request $request Request with post_ids array.
     * @return WP_REST_Response
     */
    public function bulk_optimize( WP_REST_Request $request ) {
        $post_ids = $request->get_param( 'post_ids' );
        if ( ! is_array( $post_ids ) || empty( $post_ids ) ) {
            return new WP_REST_Response( array( 'error' => 'Invalid post_ids' ), 400 );
        }

        $queued = 0;
        foreach ( $post_ids as $id ) {
            $id = (int) $id;
            if ( get_post( $id ) ) {
                if ( function_exists( 'as_enqueue_async_action' ) ) {
                    as_enqueue_async_action( 'seo_maestro_optimize_post', array( $id ) );
                } else {
                    OptimizeContentJob::execute( $id );
                }
                ++$queued;
            }
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'queued'  => $queued,
            ),
            202
        );
    }

    /**
     * Format a post for API response.
     *
     * @param WP_Post $post Post object.
     * @return array<string, mixed>
     */
    private function format_post( $post ) {
        return array(
            'id'        => $post->ID,
            'title'     => $post->post_title,
            'type'      => $post->post_type,
            'seoScore'  => (int) get_post_meta( $post->ID, '_seo_maestro_score', true ),
            'lastAudit' => get_post_meta( $post->ID, '_seo_maestro_last_audit', true ),
            'optimized' => (bool) get_post_meta( $post->ID, '_seo_maestro_title', true ),
        );
    }

    /**
     * Permission callback; requires manage_options.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'manage_options' );
    }
}
