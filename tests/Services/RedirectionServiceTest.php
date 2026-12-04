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

    /**
     * A rule is found by the hash of its source URL, with a numeric header code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_by_source_reads_the_row_by_source_hash(): void {
        $table = 'wp_statute_seo_redirections';

        $wpdb         = Mockery::mock( 'stdClass' );
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->with( Mockery::pattern( '/SHOW TABLES LIKE/' ), $table )->andReturn( 'show' );
        $wpdb->shouldReceive( 'get_var' )->with( 'show' )->andReturn( $table );
        $wpdb->shouldReceive( 'prepare' )
            ->with( 'SELECT * FROM %i WHERE source_hash = %s', $table, sha1( '/old/' ) )
            ->andReturn( 'select' );
        $wpdb->shouldReceive( 'get_row' )
            ->with( 'select', ARRAY_A )
            ->andReturn(
                array(
                    'id'          => '7',
                    'source_url'  => '/old/',
                    'header_code' => '410',
                ),
                null
            );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $service = new RedirectionService();
        $this->assertSame( 410, $service->get_by_source( '/old/' )['header_code'] );
        $this->assertNull( $service->get_by_source( '/old/' ) );
    }

    /**
     * Several rules are read in one query; missing IDs are left out and no IDs reads nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_many_reads_the_rows_in_one_query(): void {
        $table = 'wp_statute_seo_redirections';

        $wpdb         = Mockery::mock( 'stdClass' );
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->with( Mockery::pattern( '/SHOW TABLES LIKE/' ), $table )->andReturn( 'show' );
        $wpdb->shouldReceive( 'get_var' )->with( 'show' )->andReturn( $table );
        $wpdb->shouldReceive( 'prepare' )
            ->once()
            ->with( 'SELECT * FROM %i WHERE id IN (%d,%d) ORDER BY id ASC', array( $table, 3, 9 ) )
            ->andReturn( 'select' );
        $wpdb->shouldReceive( 'get_results' )
            ->once()
            ->with( 'select', ARRAY_A )
            ->andReturn(
                array(
                    array(
                        'id'          => '3',
                        'header_code' => '301',
                    ),
                )
            );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $service = new RedirectionService();
        $rows    = $service->get_many( array( 3, '9', 3, 0 ) );

        $this->assertCount( 1, $rows );
        $this->assertSame( 301, $rows[0]['header_code'] );
        $this->assertSame( array(), $service->get_many( array() ) );
    }
}
