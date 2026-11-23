<?php
namespace StatuteSeo\REST;

use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Utils\Logger;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Services\LinkExtractor;
use StatuteSeo\Services\PostAccess;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Services\ScoreSortQuery;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for content (posts) listing and audit.
 *
 * AI optimize endpoints live in {@see OptimizeController}.
 *
 * @since 1.0.0
 */
class ContentController {

    /**
     * Posts a page of the posts list has when the request names no page size.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PER_PAGE = 50;

    /**
     * Most posts a page of the posts list may have.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_PER_PAGE = 100;

    /**
     * Register posts and post action routes.
     *
     * The routes for one post check access to that post: reading needs
     * {@see check_read_permission()}, auditing {@see check_edit_permission()}.
     *
     * @since 1.0.0
     *
     * @return void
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
                    'per_page'            => array(
                        'type'    => 'integer',
                        'default' => self::PER_PAGE,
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
                'permission_callback' => array( $this, 'check_read_permission' ),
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
                'permission_callback' => array( $this, 'check_read_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/audit-details',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_audit_details' ),
                'permission_callback' => array( $this, 'check_read_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/audit',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'audit_post' ),
                'permission_callback' => array( $this, 'check_edit_permission' ),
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
                'permission_callback' => array( $this, 'check_edit_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/links',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_post_links' ),
                'permission_callback' => array( $this, 'check_read_permission' ),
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
     * Leaves out the posts whose SEO data the user may not read, in the
     * query where it can so pages stay full. A page has `per_page` posts,
     * 50 by default and at most 100. The answer has no total or page count.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with filter/sort params.
     *
     * @return WP_REST_Response
     */
    public function get_posts( WP_REST_Request $request ) {
        $page     = max( 1, (int) $request->get_param( 'page' ) );
        $per_page = min( self::MAX_PER_PAGE, max( 1, (int) $request->get_param( 'per_page' ) ) );

        $query_args                   = $this->build_query_args( $request );
        $query_args['posts_per_page'] = $per_page;
        $query_args['paged']          = $page;
        $query_args['no_found_rows']  = true;

        $query = new WP_Query( $query_args );

        $posts = array();
        foreach ( $this->readable( $query->posts ) as $post ) {
            $posts[] = $this->format_post( $post );
        }

        return new WP_REST_Response( array( 'posts' => $posts ), 200 );
    }

    /**
     * Get a single post with SEO data.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id param.
     *
     * @return WP_REST_Response
     */
    public function get_post( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        return new WP_REST_Response( $this->format_post( get_post( $post_id ) ), 200 );
    }

