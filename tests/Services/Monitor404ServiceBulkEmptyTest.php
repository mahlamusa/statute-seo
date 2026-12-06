<?php
/**
 * Tests for the 404 bulk actions with an empty ID list.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\Monitor404Service;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;

/**
 * An empty ID list changes nothing: no query, which would be an invalid `IN ()`, and no cache flush.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\Monitor404Service::bulk_redirect
 * @covers \StatuteSeo\Services\Monitor404Service::bulk_ignore
 * @covers \StatuteSeo\Services\Monitor404Service::bulk_delete
 */
class Monitor404ServiceBulkEmptyTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Database stand-in.
     *
     * @since 1.0.0
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Set up Brain\Monkey, a database stand-in and a cache flush that must not run.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        Functions\stubTranslationFunctions();
        Functions\when( 'current_time' )->justReturn( '2026-12-06 10:00:00' );
        Functions\expect( 'delete_transient' )->never();
        $this->db        = new CountingWpdb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Tear down Brain\Monkey.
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
     * Redirecting no entries succeeds without a query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_redirect_with_no_ids_runs_no_query(): void {
        $this->assertTrue( ( new Monitor404Service() )->bulk_redirect( array(), 'https://example.test/new/', 301 ) );
        $this->assertSame( array(), $this->db->writes );
    }

    /**
     * A too-long target is still refused when there are no entries.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_redirect_with_no_ids_still_refuses_a_bad_target(): void {
        $target = 'https://example.test/' . str_repeat( 'a', Monitor404Service::MAX_TARGET_LENGTH );

        $this->assertNotNull( Monitor404Service::target_error( $target ) );
        $this->assertFalse( ( new Monitor404Service() )->bulk_redirect( array(), $target, 301 ) );
        $this->assertSame( array(), $this->db->writes );
    }

    /**
     * Ignoring no entries runs no query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_ignore_with_no_ids_runs_no_query(): void {
        ( new Monitor404Service() )->bulk_ignore( array() );

        $this->assertSame( array(), $this->db->writes );
    }

    /**
     * Deleting no entries runs no query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_delete_with_no_ids_runs_no_query(): void {
        ( new Monitor404Service() )->bulk_delete( array() );

        $this->assertSame( array(), $this->db->writes );
    }
}
