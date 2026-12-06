<?php
/**
 * Tests that direct writers invalidate the cached reads.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RankMathMigrationService;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use StatuteSeo\Utils\QueryCache;

/**
 * Writes that skip the WordPress API must invalidate the cached reads of the
 * tables they change, or the cached reads would keep serving old data.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\RankMathMigrationService
 */
class QueryCacheWritersTest extends TestCase {

    use ObjectCacheStub;

    /**
     * The wpdb global before the test.
     *
     * @var mixed
     */
    private $saved_wpdb;

    /**
     * Fake database.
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
     * Importing Rank Math 404 logs invalidates the cached 404 log reads.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rank_math_404_import_invalidates_cached_404_reads(): void {
        $this->db->var     = 'wp_rank_math_404_logs';
        $this->db->results = array(
            array(
                'uri'            => '/gone',
                'times_accessed' => 2,
                'referer'        => null,
                'user_agent'     => null,
            ),
        );
        $key               = QueryCache::key( 'read', array( QueryCache::LOGS_404 ), array() );
        Functions\expect( 'current_time' )->once()->with( 'mysql' )->andReturn( '2026-11-14 10:00:00' );

        $this->assertSame( 1, RankMathMigrationService::migrate_404_logs()['migrated'] );

        $this->assertSame( array( 'insert wp_statute_seo_404_logs' ), $this->db->writes );
        $this->assertNotSame( $key, QueryCache::key( 'read', array( QueryCache::LOGS_404 ), array() ) );
    }
}
