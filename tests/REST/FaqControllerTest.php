<?php
/**
 * Tests for FaqController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\FaqController;
use WP_REST_Request;

/**
 * Covers who may use the FAQ generator routes.
 *
 * @covers \StatuteSeo\REST\FaqController
 */
class FaqControllerTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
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
     * A request for a post ID.
     *
     * @param int $post_id Post ID.
     *
     * @return WP_REST_Request Request double.
     */
    private function request( int $post_id ): WP_REST_Request {
        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'post_id' )->willReturn( $post_id );
        return $request;
    }

    /**
     * Permission follows edit_post on the requested post, with no module gate.
     *
     * @return void
     */
    public function test_permission_requires_edit_post_on_the_post(): void {
        Functions\expect( 'current_user_can' )->twice()->with( 'edit_post', 5 )->andReturn( true, false );

        $controller = new FaqController();

        $this->assertTrue( $controller->check_permission( $this->request( 5 ) ) );
        $this->assertFalse( $controller->check_permission( $this->request( 5 ) ) );
    }

    /**
     * A missing post ID is refused without a capability check.
     *
     * @return void
     */
    public function test_permission_refuses_missing_post(): void {
        Functions\expect( 'current_user_can' )->never();

        $this->assertFalse( ( new FaqController() )->check_permission( $this->request( 0 ) ) );
    }
}
