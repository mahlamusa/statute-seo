<?php
/**
 * Tests for ProOfferStore.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Hub\ProOfferStore;

/**
 * ProOfferStore test suite.
 *
 * @covers \StatuteSeo\Cloud\Hub\ProOfferStore
 */
class ProOfferStoreTest extends TestCase {

    /**
     * In-memory option backing store for the WP option stubs.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Set up Brain\Monkey with in-memory option stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->options = array();
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) {
            return $this->options[ $key ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
            $this->options[ $key ] = $value;
            return true;
            }
        );
        Functions\when( 'delete_option' )->alias(
            function ( $key ) {
            unset( $this->options[ $key ] );
            return true;
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Save persists only the installer-relevant fields and has()/get() reflect it.
     *
     * @return void
     */
    public function test_save_persists_offer_fields(): void {
        $store = new ProOfferStore();
        $this->assertFalse( $store->has() );
        $this->assertNull( $store->get() );

        $store->save(
            array(
                'type'         => 'provision_pro_offer',
                'download_url' => 'https://api.statuteseo.com/api/hub/v1/pro/download',
                'checksum'     => 'abc123',
                'version'      => '2.0.0',
                'license_key'  => 'LIC-9',
                'ignored'      => 'dropped',
            )
        );

        $this->assertTrue( $store->has() );
        $offer = $store->get();
        $this->assertSame( 'https://api.statuteseo.com/api/hub/v1/pro/download', $offer['download_url'] );
        $this->assertSame( 'abc123', $offer['checksum'] );
        $this->assertSame( '2.0.0', $offer['version'] );
        $this->assertSame( 'LIC-9', $offer['license_key'] );
        $this->assertArrayNotHasKey( 'ignored', $offer );
        $this->assertArrayHasKey( 'offered_at', $offer );
    }

    /**
     * An offer with no download URL is treated as absent.
     *
     * @return void
     */
    public function test_offer_without_download_url_is_absent(): void {
        $store = new ProOfferStore();
        $store->save( array( 'version' => '2.0.0' ) );

        $this->assertFalse( $store->has() );
        $this->assertNull( $store->get() );
    }

    /**
     * Clear forgets the pending offer.
     *
     * @return void
     */
    public function test_clear_removes_offer(): void {
        $store = new ProOfferStore();
        $store->save( array( 'download_url' => 'https://api.statuteseo.com/pro.zip' ) );
        $this->assertTrue( $store->has() );

        $store->clear();
        $this->assertFalse( $store->has() );
    }
}
