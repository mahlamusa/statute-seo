<?php
/**
 * Tests for the score snapshot stats cache.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\ScoreHistoryService;
use StatuteSeo\Services\SeoFilterQuery;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use WP_Query;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * The snapshot stats are read from the database once and served from the
 * object cache until WordPress reports a post or post meta change.
 *
 * Each test runs in its own process because the tracked post types class is
 * replaced with an alias mock.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\ScoreHistoryService
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ScoreHistoryServiceCacheTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Set up Brain\Monkey, the object cache and the options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        Mockery::mock( 'alias:\StatuteSeo\TrackedPostTypes' )->shouldReceive( 'get' )->andReturn( array( 'post' ) );
        Functions\when( 'current_time' )->justReturn( '2026-11-17' );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        WP_Query::$handler = null;
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A second snapshot reuses the cached stats; a post change makes the next one query again.
     *
     * The average score is read with one database query; the missing meta and
     * low score counts come from the SeoIssueCounts queries.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_stats_are_cached_until_a_post_changes(): void {
        $db              = new CountingWpdb();
        $db->results     = array( (object) array( 'score' => '30' ) );
        $GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        $counts            = array(
            'missing_meta' => 2,
            'low_score'    => 1,
        );
        $queries           = 0;
        WP_Query::$handler = static function ( array $args ) use ( &$counts, &$queries ): array {
            ++$queries;
            $key = SeoFilterQuery::clause( 'low_score' ) === $args['meta_query'][0] ? 'low_score' : 'missing_meta';

            return array(
                'posts'       => array(),
                'found_posts' => $counts[ $key ],
            );
        };

        $first = ScoreHistoryService::record_snapshot();
        $this->assertSame( 1, $db->reads );
        $this->assertSame( 2, $queries );
        $this->assertSame(
            array(
                'date'          => '2026-11-17',
                'avg_score'     => 30,
                'posts_audited' => 1,
                'missing_meta'  => 2,
                'low_score'     => 1,
            ),
            $first
        );

        $db->results         = array( (object) array( 'score' => '90' ) );
        $counts['low_score'] = 0;
        $this->assertSame( $first, ScoreHistoryService::record_snapshot() );
        $this->assertSame( 1, $db->reads, 'A second snapshot must not query the database.' );
        $this->assertSame( 2, $queries, 'A second snapshot must not count again.' );

        // WordPress bumps this whenever a post or post meta value is saved.
        wp_cache_set_last_changed( 'posts' );

        $fresh = ScoreHistoryService::record_snapshot();
        $this->assertSame( 2, $db->reads );
        $this->assertSame( 90, $fresh['avg_score'] );
        $this->assertSame( 0, $fresh['low_score'] );
    }
}
