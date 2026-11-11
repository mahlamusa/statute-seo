<?php
/**
 * Tests for RobotsNotNoindex.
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
use StatuteSeo\Audit\Criteria\RobotsNotNoindex;
use stdClass;
use WP_Post;

/**
 * RobotsNotNoindex test suite.
 *
 * @covers \StatuteSeo\Audit\Criteria\RobotsNotNoindex
 */
class RobotsNotNoindexTest extends TestCase {

    /**
     * Set up Brain\Monkey and stub translation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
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
        parent::tearDown();
    }

    /**
     * Run the criterion against a post whose robots meta holds the given value.
     *
     * @since 1.0.0
     *
     * @param mixed $robots Stored `_statute_seo_robots` value.
     *
     * @return string The result status.
     */
    private function status_for( $robots ): string {
        Functions\expect( 'get_post_meta' )->once()->with( 7, '_statute_seo_robots', true )->andReturn( $robots );

        $post     = new WP_Post( new stdClass() );
        $post->ID = 7;
        $ctx      = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();

        return ( new RobotsNotNoindex() )->evaluate( $post, $ctx )->status;
    }

    /**
     * A noindex directive in the robots list fails the criterion.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_noindex_in_robots_list_fails(): void {
        $this->assertSame( 'fail', $this->status_for( array( 'nofollow', 'noindex' ) ) );
    }

    /**
     * A robots list without noindex passes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_list_without_noindex_passes(): void {
        $this->assertSame( 'pass', $this->status_for( array( 'nofollow' ) ) );
    }

    /**
     * No robots meta at all passes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_robots_meta_passes(): void {
        $this->assertSame( 'pass', $this->status_for( '' ) );
    }
}
