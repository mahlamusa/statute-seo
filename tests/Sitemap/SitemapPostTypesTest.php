<?php
/**
 * Tests for the post types the sitemap lists.
 *
 * @package StatuteSeo\Tests\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Sitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Sitemap\SitemapPostTypes;

/**
 * Checks that Elementor landing pages are listed like pages.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Sitemap\SitemapPostTypes
 */
class SitemapPostTypesTest extends TestCase {

    /**
     * Stored statute_seo_settings option.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $settings = array();

    /**
     * Whether Elementor has registered its landing page post type.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $landing_pages = true;

    /**
     * Set up Brain Monkey, the settings option and the post type check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->settings      = array();
        $this->landing_pages = true;
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) {
                return 'statute_seo_settings' === $key ? $this->settings : $fallback;
            }
        );
        Functions\when( 'post_type_exists' )->alias(
            function ( $type ): bool {
                return SitemapPostTypes::LANDING_PAGE !== $type || $this->landing_pages;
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
     * With pages tracked, Elementor landing pages are listed too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_landing_pages_are_listed_with_pages(): void {
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), SitemapPostTypes::get() );
    }

    /**
     * Without Elementor's landing page post type, the tracked types are listed as they are.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_landing_pages_without_elementor(): void {
        $this->landing_pages = false;

        $this->assertSame( array( 'post', 'page' ), SitemapPostTypes::get() );
    }

    /**
     * Landing pages follow pages: not listed when pages are not tracked, and listed once when ticked themselves.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_landing_pages_follow_pages(): void {
        $this->settings = array( 'optimization' => array( 'post_types' => array( 'post' ) ) );
        $this->assertSame( array( 'post' ), SitemapPostTypes::get() );

        $this->settings = array( 'optimization' => array( 'post_types' => array( 'page', 'e-landing-page' ) ) );
        $this->assertSame( array( 'page', 'e-landing-page' ), SitemapPostTypes::get() );
    }
}
