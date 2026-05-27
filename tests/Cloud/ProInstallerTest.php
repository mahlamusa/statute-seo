<?php
/**
 * Tests for ProInstaller.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\Hub\ProInstaller;
use StatuteSeo\Cloud\Hub\ProOfferStore;

/**
 * ProInstaller test suite.
 *
 * @covers \StatuteSeo\Cloud\Hub\ProInstaller
 */
class ProInstallerTest extends TestCase {

    /**
     * Set up Brain\Monkey + WP-function stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
            return $thing instanceof \WP_Error;
            }
        );
        Functions\when( 'wp_parse_url' )->alias(
            static function ( $url, $component = -1 ) {
            return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Stubbing wp_parse_url itself.
            }
        );
        Functions\when( 'wp_delete_file' )->alias(
            static function ( $path ) {
            if ( is_file( $path ) ) {
                unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Stubbing wp_delete_file itself.
            }
            }
        );
        Functions\when( 'update_option' )->justReturn( true );
    }

    /**
     * Tear down Brain\Monkey + Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build a connected Account double.
     *
     * @return Account
     */
    private function account(): Account {
        return new Account( 'acc', 'a@b.c', 'free', 'tok', 'ref', 'whk', time() + 3600 );
    }

    /**
     * Install fails when there is no pending offer.
     *
     * @return void
     */
    public function test_install_fails_without_offer(): void {
        $offers = Mockery::mock( ProOfferStore::class );
        $offers->shouldReceive( 'get' )->andReturn( null );

        $installer = new ProInstaller( Mockery::mock( CredentialStore::class ), $offers );
        $result    = $installer->install();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'statute_seo_pro_no_offer', $result->get_error_code() );
    }

    /**
     * Install refuses a download URL on a non-allow-listed host.
     *
     * @return void
     */
    public function test_install_rejects_non_allowlisted_host(): void {
        $offers = Mockery::mock( ProOfferStore::class );
        $offers->shouldReceive( 'get' )->andReturn(
            array(
                'download_url' => 'https://evil.example.com/statute-seo-pro.zip',
                'checksum'     => 'x',
                'version'      => '2.0.0',
                'license_key'  => '',
            )
        );

        $installer = new ProInstaller( Mockery::mock( CredentialStore::class ), $offers );
        $result    = $installer->install();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'statute_seo_pro_host_not_allowed', $result->get_error_code() );
    }

    /**
     * Install refuses an http (cleartext) download URL even on an allowed host.
     *
     * @return void
     */
    public function test_install_rejects_cleartext_http_url(): void {
        $offers = Mockery::mock( ProOfferStore::class );
        $offers->shouldReceive( 'get' )->andReturn(
            array(
                'download_url' => 'http://api.statuteseo.com/api/hub/v1/pro/download',
                'checksum'     => 'x',
                'version'      => '2.0.0',
                'license_key'  => '',
            )
        );

        $installer = new ProInstaller( Mockery::mock( CredentialStore::class ), $offers );
        $result    = $installer->install();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'statute_seo_pro_host_not_allowed', $result->get_error_code() );
    }

    /**
     * Install aborts when the downloaded package fails its checksum.
     *
     * @return void
     */
    public function test_install_rejects_checksum_mismatch(): void {
        $offers = Mockery::mock( ProOfferStore::class );
        $offers->shouldReceive( 'get' )->andReturn(
            array(
                'download_url' => 'https://api.statuteseo.com/api/hub/v1/pro/download',
                'checksum'     => 'deadbeef-wrong-checksum',
                'version'      => '2.0.0',
                'license_key'  => '',
            )
        );
        $offers->shouldNotReceive( 'clear' );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->account() );

        $installer                  = new FakeProInstaller( $store, $offers );
        $installer->fixture_content = 'real-bytes-that-hash-differently';
        $result                     = $installer->install();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'statute_seo_pro_checksum_mismatch', $result->get_error_code() );
    }

    /**
     * Install fails closed when the offer carries no checksum (cannot verify).
     *
     * @return void
     */
    public function test_install_fails_closed_on_empty_checksum(): void {
        $offers = Mockery::mock( ProOfferStore::class );
        $offers->shouldReceive( 'get' )->andReturn(
            array(
                'download_url' => 'https://api.statuteseo.com/api/hub/v1/pro/download',
                'checksum'     => '',
                'version'      => '2.0.0',
                'license_key'  => '',
            )
        );
        $offers->shouldNotReceive( 'clear' );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->account() );

        $installer = new FakeProInstaller( $store, $offers );
        $result    = $installer->install();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'statute_seo_pro_checksum_mismatch', $result->get_error_code() );
    }

    /**
     * Install succeeds, stores the licence, and clears the offer on a good
     * checksum + successful upgrade.
     *
     * @return void
     */
    public function test_install_succeeds_and_clears_offer(): void {
        $content  = 'verified-pro-zip-bytes';
        $checksum = hash( 'sha256', $content );

        $offers = Mockery::mock( ProOfferStore::class );
        $offers->shouldReceive( 'get' )->andReturn(
            array(
                'download_url' => 'https://api.statuteseo.com/api/hub/v1/pro/download',
                'checksum'     => $checksum,
                'version'      => '2.0.0',
                'license_key'  => 'LIC-OK',
            )
        );
        $offers->shouldReceive( 'clear' )->once();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->account() );

        $installer                  = new FakeProInstaller( $store, $offers );
        $installer->fixture_content = $content;
        $installer->upgrader_result = true;
        $result                     = $installer->install();

        $this->assertIsArray( $result );
        $this->assertTrue( $result['installed'] );
        $this->assertSame( '2.0.0', $result['version'] );
    }
}
