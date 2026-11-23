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
 * Unit tests for Database::maybe_upgrade() and the install completion check.
 *
 * The install path runs dbDelta() from wp-admin, so it is covered by the
 * runtime upgrade test; these tests cover the version gate and
 * Database::tables_exist(), which decides whether install() records the
 * schema version.
 *
 * @covers \StatuteSeo\Database
 *
 * @since 1.0.0
 */
class DatabaseUpgradeTest extends TestCase {

    /**
     * The wpdb global before the test.
     *
     * @var mixed
     */
    private $saved_wpdb;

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
        $this->saved_wpdb = $GLOBALS['wpdb'] ?? null;
    }

    /**
     * Restore wpdb and tear down Brain Monkey after each test.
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
     * A site without a recorded schema version waits while a failed install is backing off.
     *
     * Without the backoff, a site whose database user cannot create tables
     * would rerun every dbDelta() on each request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_maybe_upgrade_waits_while_a_failed_upgrade_backs_off(): void {
        Functions\when( 'get_option' )->justReturn( false );
        Functions\expect( 'get_transient' )
            ->once()
            ->with( Database::UPGRADE_RETRY_TRANSIENT )
            ->andReturn( 1 );
        Functions\expect( 'update_option' )->never();

        Database::maybe_upgrade();

        $this->addToAssertionCount( 1 );
    }

    /**
     * The schema starts at 1.0 for the first release.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_schema_version_starts_at_one(): void {
        $this->assertSame( '1.0', Database::SCHEMA_VERSION );
    }

    /**
     * The install is complete when every plugin table exists.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_tables_exist_when_every_table_is_present(): void {
        $db              = $this->schema_wpdb( array() );
        $GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        $this->assertTrue( Database::tables_exist() );
        $this->assertSame( Database::tables(), $db->checked );
    }

    /**
     * One missing table leaves the install incomplete, so it is retried.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_tables_exist_is_false_when_a_table_is_missing(): void {
        $GLOBALS['wpdb'] = $this->schema_wpdb( array( 'wp_statute_seo_ai_messages' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        $this->assertFalse( Database::tables_exist() );
    }

    /**
     * A wpdb stand-in that answers SHOW TABLES LIKE for every table but the missing ones.
     *
     * @since 1.0.0
     *
     * @param string[] $missing Table names the database does not have.
     *
     * @return object wpdb stand-in recording the tables it was asked about.
     */
    private function schema_wpdb( array $missing ) {
        return new class( $missing ) {

            /**
             * Table prefix.
             *
             * @var string
             */
            public $prefix = 'wp_';

            /**
             * Tables asked about, in order.
             *
             * @var string[]
             */
            public $checked = array();

            /**
             * Tables the database does not have.
             *
             * @var string[]
             */
            private $missing;

            /**
             * Remember the missing tables.
             *
             * @param string[] $missing Table names the database does not have.
             */
            public function __construct( array $missing ) {
                $this->missing = $missing;
            }

            /**
             * Return the table name the query asks about.
             *
             * @param string $sql  Query.
             * @param string $name Table name.
             *
             * @return string
             */
            public function prepare( $sql, $name ) {
                return $name;
            }

            /**
             * Answer SHOW TABLES LIKE with the table name, or null when it is missing.
             *
             * @param string $name Table name from prepare().
             *
             * @return string|null
             */
            public function get_var( $name ) {
                $this->checked[] = $name;
                return in_array( $name, $this->missing, true ) ? null : $name;
            }
        };
    }
}
