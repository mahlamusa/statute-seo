<?php
/**
 * Tests for the orphan check cache.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\Criteria\NotOrphaned;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use stdClass;
use WP_Post;

/**
 * The count of posts linking to a post is cached until a post changes.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\Criteria\NotOrphaned
 */
class NotOrphanedCacheTest extends TestCase {

    use ObjectCacheStub;

    /**
     * The wpdb global before the test.
     *
     * @var mixed
     */
    private $saved_wpdb;

    /**
     * Set up Brain\Monkey and the object cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/old-post/' );
        $this->saved_wpdb = $GLOBALS['wpdb'] ?? null;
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
     * A second check of the same post does not query; a post change makes it query again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_inbound_link_count_is_cached_until_a_post_changes(): void {
        $db              = new CountingWpdb();
        $db->var         = 0;
        $GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        $post                = new WP_Post( new stdClass() );
        $post->ID            = 7;
        $post->post_date_gmt = '2020-01-01 00:00:00';
        $ctx                 = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();
        $criterion           = new NotOrphaned();

        $this->assertSame( 'warning', $criterion->evaluate( $post, $ctx )->status );
        $this->assertSame( 1, $db->reads );

        $db->var = 3;
        $this->assertSame( 'warning', $criterion->evaluate( $post, $ctx )->status );
        $this->assertSame( 1, $db->reads, 'A second check must not query the database.' );

        // WordPress bumps this whenever a post is saved.
        wp_cache_set_last_changed( 'posts' );

        $this->assertSame( 'pass', $criterion->evaluate( $post, $ctx )->status );
        $this->assertSame( 2, $db->reads );
    }
}
