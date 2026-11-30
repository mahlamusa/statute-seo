<?php
/**
 * Tests for per-post permission checks on AI optimize.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\BulkActions;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Optimize\OptimizePreview;
use StatuteSeo\REST\OptimizeController;
use StatuteSeo\Services\BulkOptimizeService;
use WP_Error;
use WP_Post;
use WP_REST_Request;

/**
 * Covers that a user with the optimizer capability (e.g. an author) cannot
 * optimize, preview or revert someone else's post.
 *
 * @covers \StatuteSeo\REST\OptimizeController
 * @covers \StatuteSeo\Optimize\OptimizePreview
 * @covers \StatuteSeo\Services\BulkOptimizeService
 * @covers \StatuteSeo\Admin\BulkActions
 */
class OptimizePermissionsTest extends TestCase {

    /**
     * Set up Brain\Monkey: post 5 is the user's own, post 9 belongs to someone else.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( '__' )->returnArg();
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                $post     = new WP_Post();
                $post->ID = (int) $id;
                return $post;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = 0 ) {
                if ( 'edit_post' === $cap ) {
                    return 5 === (int) $id;
                }
                return 'statute_seo_optimizer' === $cap;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A request for a post.
     *
     * @param int $id Post ID.
     *
     * @return WP_REST_Request Request.
     */
    private function request( int $id ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'id', $id );
        $request->set_param( 'groups', array( 'seo_title' ) );
        return $request;
    }

    /**
     * Optimize, revert and status refuse someone else's post with 403.
     *
     * @return void
     */
    public function test_single_post_endpoints_require_edit_post(): void {
        $controller = new OptimizeController();

        $this->assertSame( 403, $controller->optimize_post( $this->request( 9 ) )->get_status() );
        $this->assertSame( 403, $controller->revert_optimization( $this->request( 9 ) )->get_status() );
        $this->assertSame( 403, $controller->optimize_status( $this->request( 9 ) )->get_status() );
    }

    /**
     * The preview only counts posts the user may edit.
     *
     * @return void
     */
    public function test_preview_skips_posts_the_user_cannot_edit(): void {
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_post_meta' )->justReturn( '{"criteria":{"basic":[{"id":"seo_title_length","status":"fail"}]}}' );
        Functions\when( 'get_post_field' )->justReturn( '<p>Text only.</p>' );

        $counts = ( new OptimizePreview() )->counts( array( 5, 9 ), true )['posts'];

        $this->assertSame( array( 5 ), array_keys( $counts ) );
        $this->assertSame( 1, $counts[5]['seo_title'] );
    }

    /**
     * Bulk optimize skips posts the user may not edit and never sends them.
     *
     * @return void
     */
    public function test_bulk_skips_posts_the_user_cannot_edit(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )->never();

        $result = ( new BulkOptimizeService( $api ) )->queue( array( 9 ), 3, array( 'seo_title' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'no_valid_posts', $result->get_error_code() );
    }

    /**
     * Bulk optimize answers a missing post ID exactly as a post the user may not edit, and never sends it.
     *
     * @return void
     */
    public function test_bulk_answers_a_missing_post_like_an_uneditable_one(): void {
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                if ( 404 === (int) $id ) {
                    return null;
                }
                $post     = new WP_Post();
                $post->ID = (int) $id;
                return $post;
            }
        );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )->never();
        $service = new BulkOptimizeService( $api );

        $this->assertEquals( $service->queue( array( 9 ), 3, array( 'seo_title' ) ), $service->queue( array( 404 ), 3, array( 'seo_title' ) ) );
    }

    /**
     * The Posts-list bulk action needs the optimizer capability.
     *
     * @return void
     */
    public function test_bulk_action_requires_optimizer_capability(): void {
        Functions\when( 'current_user_can' )->justReturn( false );
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        $stored = null;
        Functions\when( 'set_transient' )->alias(
            static function ( $key, $value ) use ( &$stored ) {
                $stored = $value;
                return true;
            }
        );

        Functions\expect( 'get_post_type_object' )->with( 'page' )->andReturn(
            (object) array(
                'labels' => (object) array(
                    'singular_name' => 'Page',
                    'name'          => 'Pages',
                ),
            )
        );
        global $typenow;
        $typenow = 'page'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The listed post type of the screen under test.

        ( new BulkActions() )->handle_bulk_action( 'edit.php', BulkActions::ACTION_OPTIMIZE, array( 5 ) );
        $typenow = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the screen under test.

        $this->assertSame( 'error', $stored['type'] );
        $this->assertSame( 'You are not allowed to optimize Pages with AI.', $stored['message'] );
    }
}
