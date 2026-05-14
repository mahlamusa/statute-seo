<?php
/**
 * MigrationServiceTest — covers detection façade behaviour.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Services\MigrationService;

/**
 * @covers \StatuteSeo\Services\MigrationService
 */
class MigrationServiceTest extends TestCase {

    /**
     * Bootstrap Brain Monkey for each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'set_transient' )->justReturn( true );

        $wpdb           = \Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
        $wpdb->prefix   = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $query ) {
                return $query;
            }
        );
        $wpdb->shouldReceive( 'get_var' )->andReturn( '0' );
        $wpdb->shouldReceive( 'get_col' )->andReturn( array() );
        $GLOBALS['wpdb'] = $wpdb;
    }

    /**
     * Reset Brain Monkey and Mockery state.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        \Mockery::close();
        unset( $GLOBALS['wpdb'] );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * @return void
     */
    public function test_detect_returns_empty_when_no_plugins_installed(): void {
        Functions\when( 'get_plugins' )->justReturn( array() );
        Functions\when( 'is_plugin_active' )->justReturn( false );

        $result = MigrationService::detect_installed_plugins();
        $this->assertIsArray( $result );
        $this->assertEmpty( $result );
    }

    /**
     * @return void
     */
    public function test_detect_returns_yoast_with_post_count_field(): void {
        Functions\when( 'get_plugins' )->justReturn(
            array(
                'wordpress-seo/wp-seo.php' => array( 'Name' => 'Yoast SEO' ),
            )
        );
        Functions\when( 'is_plugin_active' )->justReturn( true );

        $result = MigrationService::detect_installed_plugins();
        $this->assertCount( 1, $result );
        $this->assertSame( 'yoast', $result[0]['key'] );
        $this->assertTrue( $result[0]['active'] );
        $this->assertArrayHasKey( 'post_count', $result[0] );
        $this->assertIsInt( $result[0]['post_count'] );
    }

    /**
     * @return void
     */
    public function test_detect_returns_seopress_when_present(): void {
        Functions\when( 'get_plugins' )->justReturn(
            array(
                'wp-seopress/seopress.php' => array( 'Name' => 'SEOPress' ),
            )
        );
        Functions\when( 'is_plugin_active' )->justReturn( true );

        $result = MigrationService::detect_installed_plugins();
        $this->assertCount( 1, $result );
        $this->assertSame( 'seopress', $result[0]['key'] );
        $this->assertSame( 'SEOPress', $result[0]['name'] );
    }

    /**
     * @return void
     */
    public function test_detect_returns_all_five_competitors_when_all_present(): void {
        Functions\when( 'get_plugins' )->justReturn(
            array(
                'wordpress-seo/wp-seo.php'       => array( 'Name' => 'Yoast SEO' ),
                'seo-by-rank-math/rank-math.php' => array( 'Name' => 'Rank Math' ),
                'all-in-one-seo-pack/all_in_one_seo_pack.php' => array( 'Name' => 'All in One SEO' ),
                'surerank/surerank.php'          => array( 'Name' => 'SureRank' ),
                'wp-seopress/seopress.php'       => array( 'Name' => 'SEOPress' ),
            )
        );
        Functions\when( 'is_plugin_active' )->justReturn( true );

        $result = MigrationService::detect_installed_plugins();
        $keys   = array_column( $result, 'key' );
        $this->assertCount( 5, $result );
        $this->assertContains( 'yoast', $keys );
        $this->assertContains( 'rankmath', $keys );
        $this->assertContains( 'aio', $keys );
        $this->assertContains( 'surerank', $keys );
        $this->assertContains( 'seopress', $keys );
    }

    /**
     * @return void
     */
    public function test_migrate_from_unknown_plugin_returns_zero(): void {
        $result = MigrationService::migrate_from( 'unknown_plugin' );
        $this->assertSame( 0, $result );
    }

    /**
     * @return void
     */
    public function test_migrate_from_rankmath_returns_zero_because_phased(): void {
        $result = MigrationService::migrate_from( 'rankmath' );
        $this->assertSame( 0, $result );
    }

    /**
     * @return void
     */
    public function test_migrate_from_surerank_returns_zero_because_phased(): void {
        $result = MigrationService::migrate_from( 'surerank' );
        $this->assertSame( 0, $result );
    }
}
