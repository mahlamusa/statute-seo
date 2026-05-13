<?php
namespace StatuteSeo\REST;

use StatuteSeo\Jobs\OptimizeContentJob;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Plugin;
use Exception;
use StatuteSeo\Services\AiAuditMapper;
use StatuteSeo\Utils\Logger;
use StatuteSeo\Settings;
use StatuteSeo\Services\LinkExtractor;
use StatuteSeo\Services\ModuleRegistry;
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
            'statute-seo/v1',
            '/posts',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_posts' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'page'                => array(
                        'type'    => 'integer',
                        'default' => 1,
                    ),
                    'search'              => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'post_type'           => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'score_min'           => array(
                        'type'    => 'integer',
                        'default' => -1,
                    ),
                    'score_max'           => array(
                        'type'    => 'integer',
                        'default' => -1,
                    ),
                    'optimization_status' => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'orderby'             => array(
                        'type'              => 'string',
                        'default'           => 'date',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'order'               => array(
                        'type'              => 'string',
                        'default'           => 'desc',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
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
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/seo-score',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_seo_score' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/audit-details',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_audit_details' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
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
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/ai-audit',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'receive_ai_audit' ),
                'permission_callback' => array( $this, 'check_ai_audit_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/optimize',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'optimize_post' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/revert-optimization',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'revert_optimization' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/links',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_post_links' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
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
        register_rest_route(
            'statute-seo/v1',
            '/posts/bulk-status',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_bulk_status' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/bulk-cancel',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'cancel_bulk_optimize' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/export',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'export_posts' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'search'              => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'post_type'           => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'score_min'           => array(
                        'type'    => 'integer',
                        'default' => -1,
                    ),
                    'score_max'           => array(
                        'type'    => 'integer',
                        'default' => -1,
                    ),
                    'optimization_status' => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );
    }

    /**
     * List posts with SEO data (paginated, filterable, sortable).
     *
     * @param WP_REST_Request $request Request with filter/sort params.
     * @return WP_REST_Response
     */
    public function get_posts( WP_REST_Request $request ) {
        $page = max( 1, (int) $request->get_param( 'page' ) );

        $query_args                   = $this->build_query_args( $request );
        $query_args['posts_per_page'] = 50;
        $query_args['paged']          = $page;

        $query = new WP_Query( $query_args );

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
     * Get detailed link counts and lists for a post.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function get_post_links( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        $post    = get_post( $post_id );
        if ( ! $post ) {
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        if ( ! ModuleRegistry::is_enabled( 'link-counter' ) ) {
            return new WP_REST_Response(
                array(
                    'internal' => array(
                        'count' => 0,
                        'urls'  => array(),
                    ),
                    'external' => array(
                        'count' => 0,
                        'urls'  => array(),
                    ),
                    'total'    => 0,
                ),
                200
            );
        }

        $link_data = LinkExtractor::extract( $post->post_content );

        $internal_urls = array();
        $external_urls = array();

        foreach ( $link_data['links'] as $link ) {
            if ( 'internal' === $link['type'] ) {
                $internal_urls[] = $link;
            } elseif ( 'external' === $link['type'] ) {
                $external_urls[] = $link;
            }
        }

        return new WP_REST_Response(
            array(
                'internal' => array(
                    'count' => $link_data['internal_count'],
                    'urls'  => $internal_urls,
                ),
                'external' => array(
                    'count' => $link_data['external_count'],
                    'urls'  => $external_urls,
                ),
                'total'    => $link_data['internal_count'] + $link_data['external_count'],
            ),
            200
        );
    }

    /**
     * Get SEO score for a post.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function get_seo_score( WP_REST_Request $request ) {
        $post_id    = (int) $request->get_param( 'id' );
        $score      = (int) get_post_meta( $post_id, '_statute_seo_score', true );
        $raw_audit  = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        $audit_data = is_string( $raw_audit ) ? json_decode( $raw_audit, true ) : $raw_audit;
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
                'lastUpdated' => get_post_meta( $post_id, '_statute_seo_last_audit', true ),
                'findings'    => $findings,
                'criteria'    => $criteria,
            ),
            200
        );
    }

    /**
     * Get full audit details for a post (expandable row data).
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function get_audit_details( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        if ( ! get_post( $post_id ) ) {
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        $raw_audit  = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        $audit_data = is_string( $raw_audit ) ? json_decode( $raw_audit, true ) : null;
        $criteria   = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
        );
        $findings   = array();
        $score      = (int) get_post_meta( $post_id, '_statute_seo_score', true );

        if ( is_array( $audit_data ) ) {
            if ( ! empty( $audit_data['criteria'] ) && is_array( $audit_data['criteria'] ) ) {
                $criteria = array_merge( $criteria, $audit_data['criteria'] );
            }
            if ( ! empty( $audit_data['findings'] ) ) {
                $findings = $audit_data['findings'];
            }
        }

        return new WP_REST_Response(
            array(
                'score'     => $score > 0 ? $score : 0,
                'criteria'  => $criteria,
                'findings'  => $findings,
                'lastAudit' => get_post_meta( $post_id, '_statute_seo_last_audit', true ),
                'seoTitle'  => get_post_meta( $post_id, '_statute_seo_title', true ),
                'metaDesc'  => get_post_meta( $post_id, '_statute_seo_meta_description', true ),
                'keywords'  => get_post_meta( $post_id, '_statute_seo_focus_keywords', true ),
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
            Logger::log(
                'audit_request',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => 'Post not found',
                )
            );
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        if ( $async ) {
            $queued_key = 'statute_seo_audit_queued_';
            if ( get_transient( $queued_key . $post_id ) ) {
                return new WP_REST_Response(
                    array(
                        'success' => true,
                        'queued'  => true,
                        'message' => __( 'Audit already queued.', 'statute-seo' ),
                    ),
                    202
                );
            }
            if ( function_exists( 'as_enqueue_async_action' ) ) {
                as_enqueue_async_action( 'statute_seo_run_audit_post', array( $post_id ) );
                set_transient( $queued_key . $post_id, 1, 30 );
                Logger::log( 'audit_request', 'queued', array( 'post_id' => $post_id ) );
            } else {
                RunAuditJob::execute( $post_id );
            }
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'queued'  => true,
                    'message' => __( 'Audit queued. Local results will appear shortly; AI results when the service calls back.', 'statute-seo' ),
                ),
                202
            );
        }

        RunAuditJob::execute( $post_id );
        $raw   = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        $audit = is_string( $raw ) ? json_decode( $raw, true ) : array();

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
            Logger::log(
                'audit_ai_callback',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => 'Post not found',
                )
            );
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        $body = $request->get_body();
        if ( $body === '' ) {
            Logger::log(
                'audit_ai_callback',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => 'Empty body',
                )
            );
            return new WP_REST_Response( array( 'error' => 'Empty body' ), 400 );
        }
        $payload = json_decode( $body, true );
        if ( ! is_array( $payload ) ) {
            Logger::log(
                'audit_ai_callback',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => 'Invalid JSON',
                )
            );
            return new WP_REST_Response( array( 'error' => 'Invalid JSON' ), 400 );
        }

        Logger::log( 'audit_ai_callback', 'received', array( 'post_id' => $post_id ) );

        $ai_criteria = AiAuditMapper::map_webhook_to_criteria( $payload );
        if ( empty( $ai_criteria ) ) {
            Logger::log(
                'audit_ai_callback',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => 'No seo_checklist in payload',
                )
            );
            return new WP_REST_Response( array( 'error' => 'No seo_checklist in technical_audit or content_audit' ), 400 );
        }

        $raw_audit       = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        $audit_data      = is_string( $raw_audit ) ? json_decode( $raw_audit, true ) : null;
        $existing        = is_array( $audit_data ) && ! empty( $audit_data['criteria'] ) ? $audit_data['criteria'] : array();
        $base_sections   = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
        );
        $existing        = array_merge( $base_sections, $existing );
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
                    ++$total;
                    if ( isset( $c['status'] ) && $c['status'] === 'pass' ) {
                        ++$passed;
                    }
                }
            }
            $score = $total > 0 ? (int) round( ( $passed / $total ) * 100 ) : 0;
            $score = max( 0, min( 100, $score ) );
        }

        $audit             = is_array( $audit_data ) ? $audit_data : array();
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

        update_post_meta( $post_id, '_statute_seo_audit_data', wp_json_encode( $audit ) );
        update_post_meta( $post_id, '_statute_seo_score', (int) $score );
        update_post_meta( $post_id, '_statute_seo_last_audit', current_time( 'mysql' ) );

        Logger::log(
            'audit_ai_callback',
            'success',
            array(
                'post_id' => $post_id,
                'score'   => $score,
            )
        );

        return new WP_REST_Response(
            array(
                'success' => true,
                'score'   => $score,
            ),
            200
        );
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
        return (bool) apply_filters( 'statute_seo_ai_audit_allow_callback', false, $request );
    }

    /**
     * Queue or run optimization for a post. Returns before/after comparison when run synchronously.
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
            as_enqueue_async_action( 'statute_seo_optimize_post', array( $post_id ) );
        } else {
            OptimizeContentJob::execute( $post_id );
        }

        // Return before/after comparison data if available.
        $before = OptimizeContentJob::get_pre_optimization_snapshot( $post_id );
        $after  = array(
            'title'            => get_post_meta( $post_id, '_statute_seo_title', true ),
            'meta_description' => get_post_meta( $post_id, '_statute_seo_meta_description', true ),
            'focus_keywords'   => get_post_meta( $post_id, '_statute_seo_focus_keywords', true ),
            'score'            => (int) get_post_meta( $post_id, '_statute_seo_score', true ),
        );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => 'Optimization queued',
                'before'  => $before ? $before : null,
                'after'   => $after,
            ),
            202
        );
    }

    /**
     * Revert optimization by restoring pre-optimization meta from transient.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function revert_optimization( WP_REST_Request $request ) {
        $post_id  = (int) $request->get_param( 'id' );
        $snapshot = OptimizeContentJob::get_pre_optimization_snapshot( $post_id );

        if ( ! $snapshot || ! is_array( $snapshot ) ) {
            return new WP_REST_Response( array( 'error' => 'No pre-optimization data found' ), 404 );
        }

        if ( ! empty( $snapshot['title'] ) ) {
            update_post_meta( $post_id, '_statute_seo_title', sanitize_text_field( $snapshot['title'] ) );
        } else {
            delete_post_meta( $post_id, '_statute_seo_title' );
        }

        if ( ! empty( $snapshot['meta_description'] ) ) {
            update_post_meta( $post_id, '_statute_seo_meta_description', sanitize_text_field( $snapshot['meta_description'] ) );
        } else {
            delete_post_meta( $post_id, '_statute_seo_meta_description' );
        }

        if ( ! empty( $snapshot['focus_keywords'] ) ) {
            update_post_meta( $post_id, '_statute_seo_focus_keywords', sanitize_text_field( $snapshot['focus_keywords'] ) );
        } else {
            delete_post_meta( $post_id, '_statute_seo_focus_keywords' );
        }

        if ( isset( $snapshot['score'] ) ) {
            update_post_meta( $post_id, '_statute_seo_score', (int) $snapshot['score'] );
        }

        delete_transient( 'statute_seo_pre_optimize_' . $post_id );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => 'Optimization reverted',
            ),
            200
        );
    }

    /**
     * Queue optimization for multiple posts with progress tracking.
     *
     * @param WP_REST_Request $request Request with post_ids array.
     * @return WP_REST_Response
     */
    public function bulk_optimize( WP_REST_Request $request ) {
        $post_ids = $request->get_param( 'post_ids' );
        if ( ! is_array( $post_ids ) || empty( $post_ids ) ) {
            return new WP_REST_Response( array( 'error' => 'Invalid post_ids' ), 400 );
        }

        $user_id = get_current_user_id();

        // Initialize bulk tracking transient.
        $valid_ids     = array();
        $post_statuses = array();
        foreach ( $post_ids as $id ) {
            $id = (int) $id;
            if ( get_post( $id ) ) {
                $valid_ids[]          = $id;
                $post_statuses[ $id ] = 'pending';
            }
        }

        $bulk_data = array(
            'total'         => count( $valid_ids ),
            'completed'     => 0,
            'failed'        => 0,
            'cancelled'     => false,
            'post_statuses' => $post_statuses,
            'post_ids'      => $valid_ids,
            'started_at'    => current_time( 'mysql' ),
        );
        set_transient( 'statute_seo_bulk_' . $user_id, $bulk_data, HOUR_IN_SECONDS );

        foreach ( $valid_ids as $id ) {
            if ( function_exists( 'as_enqueue_async_action' ) ) {
                as_enqueue_async_action( 'statute_seo_optimize_post', array( $id ) );
            } else {
                // Check for cancellation before each synchronous execution.
                $current = get_transient( 'statute_seo_bulk_' . $user_id );
                if ( $current && ! empty( $current['cancelled'] ) ) {
                    break;
                }
                // Mark in progress.
                $current['post_statuses'][ $id ] = 'in_progress';
                set_transient( 'statute_seo_bulk_' . $user_id, $current, HOUR_IN_SECONDS );

                try {
                    OptimizeContentJob::execute( $id );
                    $current['post_statuses'][ $id ] = 'completed';
                    ++$current['completed'];
                } catch ( Exception $e ) {
                    $current['post_statuses'][ $id ] = 'failed';
                    ++$current['failed'];
                }
                set_transient( 'statute_seo_bulk_' . $user_id, $current, HOUR_IN_SECONDS );
            }
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'queued'  => count( $valid_ids ),
            ),
            202
        );
    }

    /**
     * Get bulk operation progress for the current user.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function get_bulk_status( WP_REST_Request $request ) {
        $user_id   = get_current_user_id();
        $bulk_data = get_transient( 'statute_seo_bulk_' . $user_id );

        if ( ! $bulk_data || ! is_array( $bulk_data ) ) {
            return new WP_REST_Response(
                array(
                    'active' => false,
                ),
                200
            );
        }

        // For async jobs, recalculate progress from post meta.
        if ( function_exists( 'as_enqueue_async_action' ) && ! empty( $bulk_data['post_ids'] ) ) {
            $started   = isset( $bulk_data['started_at'] ) ? $bulk_data['started_at'] : '';
            $completed = 0;
            foreach ( $bulk_data['post_ids'] as $id ) {
                $last_opt = get_post_meta( $id, '_statute_seo_last_optimization', true );
                if ( $last_opt && $last_opt > $started ) {
                    $bulk_data['post_statuses'][ $id ] = 'completed';
                    ++$completed;
                }
            }
            $bulk_data['completed'] = $completed;
        }

        $done = ( $bulk_data['completed'] + $bulk_data['failed'] ) >= $bulk_data['total'] || ! empty( $bulk_data['cancelled'] );

        return new WP_REST_Response(
            array(
                'active'        => ! $done,
                'total'         => $bulk_data['total'],
                'completed'     => $bulk_data['completed'],
                'failed'        => $bulk_data['failed'],
                'cancelled'     => ! empty( $bulk_data['cancelled'] ),
                'post_statuses' => $bulk_data['post_statuses'],
            ),
            200
        );
    }

    /**
     * Cancel an in-progress bulk optimize operation.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function cancel_bulk_optimize( WP_REST_Request $request ) {
        $user_id   = get_current_user_id();
        $bulk_data = get_transient( 'statute_seo_bulk_' . $user_id );

        if ( ! $bulk_data || ! is_array( $bulk_data ) ) {
            return new WP_REST_Response( array( 'error' => 'No active bulk operation' ), 404 );
        }

        $bulk_data['cancelled'] = true;
        set_transient( 'statute_seo_bulk_' . $user_id, $bulk_data, HOUR_IN_SECONDS );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => 'Bulk operation cancelled',
            ),
            200
        );
    }

    /**
     * Export filtered posts as JSON (client builds CSV).
     *
     * @param WP_REST_Request $request Request with filter params.
     * @return WP_REST_Response
     */
    public function export_posts( WP_REST_Request $request ) {
        $query_args                   = $this->build_query_args( $request );
        $query_args['posts_per_page'] = -1; // All matching posts.
        $query_args['paged']          = 1;

        $query = new WP_Query( $query_args );
        $rows  = array();

        foreach ( $query->posts as $post ) {
            $score      = (int) get_post_meta( $post->ID, '_statute_seo_score', true );
            $seo_title  = get_post_meta( $post->ID, '_statute_seo_title', true );
            $meta_desc  = get_post_meta( $post->ID, '_statute_seo_meta_description', true );
            $keywords   = get_post_meta( $post->ID, '_statute_seo_focus_keywords', true );
            $optimized  = (bool) $seo_title;
            $last_audit = get_post_meta( $post->ID, '_statute_seo_last_audit', true );

            $rows[] = array(
                'id'              => $post->ID,
                'title'           => $post->post_title,
                'type'            => $post->post_type,
                'seoScore'        => $score,
                'seoTitle'        => $seo_title ?: '',
                'metaDescription' => $meta_desc ?: '',
                'focusKeywords'   => is_array( $keywords ) ? implode( ', ', $keywords ) : ( $keywords ?: '' ),
                'optimized'       => $optimized ? 'Yes' : 'No',
                'lastAuditDate'   => $last_audit ?: '',
            );
        }

        return new WP_REST_Response( array( 'rows' => $rows ), 200 );
    }

    /**
     * Build WP_Query args from request filter/sort params.
     *
     * @param WP_REST_Request $request Request with filter params.
     * @return array WP_Query arguments.
     */
    private function build_query_args( WP_REST_Request $request ): array {
        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }

        // Filter by specific post type if provided.
        $filter_type = sanitize_text_field( $request->get_param( 'post_type' ) );
        if ( $filter_type && in_array( $filter_type, $post_types, true ) ) {
            $post_types = array( $filter_type );
        }

        $args = array(
            'post_type'   => $post_types,
            'post_status' => 'publish',
        );

        // Search by title.
        $search = sanitize_text_field( $request->get_param( 'search' ) );
        if ( $search ) {
            $args['s'] = $search;
        }

        // Score range filtering via meta_query.
        $score_min  = (int) $request->get_param( 'score_min' );
        $score_max  = (int) $request->get_param( 'score_max' );
        $meta_query = array( 'relation' => 'AND' );
        $has_meta   = false;

        if ( $score_min >= 0 ) {
            $meta_query[] = array(
                'key'     => '_statute_seo_score',
                'value'   => $score_min,
                'compare' => '>=',
                'type'    => 'NUMERIC',
            );
            $has_meta     = true;
        }
        if ( $score_max >= 0 ) {
            $meta_query[] = array(
                'key'     => '_statute_seo_score',
                'value'   => $score_max,
                'compare' => '<=',
                'type'    => 'NUMERIC',
            );
            $has_meta     = true;
        }

        // Optimization status filtering via meta_query.
        $opt_status = sanitize_text_field( $request->get_param( 'optimization_status' ) );
        if ( 'optimized' === $opt_status ) {
            $meta_query[] = array(
                'key'     => '_statute_seo_title',
                'compare' => '!=',
                'value'   => '',
            );
            $has_meta     = true;
        } elseif ( 'not_optimized' === $opt_status ) {
            $meta_query[] = array(
                'key'     => '_statute_seo_title',
                'compare' => 'NOT EXISTS',
            );
            $has_meta     = true;
        }

        if ( $has_meta ) {
            $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }

        // Sorting.
        $orderby = sanitize_text_field( $request->get_param( 'orderby' ) );
        $order   = strtolower( sanitize_text_field( $request->get_param( 'order' ) ) );
        if ( ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
            $order = 'desc';
        }

        if ( 'score' === $orderby ) {
            $args['meta_key'] = '_statute_seo_score'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            $args['orderby']  = 'meta_value_num';
            $args['order']    = $order;
        } else {
            $allowed_orderby = array( 'title', 'date', 'type' );
            if ( in_array( $orderby, $allowed_orderby, true ) ) {
                $args['orderby'] = $orderby;
            } else {
                $args['orderby'] = 'date';
            }
            $args['order'] = $order;
        }

        return $args;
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
            'date'      => $post->post_date,
            'seoScore'  => (int) get_post_meta( $post->ID, '_statute_seo_score', true ),
            'lastAudit' => get_post_meta( $post->ID, '_statute_seo_last_audit', true ),
            'optimized' => (bool) get_post_meta( $post->ID, '_statute_seo_title', true ),
            'seoTitle'  => get_post_meta( $post->ID, '_statute_seo_title', true ) ?: '',
            'metaDesc'  => get_post_meta( $post->ID, '_statute_seo_meta_description', true ) ?: '',
            'keywords'  => get_post_meta( $post->ID, '_statute_seo_focus_keywords', true ) ?: '',
            'link_data' => array(
                'internal' => (int) get_post_meta( $post->ID, '_statute_seo_internal_links', true ),
                'external' => (int) get_post_meta( $post->ID, '_statute_seo_external_links', true ),
            ),
        );
    }

    /**
     * Permission callback; allows the granular Statute SEO optimizer cap or manage_options.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }
}
