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
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\Providers\PolylangProvider;
use stdClass;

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
        Functions\when( 'pll_languages_list' )->alias(
            static function ( $args = array() ) {
                return isset( $args['fields'] ) && 'locale' === $args['fields']
                    ? array( 'en_GB', 'ca', 'ca_valencia' )
                    : array( 'en', 'ca', 'val' );
            }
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
        Mockery::close();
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

    /**
     * Codes come from the language list, not the language switcher.
     *
     * The switcher hides a language with no content yet, which used to make
     * that language print its slug instead of its code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_code_of_language_without_content_comes_from_language_list(): void {
        Functions\when( 'pll_the_languages' )->justReturn( array( 'en' => array( 'locale' => 'en_GB' ) ) );
        Functions\when( 'pll_default_language' )->justReturn( 'en' );
        Functions\when( 'pll_get_post_translations' )->justReturn(
            array(
                'en'  => 10,
                'val' => 12,
            )
        );

        $translations = ( new PolylangProvider() )->get_translations( 10 );

        $this->assertSame( array( 'en-GB', 'ca' ), array_keys( $translations ) );
    }

    /**
     * A translated post type archive maps to each language that has posts of the type.
     *
     * Valencian has no posts of the type, so its empty archive is left out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_archive_maps_languages_with_posts(): void {
        $this->stub_archive( true );

        $translations = ( new PolylangProvider() )->get_post_type_archive_translations( 'docs' );

        $this->assertSame(
            array(
                'en-GB' => array(
                    'id'  => 0,
                    'url' => 'https://example.com/en/docs/',
                ),
                'ca'    => array(
                    'id'  => 0,
                    'url' => 'https://example.com/ca/docs/',
                ),
            ),
            $translations
        );
    }

    /**
     * A post type Polylang does not translate gets no alternates.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untranslated_post_type_archive_has_no_alternates(): void {
        $this->stub_archive( false );

        $this->assertSame( array(), ( new PolylangProvider() )->get_post_type_archive_translations( 'docs' ) );
    }

    /**
     * Stub the Polylang functions and objects a post type archive lookup reads.
     *
     * @since 1.0.0
     *
     * @param bool $translated Whether Polylang translates the post type.
     *
     * @return void
     */
    private function stub_archive( bool $translated ): void {
        Functions\when( 'pll_default_language' )->justReturn( 'en' );
        Functions\when( 'pll_is_translated_post_type' )->justReturn( $translated );
        Functions\when( 'pll_count_posts' )->alias(
            static function ( $slug ) {
                return 'val' === $slug ? 0 : 3;
            }
        );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/docs/' );

        $model = Mockery::mock();
        $model->shouldReceive( 'get_language' )->andReturnUsing(
            static function ( $slug ) {
                return (object) array( 'slug' => $slug );
            }
        );
        $links_model = Mockery::mock();
        $links_model->shouldReceive( 'switch_language_in_link' )->andReturnUsing(
            static function ( $url, $language ) {
                return str_replace( 'example.com/', 'example.com/' . $language->slug . '/', $url );
            }
        );
        $polylang              = new stdClass();
        $polylang->model       = $model;
        $polylang->links_model = $links_model;
        Functions\when( 'PLL' )->justReturn( $polylang );
    }
}
