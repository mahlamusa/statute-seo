<?php
/**
 * Tests for InternalLinkResolver.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\InternalLinkResolver;

/**
 * Covers that add_link targets resolve only to local site posts.
 *
 * @covers \StatuteSeo\Optimize\InternalLinkResolver
 */
class InternalLinkResolverTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Only targets that were sent and are still published get their local permalink.
     *
     * @return void
     */
    public function test_resolves_only_site_posts_to_local_permalinks(): void {
        Functions\expect( 'get_posts' )->never();
        Functions\when( 'get_post_status' )->alias(
            static function ( $id ) {
                return 8 === $id ? 'draft' : 'publish';
            }
        );
        Functions\when( 'get_permalink' )->alias(
            static function ( $id ) {
                return 'https://example.test/?p=' . $id;
            }
        );

        $resolver = new InternalLinkResolver( 42, array( 7, '8', 42 ) );

        $this->assertSame( 'https://example.test/?p=7', $resolver( 7 ) );
        $this->assertNull( $resolver( 8 ) );
        $this->assertNull( $resolver( 42 ) );
        $this->assertNull( $resolver( 999 ) );
    }
}
