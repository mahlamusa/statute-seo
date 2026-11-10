<?php
/**
 * Tests for InternalLinksController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\InternalLinksController;
use WP_REST_Request;

/**
 * Covers the permission checks of the internal link suggestion routes.
 *
 * @covers \StatuteSeo\REST\InternalLinksController
 */
class InternalLinksControllerTest extends TestCase {

    /**
     * Capabilities the current user has, as "capability:post ID".
     *
     * @var string[]
     */
    private array $caps = array();

    /**
     * Set up Brain\Monkey and a capability stub.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->caps = array( 'edit_post:5', 'read_post:7' );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap, $post_id ) {
                return in_array( $cap . ':' . $post_id, $this->caps, true );
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Request with a source and target post.
     *
     * @param int $post_id        Source post ID.
     * @param int $target_post_id Target post ID.
     *
     * @return WP_REST_Request Request.
     */
    private function request( int $post_id, int $target_post_id ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'post_id', $post_id );
        $request->set_param( 'target_post_id', $target_post_id );
        return $request;
    }

    /**
     * Every route needs edit access to the source post.
     *
     * @return void
     */
    public function test_permission_requires_editing_the_post(): void {
        $controller = new InternalLinksController();

        $this->assertTrue( $controller->check_permission( $this->request( 5, 7 ) ) );
        $this->assertFalse( $controller->check_permission( $this->request( 6, 7 ) ) );
        $this->assertFalse( $controller->check_permission( $this->request( 0, 7 ) ) );
    }

    /**
     * Inserting also needs read access to the target.
     *
     * @return void
     */
    public function test_insert_permission_requires_reading_the_target(): void {
        $controller = new InternalLinksController();

        $this->assertTrue( $controller->check_insert_permission( $this->request( 5, 7 ) ) );
        $this->assertFalse( $controller->check_insert_permission( $this->request( 5, 8 ) ) );
        $this->assertFalse( $controller->check_insert_permission( $this->request( 6, 7 ) ) );
        $this->assertFalse( $controller->check_insert_permission( $this->request( 5, 0 ) ) );
    }
}
