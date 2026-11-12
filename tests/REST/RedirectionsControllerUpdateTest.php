<?php
/**
 * Unit tests for RedirectionsController::update_item().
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
use WP_REST_Response;

/**
 * Unit tests for the redirect update endpoint.
 *
 * @covers \StatuteSeo\REST\RedirectionsController
 *
 * @since 1.0.0
 */
class RedirectionsControllerUpdateTest extends TestCase {

    /**
     * Set up Brain Monkey and a $wpdb double before each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( '__' )->returnArg( 1 );
        Functions\when( 'esc_url_raw' )->returnArg( 1 );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'current_time' )->justReturn( '2026-11-12 00:00:00' );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $value ): bool {
                return $value instanceof WP_Error;
            }
        );

        $wpdb         = Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $query ) {
                return $query;
            }
        );
        $wpdb->shouldReceive( 'get_var' )->andReturn( 'wp_statute_seo_redirections' );
        $wpdb->shouldReceive( 'get_row' )->andReturn( array( 'id' => 7 ) );

        $GLOBALS['wpdb'] = $wpdb;
    }

    /**
     * Tear down Brain Monkey after each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * A form-encoded PUT (no JSON body) still updates the redirect.
     *
     * WordPress returns null from get_json_params() when the body is not
     * JSON, so the endpoint must fall back to the request params like
     * create_item() does.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_item_reads_form_encoded_params(): void {
        $GLOBALS['wpdb']->shouldReceive( 'update' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return isset( $data['target_url'] ) && '/new-target' === $data['target_url'];
                    }
                ),
                array( 'id' => 7 ),
                Mockery::any(),
                array( '%d' )
            )
            ->andReturn( 1 );

        $request = Mockery::mock( WP_REST_Request::class );
        $request->shouldReceive( 'get_param' )->with( 'id' )->andReturn( '7' );
        $request->shouldReceive( 'get_json_params' )->andReturn( null );
        $request->shouldReceive( 'get_params' )->andReturn(
            array(
                'id'         => '7',
                'target_url' => '/new-target',
            )
        );

        $response = ( new RedirectionsController() )->update_item( $request );

        $this->assertInstanceOf( WP_REST_Response::class, $response );
    }
}
