<?php

namespace StatuteSeo\Tests\Multilingual;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\HreflangCode;

/**
 * Tests for the hreflang code validator.
 *
 * @since 1.0.0
 */
class HreflangCodeTest extends TestCase {

    /**
     * Codes Google accepts, in any case.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string}>
     */
    public static function valid_codes(): array {
        return array(
            'language'                 => array( 'en' ),
            'language and region'      => array( 'en-GB' ),
            'lower-case region'        => array( 'en-gb' ),
            'upper-case code'          => array( 'EN-GB' ),
            'script'                   => array( 'zh-Hant' ),
            'lower-case script'        => array( 'zh-hant' ),
            'script and region'        => array( 'zh-Hans-US' ),
            'lower-case script region' => array( 'zh-hant-TW' ),
            'x-default'                => array( 'x-default' ),
            'mixed-case x-default'     => array( 'X-Default' ),
        );
    }

    /**
     * Codes that are malformed or that Google does not support.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string}>
     */
    public static function invalid_codes(): array {
        return array(
            'word'                      => array( 'english' ),
            'underscore'                => array( 'en_GB' ),
            'single letter'             => array( 'e' ),
            'numeric region'            => array( 'es-419' ),
            'numeric region, no hyphen' => array( 'es419' ),
            'trailing hyphen'           => array( 'en-' ),
            'region only'               => array( '-GB' ),
            'empty'                     => array( '' ),
            'trailing newline'          => array( "en\n" ),
        );
    }

    /**
     * Valid codes pass.
     *
     * @since 1.0.0
     *
     * @dataProvider valid_codes
     *
     * @param string $code The hreflang value.
     *
     * @return void
     */
    public function test_valid_codes_pass( string $code ): void {
        $this->assertTrue( HreflangCode::is_valid( $code ) );
    }

    /**
     * Invalid codes fail.
     *
     * @since 1.0.0
     *
     * @dataProvider invalid_codes
     *
     * @param string $code The hreflang value.
     *
     * @return void
     */
    public function test_invalid_codes_fail( string $code ): void {
        $this->assertFalse( HreflangCode::is_valid( $code ) );
    }
}
