<?php
/**
 * Tests for RedirectionService.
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

/**
 * Covers how the active redirect list is read on front-end requests.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\RedirectionService
 */
class RedirectionServiceTest extends TestCase {

    /**
     * Value the stubbed get_transient returns for the redirect cache.
     *
     * @since 1.0.0
     *
     * @var mixed
     */
    private $transient = false;

    /**
     * Set up Brain Monkey with settings and transient stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                if ( 'statute_seo_settings' === $name ) {
                    return array( 'redirections' => array( 'cache_redirects' => true ) );
                }
                return $fallback;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function () {
                return $this->transient;
            }
        );
    }

    /**
     * Tear down Brain Monkey and the wpdb mock.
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
     * A warm cache returns the cached list without querying the database.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_warm_cache_skips_the_table_check(): void {
        $cached          = array(
            array(
                'id'          => 1,
                'source_url'  => '/old',
                'target_url'  => '/new',
                'header_code' => 301,
                'status'      => 'active',
                'position'    => 0,
            ),
        );
        $this->transient = $cached;

        $wpdb         = Mockery::mock( 'stdClass' );
        $wpdb->prefix = 'wp_';
        $wpdb->shouldNotReceive( 'prepare', 'get_var', 'get_results' );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $this->assertSame( $cached, ( new RedirectionService() )->get_cached_redirects() );
    }

    /**
     * A cold cache with no redirections table returns an empty list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cold_cache_with_missing_table_returns_empty_list(): void {
        $this->transient = false;
        $table           = 'wp_statute_seo_redirections';

        $wpdb         = Mockery::mock( 'stdClass' );
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'prepare' )
            ->once()
            ->with( Mockery::pattern( '/SHOW TABLES LIKE/' ), $table )
            ->andReturn( "SHOW TABLES LIKE '{$table}'" );
        $wpdb->shouldReceive( 'get_var' )->once()->andReturn( null );
        $wpdb->shouldNotReceive( 'get_results' );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        Functions\expect( 'set_transient' )->never();

        $this->assertSame( array(), ( new RedirectionService() )->get_cached_redirects() );
    }
}
