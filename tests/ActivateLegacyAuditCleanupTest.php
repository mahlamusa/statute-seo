<?php
/**
 * Tests that the legacy audit data cleanup runs once per site.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Activate;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;

/**
 * The cleanup deletes every stored score, so activating the plugin again
 * must not run it a second time.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Activate
 */
class ActivateLegacyAuditCleanupTest extends TestCase {

    use ObjectCacheStub;

    /**
     * The wpdb global before the test.
     *
     * @since 1.0.0
     *
     * @var mixed
     */
    private $saved_wpdb;

    /**
     * Fake database.
     *
     * @since 1.0.0
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Set up Brain\Monkey, the object cache and the database.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        $this->saved_wpdb = $GLOBALS['wpdb'] ?? null;
        $this->db         = new CountingWpdb();
        $GLOBALS['wpdb']  = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Restore wpdb and tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        $GLOBALS['wpdb'] = $this->saved_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global.
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The first activation deletes the legacy audit data and records that it ran.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_first_activation_runs_the_cleanup_and_records_it(): void {
        Functions\when( 'get_option' )->justReturn( false );
        Functions\expect( 'update_option' )
            ->once()
            ->with( Activate::LEGACY_AUDIT_CLEANUP_OPTION, Activate::LEGACY_AUDIT_CLEANUP_VERSION, false )
            ->andReturn( true );

        Activate::maybe_cleanup_legacy_audit_data();

        $this->assertCount( 1, $this->db->writes );
    }

    /**
     * A later activation keeps the stored scores.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_later_activation_keeps_the_stored_scores(): void {
        Functions\when( 'get_option' )->justReturn( Activate::LEGACY_AUDIT_CLEANUP_VERSION );
        Functions\expect( 'update_option' )->never();

        Activate::maybe_cleanup_legacy_audit_data();

        $this->assertCount( 0, $this->db->writes );
    }
}
