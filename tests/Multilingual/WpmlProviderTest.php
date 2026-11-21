<?php
/**
 * Tests for the WPML provider translation maps.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\Providers\WpmlProvider;

/**
 * Checks how WPML languages that share an hreflang code resolve.
 *
 * The site runs English, German and formal German in that language order.
 * German (`de_DE`) and formal German (`de_DE_formal`) both print `de-DE`.
 * Each test runs in its own process because it defines the WPML version
 * constant, which would make WPML look active to later tests.
 *
 * @since 1.0.0
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @covers \StatuteSeo\Multilingual\Providers\WpmlProvider
 * @covers \StatuteSeo\Multilingual\AbstractProvider
 */
class WpmlProviderTest extends TestCase {

    /**
     * WPML language code to translated object ID.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private const OBJECTS = array(
        'en'        => 10,
        'de'        => 11,
        'de-formal' => 12,
    );

    /**
     * Set up Brain Monkey and the WPML filter API.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Filters\expectApplied( 'wpml_active_languages' )->andReturn(
            array(
                'en'        => array( 'default_locale' => 'en_US' ),
                'de'        => array( 'default_locale' => 'de_DE' ),
                'de-formal' => array( 'default_locale' => 'de_DE_formal' ),
            )
        );
        Filters\expectApplied( 'wpml_object_id' )->andReturnUsing(
            static function ( $id, $type, $return_original, $code ) {
                unset( $id, $type, $return_original );
                return self::OBJECTS[ $code ] ?? null;
            }
        );
        Functions\when( 'get_post_type' )->justReturn( 'page' );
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
        if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
            define( 'ICL_SITEPRESS_VERSION', '4.7.0' );
        }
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
     * The default language takes the shared code wherever WPML lists it.
     *
     * @since 1.0.0
     *
     * @dataProvider defaults
     *
     * @param string $default_language Default WPML language code.
     * @param int    $expected Object ID that takes the shared code.
     *
     * @return void
     */
    public function test_default_language_takes_shared_code( string $default_language, int $expected ): void {
        Filters\expectApplied( 'wpml_default_language' )->andReturn( $default_language );

        $translations = ( new WpmlProvider() )->get_translations( 10 );

        $this->assertSame( array( 'en-US', 'de-DE' ), array_keys( $translations ) );
        $this->assertSame( $expected, $translations['de-DE']['id'] );
        $this->assertSame( 'https://example.com/?p=' . $expected, $translations['de-DE']['url'] );
    }

    /**
     * Default languages with the object that takes the shared code.
     *
     * Without a shared-code default, the first in WPML's language order
     * (German) keeps the code.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function defaults(): array {
        return array(
            'german default'        => array( 'de', 11 ),
            'formal german default' => array( 'de-formal', 12 ),
            'english default'       => array( 'en', 11 ),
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
        Filters\expectApplied( 'wpml_default_language' )->andReturn( 'de-formal' );

        $translations = ( new WpmlProvider() )->get_term_translations( 11, 'category' );

        $this->assertSame( 'https://example.com/?cat=12', $translations['de-DE']['url'] );
    }

    /**
     * A translated post type archive maps to every active language.
     *
     * Formal German shares `de-DE` with German, so the default German takes it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_archive_maps_active_languages(): void {
        Filters\expectApplied( 'wpml_default_language' )->andReturn( 'de-formal' );
        Filters\expectApplied( 'wpml_is_translated_post_type' )->andReturn( true );
        Filters\expectApplied( 'wpml_permalink' )->andReturnUsing(
            static function ( $url, $code ) {
                return $url . $code . '/';
            }
        );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/docs/' );

        $translations = ( new WpmlProvider() )->get_post_type_archive_translations( 'docs', 1 );

        $this->assertSame(
            array(
                'en-US' => array(
                    'id'  => 0,
                    'url' => 'https://example.com/docs/en/',
                ),
                'de-DE' => array(
                    'id'  => 0,
                    'url' => 'https://example.com/docs/de-formal/',
                ),
            ),
            $translations
        );
    }

    /**
     * A post type WPML does not translate gets no alternates.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untranslated_post_type_archive_has_no_alternates(): void {
        Filters\expectApplied( 'wpml_is_translated_post_type' )->andReturn( false );

        $this->assertSame( array(), ( new WpmlProvider() )->get_post_type_archive_translations( 'docs', 1 ) );
    }

    /**
     * Page 2 and later of a post type archive get no alternates, because WPML cannot count each language's posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_paged_post_type_archive_has_no_alternates(): void {
        Filters\expectApplied( 'wpml_is_translated_post_type' )->andReturn( true );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/docs/' );

        $this->assertSame( array(), ( new WpmlProvider() )->get_post_type_archive_translations( 'docs', 11 ) );
    }
}
