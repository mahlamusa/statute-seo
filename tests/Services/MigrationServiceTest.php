<?php
namespace SeoMaestro\Tests\Services;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use SeoMaestro\Services\MigrationService;

/**
 * @covers \SeoMaestro\Services\MigrationService
 */
class MigrationServiceTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_detect_installed_plugins_returns_empty_when_none_installed(): void {
        Functions\when( 'get_plugins' )->justReturn( array() );
        Functions\when( 'is_plugin_active' )->justReturn( false );

        $result = MigrationService::detect_installed_plugins();
        $this->assertIsArray( $result );
        $this->assertEmpty( $result );
    }

    public function test_detect_installed_plugins_returns_yoast_when_present(): void {
        Functions\when( 'get_plugins' )->justReturn( array(
            'wordpress-seo/wp-seo.php' => array( 'Name' => 'Yoast SEO' ),
        ) );
        Functions\when( 'is_plugin_active' )->justReturn( true );

        $result = MigrationService::detect_installed_plugins();
        $this->assertCount( 1, $result );
        $this->assertSame( 'yoast', $result[0]['key'] );
        $this->assertTrue( $result[0]['active'] );
    }

    public function test_detect_installed_plugins_returns_multiple_plugins(): void {
        Functions\when( 'get_plugins' )->justReturn( array(
            'wordpress-seo/wp-seo.php'                    => array( 'Name' => 'Yoast SEO' ),
            'seo-by-rank-math/rank-math.php'              => array( 'Name' => 'Rank Math' ),
            'all-in-one-seo-pack/all_in_one_seo_pack.php' => array( 'Name' => 'All in One SEO' ),
        ) );
        Functions\when( 'is_plugin_active' )->alias( function ( $file ) {
            return $file === 'wordpress-seo/wp-seo.php';
        } );

        $result = MigrationService::detect_installed_plugins();
        $this->assertCount( 3, $result );
        $keys = array_column( $result, 'key' );
        $this->assertContains( 'yoast', $keys );
        $this->assertContains( 'rankmath', $keys );
        $this->assertContains( 'aio', $keys );
    }

    public function test_migrate_from_rankmath_returns_zero(): void {
        $result = MigrationService::migrate_from( 'rankmath' );
        $this->assertSame( 0, $result );
    }

    public function test_migrate_from_unknown_plugin_returns_zero(): void {
        $result = MigrationService::migrate_from( 'unknown_plugin' );
        $this->assertSame( 0, $result );
    }

    public function test_migrate_from_yoast_processes_posts(): void {
        $mock_wpdb       = new \stdClass();
        $mock_wpdb->postmeta = 'wp_postmeta';
        $mock_wpdb->posts    = 'wp_posts';
        $GLOBALS['wpdb'] = $mock_wpdb;

        $mock_wpdb->get_col = function () {
            return array( '1', '2' );
        };

        // Mock wpdb->get_col to return post IDs.
        $mock_wpdb = \Mockery::mock( 'wpdb' );
        $mock_wpdb->postmeta = 'wp_postmeta';
        $mock_wpdb->shouldReceive( 'prepare' )->andReturn( 'SELECT DISTINCT post_id FROM wp_postmeta WHERE meta_key IN (...)' );
        $mock_wpdb->shouldReceive( 'get_col' )->andReturn( array( '10', '20' ) );
        $GLOBALS['wpdb'] = $mock_wpdb;

        Functions\when( 'get_post_meta' )->justReturn( 'Test SEO Title' );
        Functions\when( 'update_post_meta' )->justReturn( true );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-03-23 10:00:00' );

        $result = MigrationService::migrate_from( 'yoast' );
        $this->assertSame( 2, $result );

        unset( $GLOBALS['wpdb'] );
    }

    public function test_migrate_from_aio_handles_empty_keywords(): void {
        $mock_wpdb = \Mockery::mock( 'wpdb' );
        $mock_wpdb->postmeta = 'wp_postmeta';
        $mock_wpdb->shouldReceive( 'prepare' )->andReturn( 'query' );
        $mock_wpdb->shouldReceive( 'get_col' )->andReturn( array( '5' ) );
        $GLOBALS['wpdb'] = $mock_wpdb;

        Functions\when( 'get_post_meta' )->alias( function ( $post_id, $key, $single ) {
            if ( $key === '_aio_seo_title' ) {
                return 'AIO Title';
            }
            if ( $key === '_aio_seo_description' ) {
                return 'AIO Desc';
            }
            return '';
        } );
        Functions\when( 'update_post_meta' )->justReturn( true );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-03-23 10:00:00' );

        $result = MigrationService::migrate_from( 'aio' );
        $this->assertSame( 1, $result );

        unset( $GLOBALS['wpdb'] );
    }
}
