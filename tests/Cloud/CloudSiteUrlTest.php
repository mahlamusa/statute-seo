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
     * Callback address of the test site with pretty permalinks.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const CALLBACK_URL = 'http://example.test/wp-json/statute-seo/v1/cloud-callback';

    /**
     * Options keyed by name, backing the get_option, update_option and delete_option stubs.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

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
        $this->options = array();
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_option' )->alias(
            function ( $name ) {
                unset( $this->options[ $name ] );
                return true;
            }
        );
        $this->callback_url( self::CALLBACK_URL );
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
        $this->options[ CloudSiteUrl::OPTION ] = 'https://old.example.test/';
        $this->assertTrue( CloudSiteUrl::has_moved() );

        $this->options[ CloudSiteUrl::OPTION ] = 'https://Example.test';
        $this->assertFalse( CloudSiteUrl::has_moved() );
    }

    /**
     * An http home connected from an https request is not a move on a request without TLS.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_not_moved_when_http_home_was_connected_over_https(): void {
        $this->home_option( 'http://example.test/' );
        $this->options[ CloudSiteUrl::OPTION ] = 'https://example.test/';

        $this->assertFalse( CloudSiteUrl::has_moved() );
    }

    /**
     * Switching the home from http to https is a move.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_moved_when_home_switched_from_http_to_https(): void {
        $this->home_option( 'https://example.test/' );
        $this->options[ CloudSiteUrl::OPTION ] = 'http://example.test/';

        $this->assertTrue( CloudSiteUrl::has_moved() );
    }

    /**
     * Another host or path is a move even when only the scheme would match.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_moved_when_http_home_has_another_host_or_path(): void {
        $this->home_option( 'http://example.test/' );

        $this->options[ CloudSiteUrl::OPTION ] = 'https://www.example.test/';
        $this->assertTrue( CloudSiteUrl::has_moved() );

        $this->options[ CloudSiteUrl::OPTION ] = 'https://example.test/blog/';
        $this->assertTrue( CloudSiteUrl::has_moved() );
    }

    /**
     * The same callback address as the one sent when connecting is not a move.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_not_moved_when_callback_address_is_unchanged(): void {
        CloudSiteUrl::remember_callback_url( self::CALLBACK_URL );

        $this->assertFalse( CloudSiteUrl::has_moved() );
    }

    /**
     * Switching permalinks to Plain after connecting changes the callback address, which is a move.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_moved_when_permalinks_switched_to_plain(): void {
        CloudSiteUrl::remember_callback_url( self::CALLBACK_URL );
        $this->callback_url( 'http://example.test/index.php?rest_route=/statute-seo/v1/cloud-callback' );

        $this->assertTrue( CloudSiteUrl::has_moved() );
    }

    /**
     * A callback address sent from an https admin screen is not a move on a request without TLS.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_not_moved_when_callback_address_was_sent_over_https(): void {
        CloudSiteUrl::remember_callback_url( 'https://example.test/wp-json/statute-seo/v1/cloud-callback' );

        $this->assertFalse( CloudSiteUrl::has_moved() );
    }

    /**
     * Forgetting the connection forgets the callback address too, so a reconnect starts clean.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_forget_clears_both_addresses(): void {
        $this->options[ CloudSiteUrl::OPTION ] = 'https://old.example.test/';
        CloudSiteUrl::remember_callback_url( 'http://example.test/old-prefix/statute-seo/v1/cloud-callback' );
        $this->assertTrue( CloudSiteUrl::has_moved() );

        CloudSiteUrl::forget();

        $this->assertSame( array(), $this->options );
        $this->assertFalse( CloudSiteUrl::has_moved() );
    }

    /**
     * Stub rest_url() for the callback route on a request without TLS.
     *
     * Like WordPress, the https scheme argument forces https.
     *
     * @since 1.0.0
     *
     * @param string $callback_url Callback address rest_url() gives for the route.
     *
     * @return void
     */
    private function callback_url( string $callback_url ): void {
        Functions\when( 'rest_url' )->alias(
            static function ( $path = '', $scheme = 'rest' ) use ( $callback_url ) {
                return 'https' === $scheme ? preg_replace( '#^http://#', 'https://', $callback_url ) : $callback_url;
            }
        );
    }

    /**
     * Stub home_url() for a home option on a request without TLS.
     *
     * Like WordPress, the https scheme argument forces https.
     *
     * @since 1.0.0
     *
     * @param string $home Home option.
     *
     * @return void
     */
    private function home_option( string $home ): void {
        Functions\when( 'home_url' )->alias(
            static function ( $path = '', $scheme = null ) use ( $home ) {
                return 'https' === $scheme ? preg_replace( '#^http://#', 'https://', $home ) : $home;
            }
        );
    }
}
