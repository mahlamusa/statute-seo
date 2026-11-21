<?php
/**
 * Tests for the Polylang provider translation maps.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\Providers\PolylangProvider;

/**
 * Checks how Polylang languages that share an hreflang code resolve.
 *
 * The site runs English, Catalan and Valencian in that language order.
 * Catalan (`ca`) and Valencian (`ca_valencia`) both print `ca`.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Multilingual\Providers\PolylangProvider
 * @covers \StatuteSeo\Multilingual\AbstractProvider
 */
class PolylangProviderTest extends TestCase {

    /**
     * Set up Brain Monkey and the Polylang language list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'pll_languages_list' )->justReturn( array( 'en', 'ca', 'val' ) );
        Functions\when( 'pll_the_languages' )->justReturn(
            array(
                'en'  => array( 'locale' => 'en_GB' ),
                'ca'  => array( 'locale' => 'ca' ),
                'val' => array( 'locale' => 'ca_valencia' ),
            )
        );
        Functions\when( 'get_permalink' )->alias(
            static function ( $id ) {
                return 'https://example.com/?p=' . $id;
            }
        );
        Functions\when( 'get_term_link' )->alias(
            static function ( $id ) {
                return 'https://example.com/?cat=' . $id;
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
     * The default language takes the shared code wherever Polylang lists it.
     *
     * @since 1.0.0
     *
     * @dataProvider defaults
     *
     * @param string $default_language Default language slug.
     * @param int    $expected Object ID that takes the shared code.
     *
     * @return void
     */
    public function test_default_language_takes_shared_code( string $default_language, int $expected ): void {
        Functions\when( 'pll_default_language' )->justReturn( $default_language );
        Functions\when( 'pll_get_post_translations' )->justReturn(
            array(
                'val' => 12,
                'ca'  => 11,
                'en'  => 10,
            )
        );

        $translations = ( new PolylangProvider() )->get_translations( 10 );

        $this->assertSame( array( 'en-GB', 'ca' ), array_keys( $translations ) );
        $this->assertSame( $expected, $translations['ca']['id'] );
        $this->assertSame( 'https://example.com/?p=' . $expected, $translations['ca']['url'] );
    }

    /**
     * Default languages with the object that takes the shared code.
     *
     * Without a shared-code default, the first in Polylang's language order
     * (Catalan) keeps the code, whatever order the translation map uses.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function defaults(): array {
        return array(
            'catalan default'   => array( 'ca', 11 ),
            'valencian default' => array( 'val', 12 ),
            'english default'   => array( 'en', 11 ),
        );
    }

    /**
     * Term translations follow the same rule.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_term_default_language_takes_shared_code(): void {
        Functions\when( 'pll_default_language' )->justReturn( 'val' );
        Functions\when( 'pll_get_term_translations' )->justReturn(
            array(
                'ca'  => 21,
                'val' => 22,
            )
        );

        $translations = ( new PolylangProvider() )->get_term_translations( 21, 'category' );

        $this->assertSame( array( 'ca' ), array_keys( $translations ) );
        $this->assertSame( 'https://example.com/?cat=22', $translations['ca']['url'] );
    }
}
