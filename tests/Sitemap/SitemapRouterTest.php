<?php
/**
 * Tests for the sitemap router hooks.
 *
 * @package StatuteSeo\Tests\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Sitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use StatuteSeo\Sitemap\SitemapRouter;

/**
 * Checks that sitemap URLs skip canonical redirects and that core sitemaps are replaced.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Sitemap\SitemapRouter
 */
class SitemapRouterTest extends TestCase {

    /**
     * Query vars returned by the get_query_var stub.
     *
     * @var array<string, mixed>
     */
    private array $query_vars = array();

    /**
     * Set up Brain Monkey and the query var stub.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->query_vars = array();
        Functions\when( 'get_query_var' )->alias(
            function ( $name, $fallback = '' ) {
                return $this->query_vars[ $name ] ?? $fallback;
            }
        );
    }

    /**
     * Tear down Brain Monkey.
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
     * The router registers the canonical, core sitemap and redirect hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_hooks_adds_canonical_and_core_sitemap_filters(): void {
        $router = new SitemapRouter();
        $router->register_hooks();

        $this->assertSame( 10, has_filter( 'redirect_canonical', array( $router, 'disable_canonical_redirect' ) ) );
        $this->assertSame( 10, has_filter( 'wp_sitemaps_enabled', '__return_false' ) );
        $this->assertSame( 1, has_action( 'template_redirect', array( $router, 'redirect_core_sitemap' ) ) );
    }

    /**
     * A sitemap request cancels the canonical redirect.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_canonical_redirect_is_cancelled_for_sitemap_requests(): void {
        $this->query_vars['statute_seo_sitemap'] = 'index';

        $this->assertFalse( ( new SitemapRouter() )->disable_canonical_redirect( 'http://example.test/sitemap_index.xml/' ) );
    }

    /**
     * A provider sitemap request cancels the canonical redirect.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_canonical_redirect_is_cancelled_for_provider_sitemap_requests(): void {
        $this->query_vars['statute_seo_sitemap_provider'] = 'news';

        $this->assertFalse( ( new SitemapRouter() )->disable_canonical_redirect( 'http://example.test/news-sitemap.xml/' ) );
    }

    /**
     * A cached provider sitemap is not served once its provider is gone.
     *
     * The cache can still hold XML for a provider that was just disabled or
     * removed, so the registry must be checked before the cache is read.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cached_provider_sitemap_is_not_served_when_provider_is_unregistered(): void {
        $this->query_vars['statute_seo_sitemap_provider'] = 'news';

        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\expect( 'get_transient' )->never();
        Functions\expect( 'status_header' )->once()->with( 404 );

        $wp_query = Mockery::mock();
        $wp_query->shouldReceive( 'set_404' )->once();
        $GLOBALS['wp_query'] = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The router reads the global query; the test swaps in a mock and removes it afterwards.

        ( new SitemapRouter() )->handle_request();

        unset( $GLOBALS['wp_query'] );
        $this->addToAssertionCount( 1 );
    }

    /**
     * Other requests keep their canonical redirect.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_canonical_redirect_is_kept_for_other_requests(): void {
        $url = 'http://example.test/hello-world/';

        $this->assertSame( $url, ( new SitemapRouter() )->disable_canonical_redirect( $url ) );
    }

    /**
     * A core sitemap request is sent to the sitemap index with a 301.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_core_sitemap_request_redirects_to_sitemap_index(): void {
        $this->query_vars['sitemap'] = 'index';

        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'http://example.test' . $path;
            }
        );
        Functions\expect( 'wp_safe_redirect' )
            ->once()
            ->with( 'http://example.test/sitemap_index.xml', 301 )
            ->andThrow( new RuntimeException( 'redirected' ) );

        $this->expectExceptionMessage( 'redirected' );
        ( new SitemapRouter() )->redirect_core_sitemap();
    }

    /**
     * Requests that are not core sitemaps are left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_requests_are_not_redirected(): void {
        Functions\expect( 'wp_safe_redirect' )->never();

        ( new SitemapRouter() )->redirect_core_sitemap();

        $this->addToAssertionCount( 1 );
    }
}
