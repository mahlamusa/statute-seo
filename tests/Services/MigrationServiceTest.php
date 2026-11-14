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
 * MigrationService test suite.
 *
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
        Functions\when( '__' )->returnArg();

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
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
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
     * Detect returns empty when no plugins installed.
     *
     * @since 1.0.0
     *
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
     * Detect returns yoast with post count field.
     *
     * @since 1.0.0
     *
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
     * Detect returns seopress when present.
     *
     * @since 1.0.0
     *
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
     * Detect returns all five competitors when all present.
     *
     * @since 1.0.0
     *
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
     * Migrate from unknown plugin returns zero.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_migrate_from_unknown_plugin_returns_zero(): void {
        $result = MigrationService::migrate_from( 'unknown_plugin' );
        $this->assertSame( 0, $result );
    }

    /**
     * Migrate from rankmath returns zero because phased.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_migrate_from_rankmath_returns_zero_because_phased(): void {
        $result = MigrationService::migrate_from( 'rankmath' );
        $this->assertSame( 0, $result );
    }

    /**
     * Migrate from surerank returns zero because phased.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_migrate_from_surerank_returns_zero_because_phased(): void {
        $result = MigrationService::migrate_from( 'surerank' );
        $this->assertSame( 0, $result );
    }

    /**
     * The import list says Redirects only for importers that bring redirects across.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_labels_list_redirects_only_for_sources_that_have_them(): void {
        $this->assertContains( 'Redirects', MigrationService::import_labels( 'rankmath' ) );
        $this->assertContains( 'Redirects', MigrationService::import_labels( 'surerank' ) );
        $this->assertNotContains( 'Redirects', MigrationService::import_labels( 'yoast' ) );
        $this->assertNotContains( 'Redirects', MigrationService::import_labels( 'aio' ) );
        $this->assertNotContains( 'Redirects', MigrationService::import_labels( 'seopress' ) );
        $this->assertSame( array(), MigrationService::import_labels( 'unknown' ) );
    }

    /**
     * Each detected plugin carries the list of what its importer brings across.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_detect_adds_import_labels_to_each_plugin(): void {
        Functions\when( 'get_plugins' )->justReturn( array( 'wordpress-seo/wp-seo.php' => array( 'Name' => 'Yoast SEO' ) ) );
        Functions\when( 'is_plugin_active' )->justReturn( true );

        $result = MigrationService::detect_installed_plugins();

        $this->assertSame( MigrationService::import_labels( 'yoast' ), $result[0]['imports'] );
        $this->assertContains( 'SEO titles', $result[0]['imports'] );
        $this->assertSame( MigrationService::import_keys( 'yoast' ), $result[0]['import_keys'] );
    }

    /**
     * The data keys say which importers bring redirects and the 404 log across.
     *
     * Only Rank Math and SureRank import redirects, and only Rank Math imports
     * the 404 log, so the confirm dialog must not promise them for the others.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_keys_list_redirects_and_404_logs_only_for_sources_that_have_them(): void {
        $this->assertContains( 'redirects', MigrationService::import_keys( 'rankmath' ) );
        $this->assertContains( '404_logs', MigrationService::import_keys( 'rankmath' ) );
        $this->assertContains( 'redirects', MigrationService::import_keys( 'surerank' ) );
        $this->assertNotContains( '404_logs', MigrationService::import_keys( 'surerank' ) );

        foreach ( array( 'yoast', 'aio', 'seopress' ) as $key ) {
            $this->assertNotContains( 'redirects', MigrationService::import_keys( $key ) );
            $this->assertNotContains( '404_logs', MigrationService::import_keys( $key ) );
        }

        $this->assertSame( array(), MigrationService::import_keys( 'unknown' ) );
    }
}
