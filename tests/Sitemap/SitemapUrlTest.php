<?php
/**
 * Tests for the sitemap URL builder.
 *
 * @package StatuteSeo\Tests\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Sitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Sitemap\SitemapRouter;
use StatuteSeo\Sitemap\SitemapUrl;

/**
 * Sitemap URLs keep their pretty paths under pretty permalinks and use the
 * router's query vars under plain permalinks, where no rewrite rule exists.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Sitemap\SitemapUrl
 */
class SitemapUrlTest extends TestCase {

    /**
     * Set up Brain Monkey and the URL stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        self::stub_url_functions();
    }

    /**
     * Tear down Brain Monkey and the rewrite global.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wp_rewrite'] );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Stub home_url() and add_query_arg() with their WordPress output.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function stub_url_functions(): void {
        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
        Functions\when( 'add_query_arg' )->alias(
            static function ( $args, $url ) {
                return $url . '?' . http_build_query( $args );
            }
        );
    }

    /**
     * Put a rewrite object for the given permalink mode in the global.
     *
     * @since 1.0.0
     *
     * @param string $mode One of `pretty`, `index` or `plain`.
     *
     * @return void
     */
    public static function use_permalinks( string $mode ): void {
        $rewrite        = Mockery::mock();
        $rewrite->index = 'index.php';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( 'plain' !== $mode );
        $rewrite->shouldReceive( 'using_index_permalinks' )->andReturn( 'index' === $mode );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Stands in for the rewrite object.
    }

    /**
     * Pretty permalinks keep the existing sitemap paths.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pretty_permalinks_use_pretty_paths(): void {
        self::use_permalinks( 'pretty' );

        $this->assertSame( 'https://example.test/sitemap_index.xml', SitemapUrl::index() );
        $this->assertSame( 'https://example.test/sitemap-post-2.xml', SitemapUrl::child( 'post', 2 ) );
        $this->assertSame( 'https://example.test/sitemap-author-1.xml', SitemapUrl::child( 'author', 1 ) );
        $this->assertSame( 'https://example.test/news-sitemap.xml', SitemapUrl::provider( 'news' ) );
    }

    /**
     * Plain permalinks use the router's query vars.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_plain_permalinks_use_query_vars(): void {
        self::use_permalinks( 'plain' );

        $this->assertSame( 'https://example.test/?statute_seo_sitemap=index', SitemapUrl::index() );
        $this->assertSame( 'https://example.test/?statute_seo_sitemap=post_tag&statute_seo_sitemap_page=3', SitemapUrl::child( 'post_tag', 3 ) );
        $this->assertSame( 'https://example.test/?statute_seo_sitemap_provider=news', SitemapUrl::provider( 'news' ) );
    }

    /**
     * Index permalinks keep the index.php prefix WordPress routes behind.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_index_permalinks_keep_the_index_prefix(): void {
        self::use_permalinks( 'index' );

        $this->assertSame( 'https://example.test/index.php/sitemap_index.xml', SitemapUrl::index() );
        $this->assertSame( 'https://example.test/index.php/sitemap-page-1.xml', SitemapUrl::child( 'page', 1 ) );
    }

    /**
     * Every query var in a plain permalink URL is one the router registers.
     *
     * WordPress only reads registered query vars from the query string, so
     * an unregistered one would leave the URL showing the home page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_router_registers_every_query_var_of_plain_urls(): void {
        self::use_permalinks( 'plain' );

        $registered = ( new SitemapRouter() )->register_query_vars( array() );
        $urls       = array( SitemapUrl::index(), SitemapUrl::child( 'post', 2 ), SitemapUrl::provider( 'news' ) );

        foreach ( $urls as $url ) {
            parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $vars ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- WordPress is not loaded in unit tests.
            foreach ( array_keys( $vars ) as $var ) {
                $this->assertContains( $var, $registered, $url );
            }
        }
    }
}
