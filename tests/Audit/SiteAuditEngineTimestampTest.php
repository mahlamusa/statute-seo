<?php
/**
 * Tests for the times the site audit stores.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Tests\Support\ObjectCacheStub;

/**
 * The Site Auditor turns the stored start time into "N minutes ago" in the
 * browser. A site-time string without an offset was read as browser time and
 * showed hours off, so the start time must be UTC with its offset.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\SiteAuditEngine
 */
class SiteAuditEngineTimestampTest extends TestCase {

    use ObjectCacheStub;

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
        $this->stub_object_cache();
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Starting an audit stores an ISO 8601 UTC start time.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_audit_stores_utc_start_time(): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturn( array( 'post' ) );
        $logger = Mockery::mock( 'alias:\StatuteSeo\Utils\Logger' );
        $logger->shouldReceive( 'log' );
        $dispatcher = Mockery::mock( 'alias:\StatuteSeo\Jobs\JobDispatcher' );
        $dispatcher->shouldReceive( 'async_unchecked' );

        $db        = Mockery::mock();
        $db->posts = 'wp_posts';
        $db->shouldReceive( 'prepare' )->andReturn( 'SQL' );
        $db->shouldReceive( 'get_var' )->andReturn( 3 );
        $GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'get_post_types' )->justReturn( array( 'post' => 'post' ) );
        Functions\when( '__' )->returnArg();

        $stored = array();
        Functions\when( 'update_option' )->alias(
            static function ( $key, $value ) use ( &$stored ) {
                $stored[ $key ] = $value;
                return true;
            }
        );

        ( new SiteAuditEngine() )->start_audit();

        $started_at = $stored[ SiteAuditEngine::STATUS_OPTION ]['started_at'];
        $this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $started_at );
        $this->assertEqualsWithDelta( time(), strtotime( $started_at ), 5 );
    }
}
