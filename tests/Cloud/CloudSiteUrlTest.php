<?php
/**
 * Tests for CloudSiteUrl.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\CloudSiteUrl;

/**
 * Covers the site address comparison and the moved check.
 *
 * @covers \StatuteSeo\Cloud\CloudSiteUrl
 */
class CloudSiteUrlTest extends TestCase {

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
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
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
     * A trailing slash and the case of the scheme and host do not matter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_same_ignores_trailing_slash_and_host_case(): void {
        $this->assertTrue( CloudSiteUrl::same( 'https://example.test/', 'https://example.test' ) );
        $this->assertTrue( CloudSiteUrl::same( 'HTTPS://Example.TEST/', 'https://example.test' ) );
        $this->assertTrue( CloudSiteUrl::same( 'https://example.test/blog/', 'https://EXAMPLE.test/blog' ) );
    }

    /**
     * Another scheme, host or path, or a path in another case, is another address.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_same_tells_other_addresses_apart(): void {
        $this->assertFalse( CloudSiteUrl::same( 'http://example.test/', 'https://example.test/' ) );
        $this->assertFalse( CloudSiteUrl::same( 'https://www.example.test/', 'https://example.test/' ) );
        $this->assertFalse( CloudSiteUrl::same( 'https://example.test/Blog/', 'https://example.test/blog/' ) );
        $this->assertFalse( CloudSiteUrl::same( 'https://staging.example.test/', 'https://example.test/' ) );
    }

    /**
     * Nothing remembered never counts as a move.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_not_moved_without_a_remembered_address(): void {
        Functions\when( 'get_option' )->justReturn( '' );

        $this->assertFalse( CloudSiteUrl::has_moved() );
    }

    /**
     * A remembered address other than this site's is a move.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_moved_when_remembered_address_differs(): void {
        Functions\when( 'get_option' )->justReturn( 'https://old.example.test/' );
        $this->assertTrue( CloudSiteUrl::has_moved() );

        Functions\when( 'get_option' )->justReturn( 'https://Example.test' );
        $this->assertFalse( CloudSiteUrl::has_moved() );
    }
}
