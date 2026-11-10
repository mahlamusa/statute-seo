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
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\InternalLinkResolver;

/**
 * Covers that add_link targets resolve only to local site posts.
 *
 * @covers \StatuteSeo\Optimize\InternalLinkResolver
 * @covers \StatuteSeo\Optimize\SitePostsProvider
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
     * Allowed targets get their local permalink; others get null.
     *
     * @return void
     */
    public function test_resolves_only_site_posts_to_local_permalinks(): void {
        Functions\expect( 'get_posts' )
            ->once()
            ->with(
                Mockery::on(
                    static function ( $args ) {
                        return 'ids' === $args['fields'] && array( 42 ) === $args['exclude'] && 'publish' === $args['post_status'];
                    }
                )
            )
            ->andReturn( array( 7, '8' ) );
        Functions\when( 'get_permalink' )->alias(
            static function ( $id ) {
                return 'https://example.test/?p=' . $id;
            }
        );

        $resolver = new InternalLinkResolver( 42 );

        $this->assertSame( 'https://example.test/?p=7', $resolver( 7 ) );
        $this->assertSame( 'https://example.test/?p=8', $resolver( 8 ) );
        $this->assertNull( $resolver( 42 ) );
        $this->assertNull( $resolver( 999 ) );
    }
}
