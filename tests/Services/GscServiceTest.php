<?php
/**
 * Tests for GscService.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Services\GscService;
use WP_Error;

/**
 * Covers how the service follows Connect when Connect has no property or no Google connection for the site.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\GscService
 */
class GscServiceTest extends TestCase {

    /**
     * Options keyed by name.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Mocked Statute Cloud client.
     *
     * @var ApiClient&Mockery\MockInterface
     */
    private $api;

    /**
     * Set up Brain\Monkey, in-memory options and a database without the cache table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_option' )->alias(
            function ( $name ) {
                unset( $this->options[ $name ] );
                return true;
            }
        );

        // The cache table is missing, so cache reads miss and clearing is a no-op.
        $GLOBALS['wpdb'] = new class() { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
            /**
             * Table prefix.
             *
             * @var string
             */
            public $prefix = 'wp_';

            /**
             * Return the query unchanged.
             *
             * @param string $query Query.
             *
             * @return string Query.
             */
            public function prepare( $query ) {
                return $query;
            }

            /**
             * Report no table.
             *
             * @return null No value.
             */
            public function get_var() {
                return null;
            }
        };

        $this->api = Mockery::mock( ApiClient::class );
    }

    /**
     * Tear down Brain\Monkey, Mockery and the database stub.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Store a connection handle with a selected property.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function given_connection(): void {
        $this->options[ GscService::CONNECTION_OPTION ] = array(
            'account_email'  => 'owner@example.com',
            'property'       => 'https://example.com/',
            'properties'     => array(
                array(
                    'siteUrl'         => 'https://example.com/',
                    'permissionLevel' => 'siteOwner',
                ),
            ),
            'connected_at'   => 1,
            'last_synced_at' => null,
        );
    }

    /**
     * A Connect error as ApiClient returns it for a 4xx answer.
     *
     * @since 1.0.0
     *
     * @param int    $status HTTP status.
     * @param string $code   Connect error code.
     *
     * @return WP_Error Error.
     */
    private function connect_error( int $status, string $code ): WP_Error {
        return new WP_Error(
            'api_error',
            'Refused',
            array(
                'status' => $status,
                'code'   => $code,
            )
        );
    }

    /**
     * A 403 property_not_owned on performance clears the property and asks for one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_performance_property_not_owned_clears_property(): void {
        $this->given_connection();
        $this->api->shouldReceive( 'gsc_proxy' )->once()->andReturn( $this->connect_error( 403, 'property_not_owned' ) );

        $service = new GscService( $this->api );
        $result  = $service->get_search_performance( '2026-01-01', '2026-01-28' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( GscService::PROPERTY_REQUIRED, $result->get_error_code() );
        $this->assertSame( GscService::PROPERTY_REQUIRED, GscService::error_code( $result ) );
        $this->assertNull( $this->options[ GscService::CONNECTION_OPTION ]['property'] );
        $this->assertNull( $service->get_connection()['property'] );
        $this->assertSame( 'owner@example.com', $this->options[ GscService::CONNECTION_OPTION ]['account_email'] );
    }

    /**
     * A 400 gsc_property_not_selected on coverage clears the property and asks for one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_coverage_property_not_selected_clears_property(): void {
        $this->given_connection();
        $this->api->shouldReceive( 'gsc_coverage' )->once()->andReturn( $this->connect_error( 400, 'gsc_property_not_selected' ) );

        $result = ( new GscService( $this->api ) )->get_index_coverage();

        $this->assertSame( GscService::PROPERTY_REQUIRED, $result->get_error_code() );
        $this->assertNull( $this->options[ GscService::CONNECTION_OPTION ]['property'] );
    }

    /**
     * A property_not_for_site refusal is treated like the other property codes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_property_not_for_site_clears_property(): void {
        $this->given_connection();
        $this->api->shouldReceive( 'gsc_proxy' )->once()->andReturn( $this->connect_error( 400, 'property_not_for_site' ) );

        $result = ( new GscService( $this->api ) )->get_search_performance( '2026-01-01', '2026-01-28' );

        $this->assertSame( GscService::PROPERTY_REQUIRED, $result->get_error_code() );
        $this->assertNull( $this->options[ GscService::CONNECTION_OPTION ]['property'] );
    }

    /**
     * Once the property is cleared, later calls do not reach Connect.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cleared_property_stops_further_connect_calls(): void {
        $this->given_connection();
        $this->api->shouldReceive( 'gsc_proxy' )->once()->andReturn( $this->connect_error( 403, 'property_not_owned' ) );
        $this->api->shouldNotReceive( 'gsc_coverage' );

        $service = new GscService( $this->api );
        $service->get_search_performance( '2026-01-01', '2026-01-28' );
        $again    = $service->get_search_performance( '2026-01-01', '2026-01-28', 'page' );
        $coverage = $service->get_index_coverage();

        $this->assertSame( 'not_connected', $again->get_error_code() );
        $this->assertSame( 'not_connected', $coverage->get_error_code() );
    }

    /**
     * A 404 gsc_not_connected removes the local connection handle.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_gsc_not_connected_removes_handle(): void {
        $this->given_connection();
        $this->api->shouldReceive( 'gsc_proxy' )->once()->andReturn( $this->connect_error( 404, 'gsc_not_connected' ) );

        $service = new GscService( $this->api );
        $result  = $service->get_search_performance( '2026-01-01', '2026-01-28' );

        $this->assertSame( GscService::NOT_CONNECTED, GscService::error_code( $result ) );
        $this->assertArrayNotHasKey( GscService::CONNECTION_OPTION, $this->options );
        $this->assertFalse( $service->is_connected() );
    }

    /**
     * Any other Connect error leaves the handle alone and passes through.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_errors_pass_through(): void {
        $this->given_connection();
        $error = $this->connect_error( 502, 'gsc_upstream_error' );
        $this->api->shouldReceive( 'gsc_proxy' )->once()->andReturn( $error );

        $result = ( new GscService( $this->api ) )->get_search_performance( '2026-01-01', '2026-01-28' );

        $this->assertSame( $error, $result );
        $this->assertSame( 'https://example.com/', $this->options[ GscService::CONNECTION_OPTION ]['property'] );
    }

    /**
     * A refused select at OAuth return stores no property.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_oauth_return_stores_no_property_when_select_fails(): void {
        $this->api->shouldReceive( 'gsc_exchange_session' )->once()->andReturn(
            array(
                'account_email' => 'owner@example.com',
                'properties'    => array(
                    array(
                        'siteUrl'    => 'https://example.com/',
                        'coversSite' => true,
                    ),
                ),
            )
        );
        $this->api->shouldReceive( 'gsc_select_property' )->once()->with( 'https://example.com/' )->andReturn( $this->connect_error( 400, 'property_not_for_site' ) );

        $record = ( new GscService( $this->api ) )->handle_oauth_return( 'session-token' );

        $this->assertNull( $record['property'] );
        $this->assertNull( $this->options[ GscService::CONNECTION_OPTION ]['property'] );
    }

    /**
     * An accepted select at OAuth return stores the detected property.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_oauth_return_stores_property_when_select_succeeds(): void {
        $this->api->shouldReceive( 'gsc_exchange_session' )->once()->andReturn(
            array(
                'account_email' => 'owner@example.com',
                'properties'    => array(
                    array(
                        'siteUrl'    => 'https://example.com/',
                        'coversSite' => true,
                    ),
                ),
            )
        );
        $this->api->shouldReceive( 'gsc_select_property' )->once()->andReturn( array( 'success' => true ) );

        $record = ( new GscService( $this->api ) )->handle_oauth_return( 'session-token' );

        $this->assertSame( 'https://example.com/', $record['property'] );
    }

    /**
     * The error code helper prefers the Connect code kept in the error data.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_code_reads_connect_code_from_data(): void {
        $this->assertSame( 'property_not_owned', GscService::error_code( $this->connect_error( 400, 'property_not_owned' ) ) );
        $this->assertSame( 'api_error', GscService::error_code( new WP_Error( 'api_error', 'x', array( 'code' => '' ) ) ) );
        $this->assertSame( 'cloud_unreachable', GscService::error_code( new WP_Error( 'cloud_unreachable', 'x' ) ) );
    }

    /**
     * Statute Cloud without Google settings gives a plain sentence and keeps the code and status.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_oauth_not_configured_returns_plain_message(): void {
        $data = array(
            'status' => 503,
            'code'   => 'gsc_not_configured',
        );
        $this->api->shouldReceive( 'gsc_auth_url' )->once()->andReturn( new WP_Error( 'gsc_not_configured', 'Gsc Not Configured', $data ) );

        $result = ( new GscService( $this->api ) )->start_oauth( 'https://example.com/wp-admin/' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'gsc_not_configured', $result->get_error_code() );
        $this->assertSame( 'Search Console connections are not available on Statute Cloud right now. Try again later or contact Statute Cloud support.', $result->get_error_message() );
        $this->assertSame( $data, $result->get_error_data() );
    }

    /**
     * Other errors from the authorize URL request pass through unchanged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_oauth_other_errors_pass_through(): void {
        $error = $this->connect_error( 401, 'unauthorized' );
        $this->api->shouldReceive( 'gsc_auth_url' )->once()->andReturn( $error );

        $this->assertSame( $error, ( new GscService( $this->api ) )->start_oauth( 'https://example.com/wp-admin/' ) );
    }

    /**
     * The first property Connect flags as covering the site is picked, not the first in the list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_oauth_return_picks_first_covering_property(): void {
        $this->api->shouldReceive( 'gsc_exchange_session' )->once()->andReturn(
            array(
                'account_email' => 'owner@example.com',
                'properties'    => array(
                    array(
                        'siteUrl'    => 'sc-domain:web.com',
                        'coversSite' => false,
                    ),
                    array(
                        'siteUrl'    => 'https://www.example.com/',
                        'coversSite' => true,
                    ),
                ),
            )
        );
        $this->api->shouldReceive( 'gsc_select_property' )->once()->with( 'https://www.example.com/' )->andReturn( array( 'success' => true ) );

        $record = ( new GscService( $this->api ) )->handle_oauth_return( 'session-token' );

        $this->assertSame( 'https://www.example.com/', $record['property'] );
    }

    /**
     * A property list without the coverage flag stores no pick and selects nothing at Connect.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_oauth_return_without_coverage_flag_stores_no_property(): void {
        $this->api->shouldReceive( 'gsc_exchange_session' )->once()->andReturn(
            array(
                'account_email' => 'owner@example.com',
                'properties'    => array( array( 'siteUrl' => 'https://example.com/' ) ),
            )
        );
        $this->api->shouldNotReceive( 'gsc_select_property' );

        $record = ( new GscService( $this->api ) )->handle_oauth_return( 'session-token' );

        $this->assertNull( $record['property'] );
    }

    /**
     * Choosing a property that does not cover the site returns a clear message and keeps the stored property.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_select_property_not_for_site_returns_clear_message(): void {
        $this->given_connection();
        $this->options[ GscService::CONNECTION_OPTION ]['properties'][] = array( 'siteUrl' => 'https://other.com/' );
        $this->api->shouldReceive( 'gsc_select_property' )->once()->andReturn( $this->connect_error( 400, 'property_not_for_site' ) );

        $result = ( new GscService( $this->api ) )->select_property( 'https://other.com/' );

        $this->assertSame( GscService::PROPERTY_NOT_FOR_SITE, $result->get_error_code() );
        $this->assertSame( 'This property does not cover this site’s address.', $result->get_error_message() );
        $this->assertSame( 400, $result->get_error_data()['status'] );
        $this->assertSame( 'https://example.com/', $this->options[ GscService::CONNECTION_OPTION ]['property'] );
    }

    /**
     * Refreshing the properties stores the new list and keeps the selected property.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refresh_properties_stores_new_list_and_keeps_selection(): void {
        $this->given_connection();
        $new = array(
            array(
                'siteUrl'         => 'https://example.com/',
                'permissionLevel' => 'siteOwner',
                'coversSite'      => true,
            ),
            array(
                'siteUrl'         => 'sc-domain:example.com',
                'permissionLevel' => 'siteOwner',
                'coversSite'      => true,
            ),
        );
        $this->api->shouldReceive( 'gsc_properties' )->once()->andReturn( array( 'properties' => $new ) );

        $result = ( new GscService( $this->api ) )->refresh_properties();

        $this->assertSame( $new, $result );
        $this->assertSame( $new, $this->options[ GscService::CONNECTION_OPTION ]['properties'] );
        $this->assertSame( 'https://example.com/', $this->options[ GscService::CONNECTION_OPTION ]['property'] );
    }

    /**
     * A failed refresh returns the error and keeps the stored list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refresh_properties_error_keeps_stored_list(): void {
        $this->given_connection();
        $before = $this->options[ GscService::CONNECTION_OPTION ]['properties'];
        $this->api->shouldReceive( 'gsc_properties' )->once()->andReturn( new WP_Error( 'cloud_timeout', 'slow' ) );

        $result = ( new GscService( $this->api ) )->refresh_properties();

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( $before, $this->options[ GscService::CONNECTION_OPTION ]['properties'] );
    }

    /**
     * Refreshing without a connection is refused without calling Statute Cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refresh_properties_requires_connection(): void {
        $this->api->shouldNotReceive( 'gsc_properties' );

        $result = ( new GscService( $this->api ) )->refresh_properties();

        $this->assertSame( 'not_connected', $result->get_error_code() );
    }
}
