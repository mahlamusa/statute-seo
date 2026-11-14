<?php
/**
 * Tests for CategoryBase.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\CategoryBase;

/**
 * CategoryBase test suite.
 *
 * @covers \StatuteSeo\Frontend\CategoryBase
 */
class CategoryBaseTest extends TestCase {

    /**
     * Set up Brain\Monkey with a pretty permalink site at the domain root.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'home_url' )->alias(
            function ( $path = '' ) {
                return 'https://example.com/' . ltrim( $path, '/' );
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'is_wp_error' )->justReturn( false );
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
     * Stub the permalink options.
     *
     * @param string $permalink_structure Permalink structure option.
     * @param string $category_base       Category base option.
     *
     * @return void
     */
    private function stub_options( string $permalink_structure, string $category_base = '' ): void {
        Functions\when( 'get_option' )->alias(
            function ( $name ) use ( $permalink_structure, $category_base ) {
                return 'permalink_structure' === $name ? $permalink_structure : $category_base;
            }
        );
    }

    /**
     * Build a category term.
     *
     * @param string $slug      Category slug.
     * @param int    $parent_id Parent term ID.
     *
     * @return object Category term mock.
     */
    private function make_category( string $slug, int $parent_id = 0 ) {
        $category          = Mockery::mock( 'WP_Term' );
        $category->term_id = 7;
        $category->slug    = $slug;
        $category->parent  = $parent_id;

        return $category;
    }

    /**
     * Category links drop the category base.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_category_link_drops_base(): void {
        $this->stub_options( '/%postname%/' );
        Functions\when( 'get_category' )->justReturn( $this->make_category( 'news' ) );

        $link = ( new CategoryBase() )->strip_category_base_from_link( 'https://example.com/category/news/', 7 );

        $this->assertSame( 'https://example.com/news/', $link );
    }

    /**
     * Child category links keep the parent path without the base.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_child_category_link_keeps_parent_path(): void {
        $this->stub_options( '/%postname%/', 'topics' );
        Functions\when( 'get_category' )->justReturn( $this->make_category( 'local', 3 ) );
        Functions\when( 'get_category_parents' )->justReturn( 'news/local/' );

        $link = ( new CategoryBase() )->strip_category_base_from_link( 'https://example.com/topics/news/local/', 7 );

        $this->assertSame( 'https://example.com/news/local/', $link );
    }

    /**
     * Plain permalinks keep the query string link.
     *
     * @return void
     */
    public function test_plain_permalinks_keep_link(): void {
        $this->stub_options( '' );

        $link = ( new CategoryBase() )->strip_category_base_from_link( 'https://example.com/?cat=7', 7 );

        $this->assertSame( 'https://example.com/?cat=7', $link );
    }

    /**
     * Old base URLs redirect to the stripped URL, keeping pagination.
     *
     * @return void
     */
    public function test_old_base_url_redirect_target(): void {
        $this->stub_options( '/%postname%/' );

        $category_base = new CategoryBase();

        $this->assertSame( 'https://example.com/news/', $category_base->get_redirect_target( '/category/news/' ) );
        $this->assertSame( 'https://example.com/news/page/2/', $category_base->get_redirect_target( '/category/news/page/2/' ) );
        $this->assertSame( '', $category_base->get_redirect_target( '/news/' ) );
        $this->assertSame( '', $category_base->get_redirect_target( '/category-news/' ) );
    }

    /**
     * Old base URLs redirect on sites installed in a subdirectory.
     *
     * @return void
     */
    public function test_old_base_url_redirect_target_in_subdirectory(): void {
        $this->stub_options( '/%postname%/' );
        Functions\when( 'home_url' )->alias(
            function ( $path = '' ) {
                return 'https://example.com/blog/' . ltrim( $path, '/' );
            }
        );

        $this->assertSame( 'https://example.com/blog/news/', ( new CategoryBase() )->get_redirect_target( '/blog/category/news/' ) );
    }
}
