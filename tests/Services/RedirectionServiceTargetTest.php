<?php
/**
 * Unit tests for how RedirectionService keeps a redirect's target URL.
 *
 * Covers the integer header_code in read results, the empty-target guard on
 * update and create, and the HTTP status carried by validation errors.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RedirectionService;
use WP_Error;

/**
 * Unit tests for the RedirectionService target URL handling.
 *
 * @covers \StatuteSeo\Services\RedirectionService
 *
 * @since 1.0.0
 */
class RedirectionServiceTargetTest extends TestCase {

    /**
     * Set up Brain Monkey and a $wpdb mock before each test.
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
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'current_time' )->justReturn( '2026-11-12 00:00:00' );
        Functions\when( 'esc_url_raw' )->alias(
            static function ( $url ): string {
                return 0 === strpos( (string) $url, 'javascript:' ) ? '' : (string) $url;
            }
        );

        $wpdb             = Mockery::mock();
        $wpdb->prefix     = 'wp_';
        $wpdb->last_error = '';
        $wpdb->insert_id  = 0;
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $query ) {
                return $query;
            }
        );
        // The table exists and no other rule has the source URL being saved.
        $wpdb->shouldReceive( 'get_var' )->andReturnUsing(
            static function ( $query ) {
                return 0 === strpos( (string) $query, 'SELECT 1 ' ) ? null : 'wp_statute_seo_redirections';
            }
        );

        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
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
        Mockery::close();
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        parent::tearDown();
    }

    /**
     * Make the $wpdb mock return a stored redirect row for get().
     *
     * @since 1.0.0
     *
     * @param string $target_url  Stored target URL.
     * @param string $header_code Stored header code, as MySQL returns it.
     *
     * @return void
     */
    private function stored_row( string $target_url, string $header_code ): void {
        $GLOBALS['wpdb']->shouldReceive( 'get_row' )->andReturn(
            array(
                'id'          => '7',
                'source_url'  => '/old',
                'target_url'  => $target_url,
                'header_code' => $header_code,
            )
        );
    }

    /**
     * Assert a result is a WP_Error with the given code and HTTP status 400.
     *
     * @since 1.0.0
     *
     * @param string $code   Expected error code.
     * @param mixed  $result Result to check.
     *
     * @return void
     */
    private function assert_bad_request( string $code, $result ): void {
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( $code, $result->get_error_code() );
        $this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
    }

