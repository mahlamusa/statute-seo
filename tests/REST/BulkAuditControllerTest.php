<?php
/**
 * Tests for BulkAuditController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey\Functions;
use StatuteSeo\REST\BulkAuditController;
use StatuteSeo\Tests\Integrations\LicensioKb\LicensioKbTestCase;
use WP_Error;
use WP_REST_Request;

/**
 * The bulk audit route queues one audit job per tracked post the user may edit.
 *
 * Extends the Licensio KB test case for its settings and post type stubs,
 * which TrackedPostTypes reads.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\BulkAuditController
 * @covers \StatuteSeo\Services\BulkAuditService
 */
class BulkAuditControllerTest extends LicensioKbTestCase {

    /**
     * Audit jobs queued, as post IDs.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private array $queued = array();

    /**
     * Stub the WP helpers the route uses and record queued jobs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->queued = array();

        Functions\when( 'absint' )->alias(
            static function ( $value ): int {
                return abs( (int) $value );
            }
        );
        Functions\when( '_prime_post_caches' )->justReturn( null );
        Functions\when( 'rest_authorization_required_code' )->justReturn( 403 );
        Functions\when( 'as_enqueue_async_action' )->alias(
            function ( $hook, $args ) {
                $this->queued[] = $args[0];
                return 1;
            }
        );
    }

    /**
     * A request with these post IDs.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $post_ids Post IDs.
     *
     * @return WP_REST_Request The request.
     */
    private function request( array $post_ids ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'post_ids', $post_ids );
        return $request;
    }

    /**
     * The route takes at most MAX_POSTS IDs, as a POST under statute-seo/v1.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_the_route(): void {
        $registered = array();
        Functions\expect( 'register_rest_route' )->once()->andReturnUsing(
            function ( $rest_namespace, $route, $args ) use ( &$registered ) {
                $registered = array( $rest_namespace, $route, $args );
            }
        );

        ( new BulkAuditController() )->register_routes();

        $this->assertSame( 'statute-seo/v1', $registered[0] );
        $this->assertSame( '/posts/bulk-audit', $registered[1] );
        $this->assertSame( 'POST', $registered[2]['methods'] );
        $this->assertSame( BulkAuditController::MAX_POSTS, $registered[2]['args']['post_ids']['maxItems'] );
        $this->assertTrue( $registered[2]['args']['post_ids']['required'] );
    }

    /**
     * A user who may edit the first post is allowed without checking the rest.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_allows_users_who_may_edit_every_post(): void {
        Functions\expect( 'current_user_can' )->once()->with( 'edit_post', 4 )->andReturn( true );

        $this->assertTrue( ( new BulkAuditController() )->check_permission( $this->request( array( 4, '9', 4 ) ) ) );
    }

    /**
     * A user who may edit some of the posts is allowed; the rest are skipped when queued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_allows_users_who_may_edit_some_of_the_posts(): void {
        $this->can_edit_all_but( array( 9 ) );

        $this->assertTrue( ( new BulkAuditController() )->check_permission( $this->request( array( 9, 4 ) ) ) );
    }

    /**
     * A user who may edit none of the posts is refused.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refuses_when_no_post_is_editable(): void {
        $this->can_edit_all_but( array( 4, 9 ) );

        $result = ( new BulkAuditController() )->check_permission( $this->request( array( 4, 9 ) ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'rest_forbidden', $result->get_error_code() );
        $this->assertSame( 403, $result->get_error_data()['status'] );
    }

    /**
     * Each tracked post gets one audit job; untracked and unknown posts are skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queues_one_audit_per_tracked_post(): void {
        $this->can_edit_all_but( array() );
        $this->track_types();

        $response = ( new BulkAuditController() )->queue( $this->request( array( 4, 9, 12, 404, 4 ) ) );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame(
            array(
                'queued'  => 2,
                'skipped' => 2,
            ),
            $response->get_data()
        );
        $this->assertSame( array( 4, 9 ), $this->queued );
    }

    /**
     * A mixed selection queues the editable posts and counts the rest as skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queues_only_the_editable_posts_of_a_mixed_selection(): void {
        $this->can_edit_all_but( array( 9 ) );
        $this->track_types();

        $response = ( new BulkAuditController() )->queue( $this->request( array( 4, 9, 7 ) ) );

        $this->assertSame(
            array(
                'queued'  => 2,
                'skipped' => 1,
            ),
            $response->get_data()
        );
        $this->assertSame( array( 4, 7 ), $this->queued );
    }

    /**
     * A forbidden post, an untracked post and an unknown ID give the same counts, so the route does not tell which posts exist.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_counts_forbidden_untracked_and_unknown_ids_alike(): void {
        $this->can_edit_all_but( array( 9 ) );
        $this->track_types();

        $bodies = array();
        foreach ( array( 9, 12, 404 ) as $other ) {
            $bodies[] = ( new BulkAuditController() )->queue( $this->request( array( 4, $other ) ) )->get_data();
        }

        $expected = array(
            'queued'  => 1,
            'skipped' => 1,
        );
        $this->assertSame( array( $expected, $expected, $expected ), $bodies );
    }

    /**
     * Let the user edit every post but these.
     *
     * @since 1.0.0
     *
     * @param int[] $forbidden Post IDs the user may not edit.
     *
     * @return void
     */
    private function can_edit_all_but( array $forbidden ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $post_id ) use ( $forbidden ): bool {
                return 'edit_post' === $cap && ! in_array( $post_id, $forbidden, true );
            }
        );
    }

    /**
     * Track posts and KB articles, and give the test posts their types.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function track_types(): void {
        $this->track( array( 'post', 'licensio_article' ) );
        Functions\when( 'get_post_type' )->alias(
            static function ( $post_id ) {
                return array(
                    4  => 'licensio_article',
                    7  => 'licensio_article',
                    9  => 'post',
                    12 => 'attachment',
                )[ $post_id ] ?? false;
            }
        );
    }
}
