<?php
/**
 * Tests for RankTrackingLocale.
 *
 * @package StatuteSeo\Tests\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\RankTracking;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RankTracking\RankTrackingLocale;

/**
 * Covers the rank tracking country and language setting.
 *
 * @covers \StatuteSeo\Services\RankTracking\RankTrackingLocale
 */
class RankTrackingLocaleTest extends TestCase {

    /**
     * Options keyed by name.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Set up Brain\Monkey and in-memory options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options = array();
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
     * The site locale maps to a country and language where offered, else United States and English.
     *
     * @since 1.0.0
     *
     * @dataProvider locale_cases
     *
     * @param string $locale   WordPress locale.
     * @param string $country  Expected country.
     * @param string $language Expected language.
     *
     * @return void
     */
    public function test_from_locale( string $locale, string $country, string $language ): void {
        $this->assertSame(
            array(
                'country'  => $country,
                'language' => $language,
            ),
            RankTrackingLocale::from_locale( $locale )
        );
    }

    /**
     * Locales and the setting they map to.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string, 2: string}> Cases.
     */
    public static function locale_cases(): array {
        return array(
            'british english'     => array( 'en_GB', 'GB', 'en' ),
            'formal german'       => array( 'de_DE_formal', 'DE', 'de' ),
            'canadian french'     => array( 'fr_CA', 'CA', 'fr' ),
            'no country'          => array( 'ja', 'US', 'ja' ),
            'country not offered' => array( 'is_IS', 'US', 'en' ),
            'empty'               => array( '', 'US', 'en' ),
        );
    }

    /**
     * Without a saved setting the site locale is used; a saved one wins.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_prefers_the_saved_setting(): void {
        Functions\when( 'get_locale' )->justReturn( 'en_AU' );
        $this->assertSame( 'AU', RankTrackingLocale::get()['country'] );

        $this->assertTrue( RankTrackingLocale::save( 'DE', 'de' ) );
        $this->assertSame(
            array(
                'country'  => 'DE',
                'language' => 'de',
            ),
            RankTrackingLocale::get()
        );
    }

    /**
     * A country or language not offered is not saved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_refuses_codes_not_offered(): void {
        $this->assertFalse( RankTrackingLocale::save( 'XX', 'en' ) );
        $this->assertFalse( RankTrackingLocale::save( 'US', 'xx' ) );
        $this->assertSame( array(), $this->options );
    }

    /**
     * Countries convert to DataForSEO location codes and back.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_location_codes(): void {
        $this->assertSame( 2826, RankTrackingLocale::location_code( 'GB' ) );
        $this->assertSame( 2840, RankTrackingLocale::location_code( 'XX' ) );
        $this->assertSame( 'GB', RankTrackingLocale::country( 2826 ) );
        $this->assertSame( '', RankTrackingLocale::country( 9999 ) );
    }
}
