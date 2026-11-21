<?php
/**
 * Tests for the dashboard stats cache.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\DashboardController;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use WP_Query;
use WP_REST_Request;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * The dashboard counts are read from the database once and served from the
 * object cache until WordPress reports a post or post meta change.
 *
 * Each test runs in its own process because the tracked post types class is
 * replaced with an alias mock.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\DashboardController
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class DashboardControllerCacheTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Fake database.
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Stub WordPress, the tracked post types and the database.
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

        $this->db        = new CountingWpdb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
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
     * The hero stats are cached until post meta changes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_stats_are_cached_until_a_post_changes(): void {
        $controller    = new DashboardController();
        $this->db->var = 4;

        $first = $controller->get_stats( new WP_REST_Request() )->get_data();
        $reads = $this->db->reads;
        $this->assertSame( 4, $first['stats']['optimized'] );

        $this->db->var = 9;
        $this->assertSame( $first, $controller->get_stats( new WP_REST_Request() )->get_data() );
        $this->assertSame( $reads, $this->db->reads, 'A second call must not query the database.' );

        // WordPress bumps this whenever a post or post meta value is saved.
        wp_cache_set_last_changed( 'posts' );

        $fresh = $controller->get_stats( new WP_REST_Request() )->get_data();
        $this->assertSame( 2 * $reads, $this->db->reads );
        $this->assertSame( 9, $fresh['stats']['optimized'] );
    }

    /**
     * The score distribution is cached until post meta changes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_score_distribution_is_cached_until_a_post_changes(): void {
        $controller    = new DashboardController();
        $this->db->row = array( 'critical' => 2 );

        $first = $controller->get_score_distribution( new WP_REST_Request() )->get_data();
        $this->assertSame( 1, $this->db->reads );
        $this->assertSame( 2, $first['ranges'][0]['count'] );

        $this->db->row = array( 'critical' => 5 );
        $this->assertSame( $first, $controller->get_score_distribution( new WP_REST_Request() )->get_data() );
        $this->assertSame( 1, $this->db->reads, 'A second call must not query the database.' );

        wp_cache_set_last_changed( 'posts' );

        $fresh = $controller->get_score_distribution( new WP_REST_Request() )->get_data();
        $this->assertSame( 2, $this->db->reads );
        $this->assertSame( 5, $fresh['ranges'][0]['count'] );
    }

    /**
     * Content health and its per post type breakdown are cached until post meta changes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_content_health_is_cached_until_a_post_changes(): void {
        $controller = new DashboardController();
        $found      = 3;
        $queries    = 0;

        WP_Query::$handler = static function () use ( &$found, &$queries ): array {
            ++$queries;
            return array(
                'posts'       => array(),
                'found_posts' => $found,
            );
        };

        $first = $controller->get_content_health( new WP_REST_Request() )->get_data();
        $runs  = $queries;
        $this->assertSame( 3, $first['total'] );
        $this->assertSame( 3, $first['issuesByType']['low_score']['post'] );

        $found = 7;
        $this->assertSame( $first, $controller->get_content_health( new WP_REST_Request() )->get_data() );
        $this->assertSame( $runs, $queries, 'A second call must not query the database.' );

        wp_cache_set_last_changed( 'posts' );

        $fresh = $controller->get_content_health( new WP_REST_Request() )->get_data();
        $this->assertSame( 2 * $runs, $queries );
        $this->assertSame( 7, $fresh['total'] );
        $this->assertSame( 7, $fresh['issuesByType']['low_score']['post'] );
    }
}