    /**
     * Get detailed link counts and lists for a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id param.
     *
     * @return WP_REST_Response
     */
    public function get_post_links( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        $post    = get_post( $post_id );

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
     * @since 1.0.0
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
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id param.
     *
     * @return WP_REST_Response
     */
    public function get_audit_details( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );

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
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id param.
     *
     * @return WP_REST_Response
     */
    public function audit_post( WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'id' );
        $async   = (bool) $request->get_param( 'async' );

        if ( $async ) {
            JobDispatcher::async( new RunAuditJob( $post_id ) );
            Logger::log( 'audit_request', 'queued', array( 'post_id' => $post_id ) );
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'queued'  => true,
                    'message' => __( 'Audit queued. Local results will appear shortly; AI results when the service calls back.', 'statute-seo' ),
                ),
                202
            );
        }

        ( new RunAuditJob() )->handle( $post_id );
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
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id param + JSON body.
     *
     * @return WP_REST_Response Audit-data shape.
     */
    public function audit_preview( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );

        $body      = $request->get_json_params();
        $overrides = is_array( $body ) && isset( $body['overrides'] ) && is_array( $body['overrides'] )
            ? $body['overrides']
            : array();

        // Hook get_post_metadata to short-circuit overridden keys with the
        // draft values for the duration of the audit. This avoids mutating
        // the database and is safe — the filter is removed in finally.
        $filter = static function ( $value, $object_id, $meta_key ) use ( $post_id, $overrides ) {
            if ( $object_id !== $post_id || ! array_key_exists( $meta_key, $overrides ) ) {
                return $value;
            }
            // WordPress returns the first element of the filtered array for a
            // single read, so the value is always wrapped: an array value such
            // as an empty list would otherwise be read at index 0 and warn.
            return array( $overrides[ $meta_key ] );
        };

        add_filter( 'get_post_metadata', $filter, 10, 3 );
        try {
            $engine = new AuditEngine();
            $audit  = $engine->run_quick_audit( $post_id );
        } finally {
            remove_filter( 'get_post_metadata', $filter, 10 );
        }

        return new WP_REST_Response( $audit, 200 );
    }

    /**
     * Export filtered posts as JSON (client builds CSV).
     *
     * Leaves out the posts whose SEO data the user may not read.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with filter params.
     *
     * @return WP_REST_Response
     */
    public function export_posts( WP_REST_Request $request ) {
        $query_args                   = $this->build_query_args( $request );
        $query_args['posts_per_page'] = -1; // All matching posts.
        $query_args['paged']          = 1;

        $query = new WP_Query( $query_args );
        $rows  = array();

        foreach ( $this->readable( $query->posts ) as $post ) {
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
     * The score sort ({@see ScoreSortQuery}) keeps the posts without a
     * score, as the core posts list and the knowledge base Articles list do.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with filter params.
     *
     * @return array WP_Query arguments.
     */
    private function build_query_args( WP_REST_Request $request ): array {
        $post_types = TrackedPostTypes::get();

        // Filter by specific post type if provided.
        $filter_type = sanitize_text_field( $request->get_param( 'post_type' ) );
        if ( $filter_type && in_array( $filter_type, $post_types, true ) ) {
            $post_types = array( $filter_type );
        }

        $args = array(
            'post_type'   => $post_types,
            'post_status' => 'publish',
        );

        // Leave out password protected posts the user may not read in the
        // query itself, so a page is not shorter for a post they cannot see.
        // The list is built per post with the read capability check, which a
        // password or author condition in SQL cannot match, and is only
        // looked up for users who cannot edit others' posts, so it stays small.
        $hidden = PostAccess::hidden_password_post_ids( $post_types );
        if ( ! empty( $hidden ) ) {
            $args['post__not_in'] = $hidden; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Small per-user list that needs the per-post capability check above.
        }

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
            $args = ScoreSortQuery::apply( $args, $order );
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
     * @since 1.0.0
     *
     * @param WP_Post $post Post object.
     *
     * @return array<string, mixed> Post row; `canEdit` tells whether the user may edit the post.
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
            'canEdit'   => PostAccess::can_edit( $post->ID ),
        );
    }

    /**
     * The posts of a list whose SEO data the current user may read.
     *
     * The query already leaves out other users' password protected posts
     * ({@see PostAccess::hidden_password_post_ids()}); this is the backstop,
     * for example for a tracked post type the public cannot view.
     *
     * @since 1.0.0
     *
     * @param WP_Post[] $posts Posts from the query.
     *
     * @return WP_Post[] Readable posts, in the same order.
     */
    private function readable( array $posts ): array {
        return array_values(
            array_filter(
                $posts,
                static function ( WP_Post $post ): bool {
                    return PostAccess::can_read( $post->ID );
                }
            )
        );
    }

    /**
     * Permission callback; allows the granular Statute SEO optimizer cap or manage_options.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Permission callback for the routes that read the SEO data of one post.
     *
     * Needs the optimizer capability or manage_options, and read access to
     * the post ({@see PostAccess::can_read()}). A post ID that does not exist
     * is refused the same way as a post the user may not read.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the post ID.
     *
     * @return bool True when the user may read the post's SEO data.
     */
    public function check_read_permission( WP_REST_Request $request ): bool {
        return $this->check_permission( $request ) && PostAccess::can_read( (int) $request->get_param( 'id' ) );
    }

    /**
     * Permission callback for the routes that audit one post.
     *
     * Needs the optimizer capability or manage_options, and `edit_post` on
     * the post. A post ID that does not exist is refused the same way as a
     * post the user may not edit.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the post ID.
     *
     * @return bool True when the user may audit the post.
     */
    public function check_edit_permission( WP_REST_Request $request ): bool {
        return $this->check_permission( $request ) && PostAccess::can_edit( (int) $request->get_param( 'id' ) );
    }

    /**
     * Helper that returns a value only when it's a non-empty string.
     *
     * Used to safely surface single-string post meta values (titles, descriptions,
     * keywords) in REST responses without using disallowed short ternaries.
     *
     * @since 1.0.0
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
