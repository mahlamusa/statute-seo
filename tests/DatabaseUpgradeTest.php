<?php
/**
 * Unit tests for the database schema upgrade gate.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Database;

/**
 * Unit tests for Database::maybe_upgrade().
 *
 * The install path runs dbDelta() from wp-admin, so it is covered by the
 * runtime upgrade test; these tests cover the version gate.
 *
 * @covers \StatuteSeo\Database
 *
 * @since 1.0.0
 */
class DatabaseUpgradeTest extends TestCase {

    /**
     * Set up Brain Monkey before each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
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
        parent::tearDown();
    }

    /**
     * A site already on the current schema version is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_maybe_upgrade_skips_when_schema_is_current(): void {
        Functions\expect( 'get_option' )
            ->once()
            ->with( Database::SCHEMA_VERSION_OPTION )
            ->andReturn( Database::SCHEMA_VERSION );
        Functions\expect( 'update_option' )->never();
        Functions\expect( 'delete_transient' )->never();

        Database::maybe_upgrade();

        $this->addToAssertionCount( 1 );
    }

    /**
     * A stale site waits while a failed upgrade is backing off.
     *
     * Without the backoff, a site whose database user cannot ALTER tables
     * would rerun every dbDelta() on each request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_maybe_upgrade_waits_while_a_failed_upgrade_backs_off(): void {
        Functions\when( 'get_option' )->justReturn( '1.0' );
        Functions\expect( 'get_transient' )
            ->once()
            ->with( Database::UPGRADE_RETRY_TRANSIENT )
            ->andReturn( 1 );
        Functions\expect( 'update_option' )->never();

        Database::maybe_upgrade();

        $this->addToAssertionCount( 1 );
    }

    /**
     * The schema version moves past 1.0 so installs created before the
     * redirect extension columns are upgraded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_schema_version_is_bumped_for_redirect_extension_columns(): void {
        $this->assertTrue( version_compare( Database::SCHEMA_VERSION, '1.0', '>' ) );
    }
}
