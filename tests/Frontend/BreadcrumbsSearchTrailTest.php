<?php
/**
 * Tests for the breadcrumb trail of search results pages.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\Breadcrumbs;
use WP_Post_Type;

require_once __DIR__ . '/stubs/WP_Post_Type.php';

/**
 * A search ends with the search crumb, after the archive crumb when the search
 * is scoped to a post type archive, and its URL keeps that post type.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\Breadcrumbs
 */
class BreadcrumbsSearchTrailTest extends TestCase {

    /**
     * Set up Brain\Monkey and the WordPress functions every search trail uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return $default_value;
            }
        );

        Functions\when( '__' )->returnArg();
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( false );
        Functions\when( 'is_tag' )->justReturn( false );
        Functions\when( 'is_tax' )->justReturn( false );
        Functions\when( 'is_search' )->justReturn( true );
        Functions\when( 'get_search_query' )->justReturn( 'term' );
        Functions\when( 'get_search_link' )->justReturn( 'https://example.test/search/term/' );
        Functions\when( 'add_query_arg' )->alias(
            static function ( $key, $value, $url ) {
                return $url . '?' . $key . '=' . $value;
            }
        );
        Functions\when( 'get_post_type_archive_link' )->alias(
            static function ( $post_type ) {
                return 'https://example.test/' . $post_type . '/';
            }
        );
        Functions\when( 'apply_filters' )->returnArg( 2 );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Make the search a search of the given post type archive.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type key.
     *
     * @return void
     */
    private function query_archive( string $post_type ): void {
        $post_type_obj         = new WP_Post_Type();
        $post_type_obj->name   = $post_type;
        $post_type_obj->labels = (object) array( 'name' => 'Documentation' );

        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post_type_obj );
    }

    /**
     * A search of a post type archive ends with the search crumb after the archive crumb.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_archive_search_ends_with_the_search_crumb(): void {
        $this->query_archive( 'licensio_article' );

        $this->assertSame(
            array(
                array(
                    'name' => 'Home',
                    'url'  => 'https://example.test/',
                ),
                array(
                    'name' => 'Documentation',
                    'url'  => 'https://example.test/licensio_article/',
                ),
                array(
                    'name' => 'Search: term',
                    'url'  => 'https://example.test/search/term/?post_type=licensio_article',
                ),
            ),
            Breadcrumbs::build_items()
        );
    }

    /**
     * A site-wide search ends with the search crumb right after Home.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_site_search_ends_with_the_search_crumb(): void {
        Functions\when( 'is_post_type_archive' )->justReturn( false );
        Functions\when( 'is_author' )->justReturn( false );

        $this->assertSame(
            array(
                array(
                    'name' => 'Home',
                    'url'  => 'https://example.test/',
                ),
                array(
                    'name' => 'Search: term',
                    'url'  => 'https://example.test/search/term/',
                ),
            ),
            Breadcrumbs::build_items()
        );
    }

    /**
     * The search URL of an archive search keeps the post type.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_archive_search_url_keeps_the_post_type(): void {
        $this->query_archive( 'licensio_article' );

        $this->assertSame( 'https://example.test/search/term/?post_type=licensio_article', Breadcrumbs::get_search_url() );
    }

    /**
     * The search URL of a site-wide search is the search link.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_site_search_url_is_the_search_link(): void {
        Functions\when( 'is_post_type_archive' )->justReturn( false );

        $this->assertSame( 'https://example.test/search/term/', Breadcrumbs::get_search_url() );
    }
}
