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
            'numeric region, no hyphen' => array( 'es419' ),
            'trailing hyphen'           => array( 'en-' ),
            'region only'               => array( '-GB' ),
            'empty'                     => array( '' ),
            'trailing newline'          => array( "en\n" ),
        );
    }

    /**
     * Well-formed codes Google does not support, with the expected reason.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unsupported_codes(): array {
        return array(
            'numeric region'                => array( 'es-419', HreflangCode::NUMERIC_REGION ),
            'lower-case script numeric'     => array( 'zh-hant-419', HreflangCode::NUMERIC_REGION ),
            'three-letter language'         => array( 'fil', HreflangCode::THREE_LETTER_LANGUAGE ),
            'three-letter language, region' => array( 'FIL-ph', HreflangCode::THREE_LETTER_LANGUAGE ),
            'replaceable language'          => array( 'bel', HreflangCode::REPLACEABLE_LANGUAGE ),
            'replaceable language, region'  => array( 'YOR-ng', HreflangCode::REPLACEABLE_LANGUAGE ),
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
        $this->assertSame( HreflangCode::VALID, HreflangCode::check( $code ) );
    }

    /**
     * Malformed codes fail.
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
        $this->assertSame( HreflangCode::MALFORMED, HreflangCode::check( $code ) );
    }

    /**
     * Codes Google does not support fail with their reason.
     *
     * @since 1.0.0
     *
     * @dataProvider unsupported_codes
     *
     * @param string $code     The hreflang value.
     * @param string $expected The expected check result.
     *
     * @return void
     */
    public function test_unsupported_codes_report_reason( string $code, string $expected ): void {
        $this->assertSame( $expected, HreflangCode::check( $code ) );
    }
}
