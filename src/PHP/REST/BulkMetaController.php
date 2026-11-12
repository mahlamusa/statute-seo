<?php
/**
 * Bulk SEO titles and descriptions REST endpoints.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Admin\BulkActions;
use StatuteSeo\BulkMeta\BulkMetaApplier;
use StatuteSeo\BulkMeta\BulkMetaFields;
use StatuteSeo\BulkMeta\BulkMetaSelector;
use StatuteSeo\BulkMeta\BulkMetaService;
use StatuteSeo\BulkMeta\BulkMetaSuggestions;
use StatuteSeo\BulkMeta\SuggestionRecheck;
use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Optimize\BulkProgress;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for bulk SEO titles and meta descriptions: preview with the
 * posts and fields a run covers, queue a run, and the review list with
 * per-post accept and reject.
 *
 * Used by the Posts list bulk action and the AI page tool. Open to the
 * Statute SEO optimizer capability or manage_options; every endpoint only
 * acts on posts the user may edit. Progress and cancel use the shared bulk
 * status routes of the optimize controller.
 *
 * @since 1.0.0
 */
class BulkMetaController {

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        $scope = array(
            'fields' => array(
                'type'     => 'array',
                'items'    => array(
                    'type' => 'string',
                    'enum' => BulkMetaFields::keys(),
                ),
                'required' => true,
            ),
            'mode'   => array(
                'type'     => 'string',
                'enum'     => BulkMetaFields::modes(),
                'required' => true,
            ),
        );
        $ids   = array(
            'type'  => 'array',
            'items' => array( 'type' => 'integer' ),
        );

        $this->route(
            '/bulk-meta/preview',
            WP_REST_Server::CREATABLE,
            'preview',
            array_merge(
                $scope,
                array(
                    'post_ids'  => $ids,
                    'post_type' => array( 'type' => 'string' ),
                    'offset'    => array(
                        'type'    => 'integer',
                        'minimum' => 0,
                        'default' => 0,
                    ),
                )
            )
        );
        $this->route( '/bulk-meta', WP_REST_Server::CREATABLE, 'queue', array_merge( $scope, array( 'post_ids' => array_merge( $ids, array( 'required' => true ) ) ) ) );
        $this->route( '/bulk-meta/post-types', WP_REST_Server::READABLE, 'post_types' );
        $this->route(
            '/bulk-meta/suggestions',
            WP_REST_Server::READABLE,
            'suggestions',
            array(
                'page' => array(
                    'type'    => 'integer',
                    'minimum' => 1,
                    'default' => 1,
                ),
            )
        );