    /**
     * The list() method returns header_code as an integer.
     *
     * MySQL returns every column as a string; the admin screen compares the
     * code with numbers, so a string hides the target field on edit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_list_returns_integer_header_code(): void {
        $GLOBALS['wpdb']->shouldReceive( 'get_results' )->andReturn(
            array(
                array(
                    'id'          => '7',
                    'target_url'  => '/new',
                    'header_code' => '301',
                ),
            )
        );

        $result = ( new RedirectionService() )->list();

        $this->assertSame( 301, $result['rows'][0]['header_code'] );
    }

    /**
     * The get() method returns header_code as an integer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_returns_integer_header_code(): void {
        $this->stored_row( '/new', '410' );

        $row = ( new RedirectionService() )->get( 7 );

        $this->assertSame( 410, $row['header_code'] );
    }

    /**
     * An update that sends an empty target with a 301 is rejected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_rejects_empty_target_for_redirect_code(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'update' );

        $result = ( new RedirectionService() )->update(
            7,
            array(
                'header_code' => '301',
                'target_url'  => '',
            )
        );

        $this->assert_bad_request( 'invalid_target', $result );
    }

    /**
     * An update that empties the target without sending a code uses the stored code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_rejects_empty_target_against_stored_redirect_code(): void {
        $this->stored_row( '/new', '302' );
        $GLOBALS['wpdb']->shouldNotReceive( 'update' );

        $result = ( new RedirectionService() )->update( 7, array( 'target_url' => '' ) );

        $this->assert_bad_request( 'invalid_target', $result );
    }

    /**
     * Switching a stored target-less 410 to a 301 without a target is rejected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_rejects_redirect_code_on_stored_rule_without_target(): void {
        $this->stored_row( '', '410' );
        $GLOBALS['wpdb']->shouldNotReceive( 'update' );

        $result = ( new RedirectionService() )->update( 7, array( 'header_code' => 301 ) );

        $this->assert_bad_request( 'invalid_target', $result );
    }

    /**
     * A target that sanitizes to an empty string is rejected for a redirect code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_rejects_target_that_sanitizes_to_empty(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'update' );

        $result = ( new RedirectionService() )->update(
            7,
            array(
                'header_code' => 301,
                'target_url'  => 'javascript:alert(1)',
            )
        );

        $this->assert_bad_request( 'invalid_target', $result );
    }

    /**
     * A 410 update may save an empty target.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_allows_empty_target_for_gone_code(): void {
        $GLOBALS['wpdb']->shouldReceive( 'update' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return '' === $data['target_url'] && 410 === $data['header_code'];
                    }
                ),
                array( 'id' => 7 ),
                Mockery::any(),
                array( '%d' )
            )
            ->andReturn( 1 );

        $result = ( new RedirectionService() )->update(
            7,
            array(
                'header_code' => '410',
                'target_url'  => '',
            )
        );

        $this->assertTrue( $result );
    }

    /**
     * An edit that sends the code as a string and keeps the target saves the target.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_keeps_target_sent_with_string_code(): void {
        $GLOBALS['wpdb']->shouldReceive( 'update' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return '/new' === $data['target_url'] && 301 === $data['header_code'];
                    }
                ),
                array( 'id' => 7 ),
                Mockery::any(),
                array( '%d' )
            )
            ->andReturn( 1 );

        $result = ( new RedirectionService() )->update(
            7,
            array(
                'source_url'  => '/old',
                'header_code' => '301',
                'target_url'  => '/new',
            )
        );

        $this->assertTrue( $result );
    }

    /**
     * An update that touches neither the code nor the target does not read the stored row.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_status_only_update_skips_target_check(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'get_row' );
        $GLOBALS['wpdb']->shouldReceive( 'update' )->once()->andReturn( 1 );

        $result = ( new RedirectionService() )->update( 7, array( 'status' => 'inactive' ) );

        $this->assertTrue( $result );
    }

    /**
     * Updates that settle the target question from the payload alone do not read the stored row.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_updates_decided_by_payload_skip_stored_row(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'get_row' );
        $GLOBALS['wpdb']->shouldReceive( 'update' )->twice()->andReturn( 1 );

        $service = new RedirectionService();

        $this->assertTrue( $service->update( 7, array( 'header_code' => 410 ) ) );
        $this->assertTrue( $service->update( 7, array( 'target_url' => '/new' ) ) );
        $this->assert_bad_request(
            'invalid_target',
            $service->update(
                7,
                array(
                    'header_code' => 301,
                    'target_url'  => '',
                )
            )
        );
    }

    /**
     * Emptying the target of a missing row stays a no-op instead of an error.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_of_missing_row_is_not_rejected(): void {
        $GLOBALS['wpdb']->shouldReceive( 'get_row' )->once()->andReturn( null );
        $GLOBALS['wpdb']->shouldReceive( 'update' )->once()->andReturn( 0 );

        $this->assertTrue( ( new RedirectionService() )->update( 999, array( 'target_url' => '' ) ) );
    }

    /**
     * A create with a target that sanitizes to an empty string is rejected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_rejects_target_that_sanitizes_to_empty(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'insert' );

        $result = ( new RedirectionService() )->create(
            array(
                'source_url'  => '/old',
                'target_url'  => 'javascript:alert(1)',
                'header_code' => 301,
            )
        );

        $this->assert_bad_request( 'invalid_target', $result );
    }

    /**
     * Validation errors carry HTTP status 400 so the REST API does not answer 500.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_validation_errors_carry_bad_request_status(): void {
        $service = new RedirectionService();

        $this->assert_bad_request( 'invalid_id', $service->update( 0, array() ) );
        $this->assert_bad_request( 'invalid_source', $service->create( array( 'header_code' => 301 ) ) );
        $this->assert_bad_request(
            'invalid_source',
            $service->create(
                array(
                    'source_url'  => 'no-slash',
                    'header_code' => 301,
                )
            )
        );
        $this->assert_bad_request( 'invalid_code', $service->create( array( 'source_url' => '/old' ) ) );
        $this->assert_bad_request(
            'invalid_code',
            $service->create(
                array(
                    'source_url'  => '/old',
                    'header_code' => 999,
                )
            )
        );
        $this->assert_bad_request(
            'invalid_target',
            $service->create(
                array(
                    'source_url'  => '/old',
                    'header_code' => 301,
                )
            )
        );
    }
}
