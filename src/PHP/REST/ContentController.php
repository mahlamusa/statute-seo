<?php
namespace StatuteSeo\REST;

use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Plugin;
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
 *
 * @since 1.0.0 Updated get_seo_score, format_post, and export_posts to read
 *              score and auditedAt from the v1.7 _statute_seo_audit_data shape.
 *              Removed references to legacy _statute_seo_last_audit and findings.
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
            '/posts/(?P<id>\d+)/audit-preview',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'audit_preview' ),
                'permission_callback' => array( $this, 'check_permission' ),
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
     * Returns the current score and audit metadata from _statute_seo_audit_data
     * in the v1.7 shape. The Vue drawer store reads only the `score` key; the
     * additional fields are provided for completeness.
     *
     * @since 1.0.0 Updated to read score from _statute_seo_audit_data (new shape).
     *
     * @param WP_REST_Request $request Request with id param.
     *
     * @return WP_REST_Response
     */
    public function get_seo_score( WP_REST_Request $request ) {
        $post_id    = (int) $request->get_param( 'id' );
        $raw_audit  = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        $audit_data = is_string( $raw_audit ) && '' !== $raw_audit
            ? json_decode( $raw_audit, true )
            : ( is_array( $raw_audit ) ? $raw_audit : null );

        $score      = 0;
        $audited_at = 0;
        $criteria   = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
            'technical'           => array(),
            'media'               => array(),
            'links'               => array(),
        );

        if ( is_array( $audit_data ) ) {
            $score      = isset( $audit_data['score'] ) ? (int) $audit_data['score'] : 0;
            $audited_at = isset( $audit_data['audited_at'] ) ? (int) $audit_data['audited_at'] : 0;
            if ( ! empty( $audit_data['criteria'] ) && is_array( $audit_data['criteria'] ) ) {
                $criteria = array_merge( $criteria, $audit_data['criteria'] );
            }
        }

        // Fall back to the cached _statute_seo_score if audit_data has no score yet.
        if ( 0 === $score ) {
            $cached = (int) get_post_meta( $post_id, '_statute_seo_score', true );
            $score  = $cached > 0 ? $cached : 0;
        }

        return new WP_REST_Response(
            array(
                'score'     => $score,
                'auditedAt' => $audited_at,
                'criteria'  => $criteria,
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

        $audit_data = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        // Tolerate legacy JSON-encoded rows in dev installs that pre-date the cleanup routine.
        if ( is_string( $audit_data ) && '' !== $audit_data ) {
            $decoded    = json_decode( $audit_data, true );
            $audit_data = is_array( $decoded ) ? $decoded : null;
        }
        $criteria   = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
            'technical'           => array(),
            'media'               => array(),
            'links'               => array(),
        );
        $score      = 0;
        $breakdown  = array();
        $audited_at = 0;

        if ( is_array( $audit_data ) ) {
            if ( ! empty( $audit_data['criteria'] ) && is_array( $audit_data['criteria'] ) ) {
                $criteria = array_merge( $criteria, $audit_data['criteria'] );
            }
            $score      = isset( $audit_data['score'] ) ? (int) $audit_data['score'] : 0;
            $breakdown  = isset( $audit_data['score_breakdown'] ) && is_array( $audit_data['score_breakdown'] )
                ? $audit_data['score_breakdown']
                : array();
            $audited_at = isset( $audit_data['audited_at'] ) ? (int) $audit_data['audited_at'] : 0;
        }

        return new WP_REST_Response(
            array(
                'score'          => $score,
                'criteria'       => $criteria,
                'scoreBreakdown' => $breakdown,
                'auditedAt'      => $audited_at,
                'engineVersion'  => isset( $audit_data['engine_version'] ) ? $audit_data['engine_version'] : '',
                'seoTitle'       => get_post_meta( $post_id, '_statute_seo_title', true ),
                'metaDesc'       => get_post_meta( $post_id, '_statute_seo_meta_description', true ),
                'keywords'       => get_post_meta( $post_id, '_statute_seo_focus_keywords', true ),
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
        $audit = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        if ( is_string( $audit ) && '' !== $audit ) {
            $decoded = json_decode( $audit, true );
            $audit   = is_array( $decoded ) ? $decoded : array();
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'audit'   => is_array( $audit ) ? $audit : array(),
            ),
            200
        );
    }

    /**
     * Run the audit engine against in-memory draft fields without persisting.
     *
     * Used by the SEO drawer to recompute the score and criteria list as the
     * user edits fields, so they can see the score climb toward 100 in real
     * time. Accepts a JSON body with an `overrides` object whose keys are
     * post-meta keys (e.g., `_statute_seo_title`) and values are the draft
     * field values. The audit runs as if those meta values were stored, but
     * NO database writes happen.
     *
     * @since 1.0.0 Added so the drawer can do RankMath-style real-time scoring.
     *
     * @param WP_REST_Request $request Request with id param + JSON body.
     *
     * @return WP_REST_Response Audit-data shape, or 404 if post not found.
     */
    public function audit_preview( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );
        if ( ! get_post( $post_id ) ) {
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        $body      = $request->get_json_params();
        $overrides = is_array( $body ) && isset( $body['overrides'] ) && is_array( $body['overrides'] )
            ? $body['overrides']
            : array();

        // Hook get_post_metadata to short-circuit overridden keys with the
        // draft values for the duration of the audit. This avoids mutating
        // the database and is safe — the filter is removed in finally.
        $filter = static function ( $value, $object_id, $meta_key, $single ) use ( $post_id, $overrides ) {
            if ( $object_id !== $post_id || ! array_key_exists( $meta_key, $overrides ) ) {
                return $value;
            }
            $override = $overrides[ $meta_key ];
            // get_post_meta with $single=true returns the value directly; otherwise an array.
            return $single ? $override : array( $override );
        };

        add_filter( 'get_post_metadata', $filter, 10, 4 );
        try {
            $engine = new \StatuteSeo\Audit\AuditEngine();
            $audit  = $engine->run_quick_audit( $post_id );
        } finally {
            remove_filter( 'get_post_metadata', $filter, 10 );
        }

        return new WP_REST_Response( $audit, 200 );
    }

    /**
     * Enqueue a Statute Cloud AI optimization job for a post.
     *
     * Returns a job receipt immediately; actual results arrive via webhook.
     *
     * @since 1.0.0 Reimplemented via Statute Cloud ApiClient (removes OptimizeContentJob).
     *
     * @param WP_REST_Request $request Request with id param.
     *
     * @return WP_REST_Response
     */
    public function optimize_post( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        $post    = get_post( $post_id );
        if ( ! $post ) {
            return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
        }

        $api_client = Plugin::get_instance()->get_cloud_api();

        if ( $api_client->is_cloud_unreachable() ) {
            return new WP_REST_Response(
                array(
                    'error' => __( 'Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com.', 'statute-seo' ),
                ),
                503
            );
        }

        $context = array(
            'title'   => $post->post_title,
            'excerpt' => $post->post_excerpt,
        );

        $receipt = $api_client->optimize_post( $post_id, $context );

        if ( is_wp_error( $receipt ) ) {
            return new WP_REST_Response(
                array( 'error' => $receipt->get_error_message() ),
                503
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'queued'  => true,
                'job_id'  => $receipt->job_id,
                'message' => __( 'Optimization queued. Results will appear shortly via webhook.', 'statute-seo' ),
            ),
            202
        );
    }

    /**
     * Revert optimization by restoring pre-optimization meta from transient.
     *
     * @param WP_REST_Request $request Request with id param.
     *
     * @return WP_REST_Response
     */
    public function revert_optimization( WP_REST_Request $request ) {
        $post_id  = (int) $request->get_param( 'id' );
        $snapshot = get_transient( 'statute_seo_pre_optimize_' . $post_id );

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
     * Queue a Statute Cloud bulk optimization job for multiple posts.
     *
     * @since 1.0.0 Reimplemented via Statute Cloud ApiClient.
     *
     * @param WP_REST_Request $request Request with post_ids array.
     *
     * @return WP_REST_Response
     */
    public function bulk_optimize( WP_REST_Request $request ) {
        $post_ids = $request->get_param( 'post_ids' );
        if ( ! is_array( $post_ids ) || empty( $post_ids ) ) {
            return new WP_REST_Response( array( 'error' => 'Invalid post_ids' ), 400 );
        }

        $valid_ids = array();
        foreach ( $post_ids as $id ) {
            $id = (int) $id;
            if ( $id > 0 && get_post( $id ) ) {
                $valid_ids[] = $id;
            }
        }

        if ( empty( $valid_ids ) ) {
            return new WP_REST_Response( array( 'error' => 'No valid post IDs provided' ), 400 );
        }

        $api_client = Plugin::get_instance()->get_cloud_api();

        if ( $api_client->is_cloud_unreachable() ) {
            return new WP_REST_Response(
                array( 'error' => __( 'Statute Cloud unreachable — retry in 5 min.', 'statute-seo' ) ),
                503
            );
        }

        $receipt = $api_client->bulk_optimize( $valid_ids );

        if ( is_wp_error( $receipt ) ) {
            return new WP_REST_Response(
                array( 'error' => $receipt->get_error_message() ),
                503
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'queued'  => count( $valid_ids ),
                'job_id'  => $receipt->job_id,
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
            $raw_audit  = get_post_meta( $post->ID, '_statute_seo_audit_data', true );
            $audit_data = is_string( $raw_audit ) && '' !== $raw_audit
                ? json_decode( $raw_audit, true )
                : ( is_array( $raw_audit ) ? $raw_audit : null );

            $score      = (int) get_post_meta( $post->ID, '_statute_seo_score', true );
            $audited_at = 0;

            if ( is_array( $audit_data ) ) {
                if ( isset( $audit_data['score'] ) && (int) $audit_data['score'] > 0 ) {
                    $score = (int) $audit_data['score'];
                }
                $audited_at = isset( $audit_data['audited_at'] ) ? (int) $audit_data['audited_at'] : 0;
            }

            $seo_title = get_post_meta( $post->ID, '_statute_seo_title', true );
            $meta_desc = get_post_meta( $post->ID, '_statute_seo_meta_description', true );
            $keywords  = get_post_meta( $post->ID, '_statute_seo_focus_keywords', true );
            $optimized = (bool) $seo_title;

            $focus_keywords_str = '';
            if ( is_array( $keywords ) ) {
                $focus_keywords_str = implode( ', ', $keywords );
            } elseif ( is_string( $keywords ) && '' !== $keywords ) {
                $focus_keywords_str = $keywords;
            }
            $rows[] = array(
                'id'              => $post->ID,
                'title'           => $post->post_title,
                'type'            => $post->post_type,
                'seoScore'        => $score,
                'seoTitle'        => is_string( $seo_title ) ? $seo_title : '',
                'metaDescription' => is_string( $meta_desc ) ? $meta_desc : '',
                'focusKeywords'   => $focus_keywords_str,
                'optimized'       => $optimized ? 'Yes' : 'No',
                'auditedAt'       => $audited_at,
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
     * Uses the v1.7 audit shape: reads score and auditedAt from
     * _statute_seo_audit_data. The legacy _statute_seo_last_audit meta is
     * no longer read — auditedAt is the canonical timestamp.
     *
     * @since 1.0.0 Updated to use auditedAt from _statute_seo_audit_data.
     *
     * @param WP_Post $post Post object.
     *
     * @return array<string, mixed>
     */
    private function format_post( $post ) {
        $raw_audit  = get_post_meta( $post->ID, '_statute_seo_audit_data', true );
        $audit_data = is_string( $raw_audit ) && '' !== $raw_audit
            ? json_decode( $raw_audit, true )
            : ( is_array( $raw_audit ) ? $raw_audit : null );

        $seo_score  = (int) get_post_meta( $post->ID, '_statute_seo_score', true );
        $audited_at = 0;

        if ( is_array( $audit_data ) ) {
            if ( isset( $audit_data['score'] ) && (int) $audit_data['score'] > 0 ) {
                $seo_score = (int) $audit_data['score'];
            }
            $audited_at = isset( $audit_data['audited_at'] ) ? (int) $audit_data['audited_at'] : 0;
        }

        return array(
            'id'        => $post->ID,
            'title'     => $post->post_title,
            'type'      => $post->post_type,
            'date'      => $post->post_date,
            'seoScore'  => $seo_score,
            'auditedAt' => $audited_at,
            'optimized' => (bool) get_post_meta( $post->ID, '_statute_seo_title', true ),
            'seoTitle'  => $this->non_empty_string( get_post_meta( $post->ID, '_statute_seo_title', true ) ),
            'metaDesc'  => $this->non_empty_string( get_post_meta( $post->ID, '_statute_seo_meta_description', true ) ),
            'keywords'  => $this->non_empty_string( get_post_meta( $post->ID, '_statute_seo_focus_keywords', true ) ),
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

    /**
     * Helper that returns a value only when it's a non-empty string.
     *
     * Used to safely surface single-string post meta values (titles, descriptions,
     * keywords) in REST responses without using disallowed short ternaries.
     *
     * @since 1.0.0 Added to satisfy WordPress phpcs short-ternary rule.
     *
     * @param mixed $value The candidate value.
     *
     * @return string Either the original string or empty string.
     */
    private function non_empty_string( $value ): string {
        if ( is_string( $value ) && '' !== $value ) {
            return $value;
        }
        return '';
    }
}
