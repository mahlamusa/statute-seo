<?php
namespace StatuteSeo\Tests\Sitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Sitemap\SitemapProviders;

/**
 * Tests for the sitemap provider registry.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Sitemap\SitemapProviders
 */
class SitemapProvidersTest extends TestCase {

    /**
     * Set up Brain Monkey before each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'sanitize_key' )->alias(
            function ( $key ) {
                return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
            }
        );
        Functions\when( 'home_url' )->alias(
            function ( $path = '' ) {
                return 'https://example.com' . $path;
            }
        );
        Functions\when( 'add_query_arg' )->alias(
            static function ( $args, $url ) {
                return $url . '?' . http_build_query( $args );
            }
        );
        SitemapUrlTest::use_permalinks( 'pretty' );
    }

    /**
     * Tear down Brain Monkey after each test.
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
     * Default filter application returns no providers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_all_empty_by_default(): void {
        $this->assertSame( array(), SitemapProviders::get_all() );
    }

    /**
     * Providers registered via the filter are returned keyed by slug.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_all_returns_registered_providers(): void {
        $provider = array(
            'generate'   => static function (): string {
                return '<xml />';
            },
            'lastmod'    => static function (): string {
                return '2026-11-10T00:00:00+00:00';
            },
            'is_enabled' => static function (): bool {
                return true;
            },
        );

        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn( array( 'news' => $provider ) );

        $all = SitemapProviders::get_all();

        $this->assertArrayHasKey( 'news', $all );
        $this->assertSame( $provider, $all['news'] );
    }

    /**
     * Invalid entries are dropped: bad slugs, non-arrays, missing/uncallable generate.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_all_drops_invalid_entries(): void {
        $good = array(
            'generate' => static function (): string {
                return '<xml />';
            },
        );

        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'News!'  => $good,
                    'bad'    => array(
                        'lastmod' => static function (): string {
                            return 'x';
                        },
                    ),
                    'broken' => 'not-an-array',
                    'nocall' => array( 'generate' => 'this_function_does_not_exist_zz' ),
                    'good'   => $good,
                )
            );

        $all = SitemapProviders::get_all();

        $this->assertSame( array( 'good' ), array_keys( $all ) );
    }

    /**
     * Index entries expose the provider URL and lastmod.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_index_entries_builds_loc_and_lastmod(): void {
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'news' => array(
                        'generate' => static function (): string {
                            return '<xml />';
                        },
                        'lastmod'  => static function (): string {
                            return '2026-11-10T08:30:00+00:00';
                        },
                    ),
                )
            );

        $entries = SitemapProviders::get_index_entries();

        $this->assertCount( 1, $entries );
        $this->assertSame( 'https://example.com/news-sitemap.xml', $entries[0]['loc'] );
        $this->assertSame( '2026-11-10T08:30:00+00:00', $entries[0]['lastmod'] );
    }

    /**
     * Under plain permalinks the index entry uses the provider query var.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_index_entries_uses_query_var_under_plain_permalinks(): void {
        SitemapUrlTest::use_permalinks( 'plain' );
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'news' => array(
                        'generate' => static function (): string {
                            return '<xml />';
                        },
                    ),
                )
            );

        $entries = SitemapProviders::get_index_entries();

        $this->assertSame( 'https://example.com/?statute_seo_sitemap_provider=news', $entries[0]['loc'] );
    }

    /**
     * An empty lastmod from a provider falls back to the current time.
     *
     * An empty lastmod element would fail sitemap schema validation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_index_entries_falls_back_when_lastmod_is_empty(): void {
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'news' => array(
                        'generate' => static function (): string {
                            return '<xml />';
                        },
                        'lastmod'  => static function (): string {
                            return '';
                        },
                    ),
                )
            );

        $entries = SitemapProviders::get_index_entries();

        $this->assertNotSame( '', $entries[0]['lastmod'] );
    }

    /**
     * Disabled providers are omitted from the index; enabled ones appear.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_index_entries_skips_disabled_providers(): void {
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'off' => array(
                        'generate'   => static function (): string {
                            return '<xml />';
                        },
                        'is_enabled' => static function (): bool {
                            return false;
                        },
                    ),
                    'on'  => array(
                        'generate'   => static function (): string {
                            return '<xml />';
                        },
                        'is_enabled' => static function (): bool {
                            return true;
                        },
                    ),
                )
            );

        $entries = SitemapProviders::get_index_entries();

        $this->assertCount( 1, $entries );
        $this->assertSame( 'https://example.com/on-sitemap.xml', $entries[0]['loc'] );
    }

    /**
     * The generate() callback returns the provider XML.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_generate_returns_provider_xml(): void {
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'news' => array(
                        'generate' => static function (): string {
                            return '<urlset>news</urlset>';
                        },
                    ),
                )
            );

        $this->assertSame( '<urlset>news</urlset>', SitemapProviders::generate( 'news' ) );
    }

    /**
     * The generate() call returns false for unknown slugs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_generate_returns_false_for_unknown_slug(): void {
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn( array() );

        $this->assertFalse( SitemapProviders::generate( 'missing' ) );
    }

    /**
     * The generate() call returns false for a disabled provider.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_generate_returns_false_for_disabled_provider(): void {
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'news' => array(
                        'generate'   => static function (): string {
                            return '<urlset />';
                        },
                        'is_enabled' => static function (): bool {
                            return false;
                        },
                    ),
                )
            );

        $this->assertFalse( SitemapProviders::generate( 'news' ) );
    }

    /**
     * A provider whose generate callback returns a non-string is rejected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_generate_rejects_non_string_output(): void {
        Monkey\Filters\expectApplied( 'statute_seo_sitemap_providers' )
            ->once()
            ->andReturn(
                array(
                    'news' => array(
                        'generate' => static function () {
                            return false;
                        },
                    ),
                )
            );

        $this->assertFalse( SitemapProviders::generate( 'news' ) );
    }
}
