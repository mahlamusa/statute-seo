<?php
/**
 * Tests for the three-letter to two-letter language map.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use StatuteSeo\Multilingual\TwoLetterLanguage;

/**
 * Checks the ISO 639-2 to ISO 639-1 map.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Multilingual\TwoLetterLanguage
 */
class TwoLetterLanguageTest extends TestCase {

    /**
     * The map holds every ISO 639-2 code with a two-letter code.
     *
     * The Library of Congress list has 183 languages with an ISO 639-1
     * code, 20 of which have separate terminology and bibliographic codes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_map_is_complete_and_well_formed(): void {
        $map = ( new ReflectionClassConstant( TwoLetterLanguage::class, 'MAP' ) )->getValue();

        $this->assertCount( 203, $map );
        $this->assertCount( 183, array_unique( $map ) );
        foreach ( $map as $three => $two ) {
            $this->assertMatchesRegularExpression( '/^[a-z]{3}$/D', $three );
            $this->assertMatchesRegularExpression( '/^[a-z]{2}$/D', $two );
        }
    }

    /**
     * Codes map to their two-letter code, in any case.
     *
     * @since 1.0.0
     *
     * @dataProvider mapped_codes
     *
     * @param string $code Three-letter code.
     * @param string $two  Expected two-letter code.
     *
     * @return void
     */
    public function test_code_maps_to_two_letter_code( string $code, string $two ): void {
        $this->assertSame( $two, TwoLetterLanguage::for_code( $code ) );
    }

    /**
     * Three-letter codes with their two-letter code.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function mapped_codes(): array {
        return array(
            'terminology'            => array( 'deu', 'de' ),
            'bibliographic'          => array( 'ger', 'de' ),
            'upper case'             => array( 'ENG', 'en' ),
            'chinese terminology'    => array( 'zho', 'zh' ),
            'chinese bibliographic'  => array( 'chi', 'zh' ),
            'wordpress core belarus' => array( 'bel', 'be' ),
        );
    }

    /**
     * Codes with no two-letter code map to nothing.
     *
     * @since 1.0.0
     *
     * @dataProvider unmapped_codes
     *
     * @param string $code Language code.
     *
     * @return void
     */
    public function test_code_without_two_letter_code_maps_to_nothing( string $code ): void {
        $this->assertSame( '', TwoLetterLanguage::for_code( $code ) );
    }

    /**
     * Codes with no two-letter code.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string}>
     */
    public static function unmapped_codes(): array {
        return array(
            'kabyle'                     => array( 'kab' ),
            'filipino'                   => array( 'fil' ),
            'moroccan arabic, ISO 639-3' => array( 'ary' ),
            'sorani kurdish, ISO 639-3'  => array( 'ckb' ),
            'two-letter code'            => array( 'en' ),
            'empty'                      => array( '' ),
        );
    }
}
