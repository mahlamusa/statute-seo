<?php
/**
 * Tests that the per-post optimize routes do not tell whether a post exists.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\OptimizeController;
use StatuteSeo\Tests\Support\PostAccessFixture;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Optimizing or reverting a post that does not exist is refused the same way
 * as a post the user may not edit.
 *
 * @covers \StatuteSeo\REST\OptimizeController
 * @since 1.0.0
 */
class OptimizeControllerPostAccessTest extends TestCase {

    use PostAccessFixture;

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A nonexistent post gets the same 403 as another author's draft.
     *
     * @since 1.0.0
     *
     * @dataProvider handlers
     *
     * @param string $handler Controller method.
     * @param string $role    Current user's role.
     *
     * @return void
     */
    public function test_nonexistent_post_is_refused_like_a_forbidden_one( string $handler, string $role ): void {
        $this->act_as( $role );

        $forbidden   = $this->call( $handler, 'other draft' );
        $nonexistent = $this->call( $handler, 'nonexistent' );

        $this->assertSame( 403, $nonexistent->get_status() );
        $this->assertSame( $forbidden->get_data(), $nonexistent->get_data() );
    }

    /**
     * Handlers and roles.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function handlers(): array {
        return array(
            'optimize, author' => array( 'optimize_post', 'author' ),
            'revert, author'   => array( 'revert_optimization', 'author' ),
        );
    }

    /**
     * An editor, who may edit every existing post, still gets 403 for a nonexistent one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_editor_gets_forbidden_for_a_nonexistent_post(): void {
        $this->act_as( 'editor' );

        $this->assertSame( 403, $this->call( 'optimize_post', 'nonexistent' )->get_status() );
        $this->assertSame( 403, $this->call( 'revert_optimization', 'nonexistent' )->get_status() );
    }

    /**
     * Call a handler for a fixture post.
     *
     * @since 1.0.0
     *
     * @param string $handler Controller method.
     * @param string $post    Fixture post name.
     *
     * @return WP_REST_Response Response.
     */
    private function call( string $handler, string $post ): WP_REST_Response {
        $request = new WP_REST_Request();
        $request->set_param( 'id', self::$post_ids[ $post ] );

        return ( new OptimizeController() )->{$handler}( $request );
    }
}
