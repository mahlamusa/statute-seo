<?php
/**
 * Tests for the sitemap check of the site audit.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Audit\SiteAuditEngine;

/**
 * The audit probes the sitemap index WordPress core reports, which follows the
 * permalink structure, instead of a fixed address that only works with pretty
 * permalinks.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\SiteAuditEngine
 */
class SiteAuditEngineSitemapTest extends TestCase {

    /**
     * URLs probed, in order.
     *
     * @var string[]
     */
    private array $probed = array();

    /**
     * Set up Brain\Monkey and the HTTP stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->probed = array();

        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['code'];
            }
        );
        Functions\when( 'wp_remote_retrieve_header' )->alias(
            static function ( $response ) {
                return $response['type'];
            }
        );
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
     * Run the sitemap check with the given module state, core sitemap index and responses.
     *
     * @since 1.0.0
     *
     * @param bool                                                   $module_on Whether the plugin's Sitemap module is on.
     * @param string|null                                            $core_url  Core sitemap index URL, or null when core sitemaps are off.
     * @param array<string, array{code: int, type: string|string[]}> $responses Response by URL; other URLs answer 404.
     *
     * @return bool Whether the audit found a sitemap.
     */
    private function has_sitemap( bool $module_on, ?string $core_url, array $responses ): bool {
        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->with( 'sitemap' )->andReturn( $module_on );

        $index = Mockery::mock();
        $index->shouldReceive( 'get_index_url' )->andReturn( (string) $core_url );
        $server = Mockery::mock();
        $server->shouldReceive( 'sitemaps_enabled' )->andReturn( null !== $core_url );
        $server->index = $index;
        Functions\when( 'wp_sitemaps_get_server' )->justReturn( $server );

        Functions\when( 'wp_remote_get' )->alias(
            function ( $url ) use ( $responses ) {
                $this->probed[] = $url;
                return $responses[ $url ] ?? array(
                    'code' => 404,
                    'type' => 'text/html',
                );
            }
        );

        $method = new ReflectionMethod( SiteAuditEngine::class, 'has_sitemap' );
        $method->setAccessible( true );

        return $method->invoke( new SiteAuditEngine() );
    }

    /**
     * With plain permalinks the audit finds core's sitemap at its query-string address and ignores the home page answer.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_finds_core_sitemap_with_plain_permalinks(): void {
        $found = $this->has_sitemap(
            false,
            'https://example.test/?sitemap=index',
            array(
                'https://example.test/sitemap_index.xml' => array(
                    'code' => 200,
                    'type' => 'text/html; charset=UTF-8',
                ),
                'https://example.test/?sitemap=index'    => array(
                    'code' => 200,
                    'type' => 'application/xml; charset=UTF-8',
                ),
            )
        );

        $this->assertTrue( $found );
        $this->assertSame( array( 'https://example.test/sitemap_index.xml', 'https://example.test/?sitemap=index' ), $this->probed );
    }

    /**
     * With pretty permalinks the audit finds core's sitemap at the address core reports.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_finds_core_sitemap_with_pretty_permalinks(): void {
        $found = $this->has_sitemap(
            false,
            'https://example.test/wp-sitemap.xml',
            array(
                'https://example.test/wp-sitemap.xml' => array(
                    'code' => 200,
                    'type' => 'application/xml; charset=UTF-8',
                ),
            )
        );

        $this->assertTrue( $found );
    }

    /**
     * Another SEO plugin's sitemap index is found while core sitemaps are off, and core is not asked for its URL.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_finds_other_plugin_sitemap_when_core_sitemaps_are_off(): void {
        $found = $this->has_sitemap(
            false,
            null,
            array(
                'https://example.test/sitemap_index.xml' => array(
                    'code' => 200,
                    'type' => 'text/xml',
                ),
            )
        );

        $this->assertTrue( $found );
        $this->assertSame( array( 'https://example.test/sitemap_index.xml' ), $this->probed );
    }

    /**
     * A Content-Type header sent twice comes back as an array and still counts as XML.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_repeated_content_type_header_is_read(): void {
        $found = $this->has_sitemap(
            false,
            null,
            array(
                'https://example.test/sitemap_index.xml' => array(
                    'code' => 200,
                    'type' => array( 'application/xml', 'application/xml; charset=UTF-8' ),
                ),
            )
        );

        $this->assertTrue( $found );
    }

    /**
     * No sitemap is reported when every address answers with a page that is not XML.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_html_answers_are_not_a_sitemap(): void {
        $html  = array(
            'code' => 200,
            'type' => 'text/html',
        );
        $found = $this->has_sitemap(
            false,
            'https://example.test/?sitemap=index',
            array(
                'https://example.test/sitemap_index.xml' => $html,
                'https://example.test/?sitemap=index'    => $html,
            )
        );

        $this->assertFalse( $found );
    }

    /**
     * The plugin's own Sitemap module counts without a network probe.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_own_sitemap_module_needs_no_probe(): void {
        $this->assertTrue( $this->has_sitemap( true, null, array() ) );
        $this->assertSame( array(), $this->probed );
    }
}
