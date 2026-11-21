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
     * Builds the translation URL Polylang returns for a language object.
     *
     * @since 1.0.0
     *
     * @var callable|null
     */
    private $translation_url = null;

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

        $translations = ( new PolylangProvider() )->get_post_type_archive_translations( 'docs', 1 );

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

        $this->assertSame( array(), ( new PolylangProvider() )->get_post_type_archive_translations( 'docs', 1 ) );
    }

    /**
     * A language whose archive has fewer posts than the current page needs is left out.
     *
     * English has 12 posts and Catalan 3, so only English has a page 2 at
     * 10 posts a page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_archive_skips_languages_without_the_current_page(): void {
        $this->stub_archive( true );

        $translations = ( new PolylangProvider() )->get_post_type_archive_translations( 'docs', 11 );

        $this->assertSame( array( 'en-GB' ), array_keys( $translations ) );
    }

    /**
     * The URL is the one Polylang links to, so a filter that translates the archive slug applies.
     *
     * Query arguments of the request are removed; the ones the archive
     * link of that language carries, such as the language under plain
     * permalinks, are kept. The default language hides its `lang`, as in
     * Polylang, so the request on an English page carries none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_archive_uses_polylang_translation_url_without_request_args(): void {
        $this->translation_url = static function ( $language ) {
            return 'ca' === $language->slug
                ? 'https://example.com/?post_type=documentacio&lang=ca&utm_source=feed'
                : 'https://example.com/?post_type=docs&utm_source=feed';
        };
        $this->stub_archive( true );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/?post_type=docs' );

        $translations = ( new PolylangProvider() )->get_post_type_archive_translations( 'docs', 1 );

        $this->assertSame( 'https://example.com/?post_type=docs', $translations['en-GB']['url'] );
        $this->assertSame( 'https://example.com/?post_type=documentacio&lang=ca', $translations['ca']['url'] );
    }

    /**
     * A language Polylang hides, such as through its hide archive filter, is left out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_archive_skips_language_polylang_hides(): void {
        $this->translation_url = static function ( $language ) {
            return 'ca' === $language->slug ? '' : 'https://example.com/' . $language->slug . '/docs/';
        };
        $this->stub_archive( true );

        $translations = ( new PolylangProvider() )->get_post_type_archive_translations( 'docs', 1 );

        $this->assertSame( array( 'en-GB' ), array_keys( $translations ) );
    }

    /**
     * Away from the archive of the post type, Polylang's translation URL is not the archive's, so none is mapped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_archive_maps_nothing_away_from_the_archive(): void {
        $this->stub_archive( true );
        Functions\when( 'is_post_type_archive' )->justReturn( false );

        $this->assertSame( array(), ( new PolylangProvider() )->get_post_type_archive_translations( 'docs', 1 ) );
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
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'pll_count_posts' )->alias(
            static function ( $slug ) {
                $counts = array(
                    'en'  => 12,
                    'ca'  => 3,
                    'val' => 0,
                );
                return $counts[ $slug ];
            }
        );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/docs/' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'wp_parse_args' )->alias(
            static function ( $input ) {
                parse_str( $input, $result );
                return $result;
            }
        );
        Functions\when( 'remove_query_arg' )->alias(
            static function ( array $keys, $url ) {
                $parts = explode( '?', $url, 2 );
                parse_str( $parts[1], $args );
                $query = http_build_query( array_diff_key( $args, array_flip( $keys ) ) );
                return $parts[0] . ( '' === $query ? '' : '?' . $query );
            }
        );

        $model = Mockery::mock();
        $model->shouldReceive( 'get_language' )->andReturnUsing(
            static function ( $slug ) {
                return (object) array( 'slug' => $slug );
            }
        );
        $links_model = Mockery::mock();
        $links_model->shouldReceive( 'switch_language_in_link' )->andReturnUsing(
            static function ( $url, $language ) {
                $url = preg_replace( '/[?&]lang=[^&]*/', '', $url );
                return 'en' === $language->slug ? $url : $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'lang=' . $language->slug;
            }
        );
        $polylang              = new stdClass();
        $polylang->model       = $model;
        $polylang->links_model = $links_model;
        $polylang->links       = new class( $this->translation_url ) {

            /**
             * Builds the URL for a language, or null for the default one.
             *
             * @since 1.0.0
             *
             * @var callable|null
             */
            private $url_for;

            /**
             * Store the URL builder.
             *
             * @since 1.0.0
             *
             * @param callable|null $url_for Builds the URL for a language.
             */
            public function __construct( $url_for ) {
                $this->url_for = $url_for;
            }

            /**
             * Stands in for Polylang's translation URL of the current page.
             *
             * @since 1.0.0
             *
             * @param object $language Polylang language.
             *
             * @return string
             */
            public function get_translation_url( $language ) {
                return null === $this->url_for ? 'https://example.com/' . $language->slug . '/docs/' : ( $this->url_for )( $language );
            }
        };
        Functions\when( 'PLL' )->justReturn( $polylang );
    }
}