        $index = array(
            'type'    => 'integer',
            'minimum' => -1,
            'default' => -1,
        );
        $this->route(
            '/bulk-meta/suggestions/(?P<id>\d+)',
            WP_REST_Server::CREATABLE,
            'accept',
            array(
                'title'       => $index,
                'description' => $index,
            )
        );
        $this->route( '/bulk-meta/suggestions/(?P<id>\d+)', WP_REST_Server::DELETABLE, 'reject' );
    }

    /**
     * The posts a run would cover and how many need each field.
     *
     * Takes the selected posts (Posts list) or a post type whose posts are
     * scanned one batch at a time from `offset` (AI page). The cost estimate
     * is the post count times the per-post price from the cloud context, so
     * it never waits on the cloud.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with fields, mode and post_ids, or post_type and offset.
     *
     * @return WP_REST_Response Eligible post IDs, field counts, whether the batch limit cut the list, how many posts
     *                          have no stored audit yet (their filled-in fields were not checked; an audit is queued),
     *                          and for a post type the batch offset and where the next batch starts (null at the end).
     */
    public function preview( WP_REST_Request $request ): WP_REST_Response {
        $selector  = new BulkMetaSelector();
        $fields    = BulkMetaFields::sanitize( $request->get_param( 'fields' ) );
        $mode      = (string) $request->get_param( 'mode' );
        $post_type = sanitize_key( (string) $request->get_param( 'post_type' ) );
        $paging    = array();
        if ( '' !== $post_type ) {
            if ( ! in_array( $post_type, BulkActions::get_post_types(), true ) ) {
                return new WP_REST_Response( array( 'message' => __( 'SEO is not enabled for this post type.', 'statute-seo' ) ), 400 );
            }
            $offset   = max( 0, (int) $request->get_param( 'offset' ) );
            $page     = $selector->select_page( $post_type, $offset, $fields, $mode );
            $selected = $page['selected'];
            $paging   = array(
                'offset'      => $offset,
                'next_offset' => $page['next_offset'],
            );
        } else {
            $selected = $selector->select( array_map( 'intval', (array) $request->get_param( 'post_ids' ) ), $fields, $mode );
        }

        $counts = array_fill_keys( BulkMetaFields::keys(), 0 );
        foreach ( $selected as $fields ) {
            foreach ( $fields as $field ) {
                ++$counts[ $field ];
            }
        }

        return new WP_REST_Response(
            array_merge(
                array(
                    'post_ids'    => array_keys( $selected ),
                    'counts'      => $counts,
                    'limited'     => count( $selected ) >= BulkMetaSelector::MAX_POSTS,
                    'max_posts'   => BulkMetaSelector::MAX_POSTS,
                    'not_audited' => count( $selector->not_audited() ),
                ),
                $paging
            ),
            200
        );
    }

    /**
     * Post types the AI page tool can pick posts from: those with SEO enabled.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response Items with the post type name and plural label.
     */
    public function post_types(): WP_REST_Response {
        $items = array();
        foreach ( BulkActions::get_post_types() as $name ) {
            $object = get_post_type_object( $name );
            if ( null !== $object ) {
                $items[] = array(
                    'name'  => $name,
                    'label' => (string) $object->labels->name,
                );
            }
        }

        return new WP_REST_Response( array( 'items' => $items ), 200 );
    }

    /**
     * Queue a run and start tracking its progress for the current user.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with post_ids, fields and mode.
     *
     * @return WP_REST_Response 202 with the batch ID and counts, or the mapped cloud error.
     */
    public function queue( WP_REST_Request $request ): WP_REST_Response {
        $user_id = get_current_user_id();
        $result  = ( new BulkMetaService() )->queue(
            array_map( 'intval', (array) $request->get_param( 'post_ids' ) ),
            $user_id,
            (array) $request->get_param( 'fields' ),
            (string) $request->get_param( 'mode' )
        );
        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }

        ( new BulkProgress() )->start( $user_id, $result['receipt'], BulkProgress::KIND_META );

        return new WP_REST_Response(
            array(
                'batch_id'    => $result['receipt']->batch_id,
                'queued'      => $result['queued'],
                'skipped'     => $result['skipped'],
                'in_progress' => $result['in_progress'],
                'not_audited' => $result['not_audited'],
            ),
            202
        );
    }

    /**
     * One page of the posts with suggestions waiting for review.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the page number.
     *
     * @return WP_REST_Response Items (post ID, title, edit link and each field's current value and options), the page
     *                          number and whether a later page has posts.
     */
    public function suggestions( WP_REST_Request $request ): WP_REST_Response {
        $store = new BulkMetaSuggestions();
        $page  = max( 1, (int) $request->get_param( 'page' ) );
        $found = $store->pending_page( $page );
        $items = array();
        foreach ( $found['ids'] as $post_id ) {
            $suggestion = $store->get( $post_id );
            if ( null === $suggestion ) {
                continue;
            }
            $items[] = array(
                'post_id'   => $post_id,
                'title'     => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
                'edit_link' => (string) get_edit_post_link( $post_id, 'raw' ),
                'fields'    => $suggestion['fields'],
            );
        }

        return new WP_REST_Response(
            array(
                'items'    => $items,
                'page'     => $page,
                'has_more' => $found['has_more'],
            ),
            200
        );
    }

    /**
     * Accept a post's suggestions: write the chosen option of each field and clear the rest.
     *
     * An index of -1 leaves that field unchanged. Only stored options can be
     * written, so every accepted value passed the field's audit checks. The
     * chosen values are checked again first: when a field was edited or the
     * focus keyword changed since the suggestions arrived, nothing is written,
     * that field's suggestions are dropped (so a new run can write fresh ones)
     * and a 409 `suggestion_stale` error is returned.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id and the chosen title and description option indexes.
     *
     * @return WP_REST_Response The values written, or an error.
     */
    public function accept( WP_REST_Request $request ): WP_REST_Response {
        $post_id    = (int) $request->get_param( 'id' );
        $store      = new BulkMetaSuggestions();
        $suggestion = $this->editable_suggestion( $post_id, $store );
        if ( $suggestion instanceof WP_REST_Response ) {
            return $suggestion;
        }

        $values = array();
        foreach ( $suggestion['fields'] as $field => $entry ) {
            $index = (int) $request->get_param( $field );
            if ( $index < 0 ) {
                continue;
            }
            if ( ! isset( $entry['options'][ $index ] ) ) {
                return new WP_REST_Response( array( 'message' => __( 'That suggestion is no longer available.', 'statute-seo' ) ), 400 );
            }
            $values[ $field ] = $entry['options'][ $index ];
        }

        $stale = ( new SuggestionRecheck() )->stale_fields( $post_id, $suggestion['fields'], $values );
        if ( ! empty( $stale ) ) {
            $store->forget_fields( $post_id, $stale );
            return new WP_REST_Response(
                array(
                    'code'    => 'suggestion_stale',
                    'message' => __( 'This post changed after the suggestions were written (the field was edited or the focus keyword changed), so nothing was saved and the outdated suggestions were removed. Run titles and descriptions again for this post to get new ones.', 'statute-seo' ),
                ),
                409
            );
        }

        ( new BulkMetaApplier() )->apply( $post_id, $values );
        $store->delete( $post_id );

        return new WP_REST_Response( array( 'applied' => $values ), 200 );
    }

    /**
     * Reject a post's suggestions without changing the post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id.
     *
     * @return WP_REST_Response Success, or an error.
     */
    public function reject( WP_REST_Request $request ): WP_REST_Response {
        $post_id    = (int) $request->get_param( 'id' );
        $store      = new BulkMetaSuggestions();
        $suggestion = $this->editable_suggestion( $post_id, $store );
        if ( $suggestion instanceof WP_REST_Response ) {
            return $suggestion;
        }

        $store->delete( $post_id );

        return new WP_REST_Response( array( 'rejected' => true ), 200 );
    }

    /**
     * Permission callback: the Statute SEO optimizer capability or manage_options.
     *
     * @since 1.0.0
     *
     * @return bool True when allowed.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * A post's stored suggestions, when the current user may edit the post.
     *
     * @since 1.0.0
     *
     * @param int                 $post_id Post ID.
     * @param BulkMetaSuggestions $store   Suggestion store.
     *
     * @return array{created_at: int, fields: array<string, array{current: string, options: string[]}>}|WP_REST_Response Suggestions, or a 403 / 404 response.
     */
    private function editable_suggestion( int $post_id, BulkMetaSuggestions $store ): array|WP_REST_Response {
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return new WP_REST_Response( array( 'message' => __( 'You are not allowed to edit this post.', 'statute-seo' ) ), 403 );
        }
        $suggestion = $store->get( $post_id );
        if ( null === $suggestion ) {
            return new WP_REST_Response( array( 'message' => __( 'No suggestions are waiting for this post.', 'statute-seo' ) ), 404 );
        }
        return $suggestion;
    }

    /**
     * Register one route on this controller.
     *
     * @since 1.0.0
     *
     * @param string                              $path     Route path.
     * @param string                              $methods  HTTP methods.
     * @param string                              $callback Method name on this controller.
     * @param array<string, array<string, mixed>> $args     Route arguments.
     *
     * @return void
     */
    private function route( string $path, string $methods, string $callback, array $args = array() ): void {
        register_rest_route(
            'statute-seo/v1',
            $path,
            array(
                'methods'             => $methods,
                'callback'            => array( $this, $callback ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => $args,
            )
        );
    }
}
