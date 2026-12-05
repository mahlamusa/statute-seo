<?php
/**
 * Unit tests for the REST answer to a duplicate redirect source.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\RedirectionsController;
use WP_Error;
use WP_REST_Request;

/**
 * Creating a redirect, or moving one, to a source URL another rule has
 * answers 409 Conflict, not 500, on the redirect routes.
 *
 * @covers \StatuteSeo\REST\RedirectionsController
 * @covers \StatuteSeo\Services\RedirectionService
 *
 * @since 1.0.0
 */
class RedirectionsControllerDuplicateTest extends TestCase {

    /**
     * Set up Brain Monkey and a $wpdb double that finds the source taken.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'wp_validate_boolean' )->alias( 'boolval' );
        Functions\when( '__' )->returnArg( 1 );
        Functions\when( 'esc_url_raw' )->returnArg( 1 );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );

        $wpdb             = Mockery::mock();
        $wpdb->prefix     = 'wp_';
        $wpdb->last_error = '';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( string $query ): string {
                return $query;
            }
        );
        $wpdb->shouldReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 /' ) )->andReturn( '1' );
        $wpdb->shouldNotReceive( 'insert' );
        $wpdb->shouldNotReceive( 'update' );

        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Tear down Brain Monkey and the $wpdb double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * POST /redirections with a source another rule has answers duplicate_source with status 409.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_with_a_taken_source_answers_409(): void {
        $request = Mockery::mock( WP_REST_Request::class );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'source_url'  => '/old/',
                'target_url'  => '/new/',
                'header_code' => 301,
            )
        );

        $this->assert_conflict( ( new RedirectionsController() )->create_item( $request ) );
    }

    /**
     * PUT /redirections/{id} to a source another rule has answers duplicate_source with status 409.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_to_a_taken_source_answers_409(): void {
        $request = Mockery::mock( WP_REST_Request::class );
        $request->shouldReceive( 'get_param' )->with( 'id' )->andReturn( '7' );
        $request->shouldReceive( 'get_json_params' )->andReturn( array( 'source_url' => '/taken/' ) );

        $this->assert_conflict( ( new RedirectionsController() )->update_item( $request ) );
    }

    /**
     * Assert the route answered the duplicate source error with status 409.
     *
     * @since 1.0.0
     *
     * @param mixed $response Route answer.
     *
     * @return void
     */
    private function assert_conflict( $response ): void {
        $this->assertInstanceOf( WP_Error::class, $response );
        $this->assertSame( 'duplicate_source', $response->get_error_code() );
        $this->assertSame( array( 'status' => 409 ), $response->get_error_data(), 'WordPress sends the status in the data as the HTTP status of the REST answer.' );
    }
}
