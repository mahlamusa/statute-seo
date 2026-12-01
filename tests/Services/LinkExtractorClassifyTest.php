<?php
/**
 * Tests for LinkExtractor::classify_url().
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\LinkExtractor;

/**
 * A URL is on this site when its host matches, ignoring only a whole leading www. label.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\LinkExtractor
 */
class LinkExtractorClassifyTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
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
     * Cases of URL, site host and expected type.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function cases(): array {
        return array(
            'same host'                      => array( 'https://example.com/a', 'example.com', 'internal' ),
            'www on the link only'           => array( 'https://www.example.com/a', 'example.com', 'internal' ),
            'www on the site only'           => array( 'https://example.com/a', 'www.example.com', 'internal' ),
            'relative'                       => array( '/wp-content/a.jpg', 'example.com', 'internal' ),
            'other host'                     => array( 'https://other.com/a', 'example.com', 'external' ),
            'leading w and dot not www'      => array( 'https://eb.com/a', 'www.web.com', 'external' ),
            'single w label is another host' => array( 'https://w.example.com/a', 'example.com', 'external' ),
            'web subdomain is another host'  => array( 'https://web.example.com/a', 'example.com', 'external' ),
        );
    }

    /**
     * Classify a URL against a site host.
     *
     * @since 1.0.0
     *
     * @dataProvider cases
     *
     * @param string $url       URL.
     * @param string $site_host Site host.
     * @param string $expected  Expected type.
     *
     * @return void
     */
    public function test_classify_url( string $url, string $site_host, string $expected ): void {
        $this->assertSame( $expected, LinkExtractor::classify_url( $url, $site_host ) );
    }
}
