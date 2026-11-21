<?php
/**
 * Tests for the hreflang codes printed for WordPress locales.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\AbstractProvider;
use StatuteSeo\Multilingual\HreflangCode;
use StatuteSeo\Multilingual\MultilingualService;
use StatuteSeo\Multilingual\ProviderRegistry;

/**
 * Checks that every WordPress core locale prints a code the hreflang audit accepts.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Multilingual\AbstractProvider
 * @covers \StatuteSeo\Multilingual\TwoLetterLanguage
 */
class HreflangLocaleTest extends TestCase {

    /**
     * WordPress core locales whose language has no ISO 639-1 code, as printed.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const THREE_LETTER_ONLY = array(
        'ary',
        'azb',
        'bcc',
        'ceb',
        'dsb',
        'fur',
        'haz',
        'hsb',
        'kab',
        'ckb',
        'kmr',
        'pcm',
        'rhg',
        'sah',
        'skr',
        'szl',
    );

    /**
     * Stub the WordPress functions the hreflang output calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubEscapeFunctions();
        ProviderRegistry::reset();
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'is_paged' )->justReturn( false );
        Functions\when( 'get_queried_object_id' )->justReturn( 1 );
        Functions\when( 'is_post_publicly_viewable' )->justReturn( true );
        Functions\when( 'get_post_meta' )->justReturn( '' );
    }

    /**
     * Tear down Brain Monkey and the memoised provider.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        ProviderRegistry::reset();
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Every WordPress core locale with the code it must print.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function core_locales(): array {
        $cases = array();
        foreach ( require __DIR__ . '/fixtures/wordpress-core-locales.php' as $locale => $expected ) {
            $cases[ $locale ] = array( $locale, $expected );
        }
        return $cases;
    }

    /**
     * The fixture holds every WordPress core locale.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fixture_lists_all_core_locales(): void {
        $this->assertCount( 137, self::core_locales() );
    }

    /**
     * A core locale prints the expected code, which the audit never rejects.
     *
     * The only code the audit does not pass is a three-letter language with
     * no two-letter equivalent, which it reports as a warning.
     *
     * @since 1.0.0
     *
     * @dataProvider core_locales
     *
     * @param string $locale   WordPress locale.
     * @param string $expected Expected hreflang code.
     *
     * @return void
     */
    public function test_core_locale_prints_a_code_the_audit_accepts( string $locale, string $expected ): void {
        $code           = $this->normalize( $locale );
        $language       = strtok( $code, '-' );
        $expected_check = in_array( $language, self::THREE_LETTER_ONLY, true ) ? HreflangCode::THREE_LETTER_LANGUAGE : HreflangCode::VALID;

        $this->assertSame( $expected, $code );
        $this->assertSame( $expected_check, HreflangCode::check( $code ) );
    }

    /**
     * Exactly the core languages without an ISO 639-1 code keep three letters.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_only_languages_without_two_letter_code_keep_three_letters(): void {
        $three = array();
        foreach ( self::core_locales() as $case ) {
            $language = strtok( $this->normalize( $case[0] ), '-' );
            if ( 3 === strlen( $language ) ) {
                $three[] = $language;
            }
        }

        $this->assertSame( self::THREE_LETTER_ONLY, $three );
    }

    /**
     * Three-letter languages with an ISO 639-1 code print the two-letter code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_three_letter_language_maps_to_two_letter_code(): void {
        $this->assertSame( 'be', $this->normalize( 'bel' ) );
        $this->assertSame( 'oc', $this->normalize( 'oci' ) );
        $this->assertSame( 'yo', $this->normalize( 'YOR' ) );
        $this->assertSame( 'be-BY', $this->normalize( 'bel_BY' ) );
    }

    /**
     * A variant is not printed as a region.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_variant_is_dropped(): void {
        $this->assertSame( 'ca', $this->normalize( 'ca_valencia' ) );
        $this->assertSame( 'de-CH', $this->normalize( 'de_CH_informal' ) );
        $this->assertSame( 'zh-HANT', $this->normalize( 'zh-Hant' ) );
        $this->assertSame( 'es-419', $this->normalize( 'es_419' ) );
        $this->assertSame( 'en', $this->normalize( '' ) );
    }

    /**
     * A three-letter-only language keeps its code in the head output.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_three_letter_only_language_is_printed(): void {
        $html = $this->capture_head(
            array( 'en_GB', 'kab' ),
            'en_GB'
        );

        $this->assertStringContainsString( 'hreflang="kab" href="https://example.com/kab/"', $html );
        $this->assertStringContainsString( 'hreflang="x-default" href="https://example.com/en_GB/"', $html );
    }

    /**
     * The x-default link points at the default language when it is a mapped locale.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_x_default_follows_mapped_default_language(): void {
        $html = $this->capture_head( array( 'en_GB', 'bel' ), 'bel' );

        $this->assertStringContainsString( 'hreflang="be" href="https://example.com/bel/"', $html );
        $this->assertStringContainsString( 'hreflang="x-default" href="https://example.com/bel/"', $html );
    }

    /**
     * The x-default link points at the default language when it is a variant locale.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_x_default_follows_variant_default_language(): void {
        $html = $this->capture_head( array( 'en_GB', 'ca_valencia' ), 'ca_valencia' );

        $this->assertStringContainsString( 'hreflang="ca" href="https://example.com/ca_valencia/"', $html );
        $this->assertStringContainsString( 'hreflang="x-default" href="https://example.com/ca_valencia/"', $html );
    }

    /**
     * Languages that share a code print it once, for the default language.
     *
     * Hreflang has no code Google supports that tells Catalan from
     * Valencian, or German from formal German, so the shared code goes to
     * the site default language wherever it sits in the language order.
     *
     * @since 1.0.0
     *
     * @dataProvider shared_code_defaults
     *
     * @param string[] $locales  Raw locales in language order.
     * @param string   $default_language Raw site default locale.
     * @param string   $code     Shared hreflang code.
     * @param string   $expected Locale whose URL takes the shared code.
     *
     * @return void
     */
    public function test_shared_code_goes_to_default_language( array $locales, string $default_language, string $code, string $expected ): void {
        $html = $this->capture_head( $locales, $default_language );

        $this->assertSame( 1, substr_count( $html, 'hreflang="' . $code . '"' ) );
        $this->assertStringContainsString( 'hreflang="' . $code . '" href="https://example.com/' . $expected . '/"', $html );
        $this->assertStringContainsString( 'hreflang="x-default" href="https://example.com/' . $default_language . '/"', $html );
    }

    /**
     * Shared-code language sets with a default language among them.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string[], 1: string, 2: string, 3: string}>
     */
    public static function shared_code_defaults(): array {
        return array(
            'catalan default, listed first'      => array( array( 'ca', 'ca_valencia' ), 'ca', 'ca', 'ca' ),
            'catalan default, listed last'       => array( array( 'ca_valencia', 'ca' ), 'ca', 'ca', 'ca' ),
            'valencian default, listed last'     => array( array( 'ca', 'ca_valencia' ), 'ca_valencia', 'ca', 'ca_valencia' ),
            'formal german default, listed last' => array( array( 'de_DE', 'de_DE_formal' ), 'de_DE_formal', 'de-DE', 'de_DE_formal' ),
        );
    }

    /**
     * Without the default language among them, the first listed keeps the shared code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_shared_code_goes_to_first_language_otherwise(): void {
        $html = $this->capture_head( array( 'en_GB', 'ca_valencia', 'ca' ), 'en_GB' );

        $this->assertSame( 1, substr_count( $html, 'hreflang="ca"' ) );
        $this->assertStringContainsString( 'hreflang="ca" href="https://example.com/ca_valencia/"', $html );
        $this->assertStringContainsString( 'hreflang="x-default" href="https://example.com/en_GB/"', $html );
    }

    /**
     * Normalise a locale through the provider base class.
     *
     * @since 1.0.0
     *
     * @param string $locale Raw locale.
     *
     * @return string
     */
    private function normalize( string $locale ): string {
        return $this->provider( array(), $locale )->normalize( $locale );
    }

    /**
     * Print the head hreflang links for a set of raw locales.
     *
     * @since 1.0.0
     *
     * @param string[] $locales        Raw WordPress locales with a translation.
     * @param string   $default_locale Raw site default locale.
     *
     * @return string
     */
    private function capture_head( array $locales, string $default_locale ): string {
        $provider = $this->provider( $locales, $default_locale );
        Filters\expectApplied( 'statute_seo_multilingual_active_provider' )->andReturn( $provider );

        ob_start();
        ( new MultilingualService() )->output_hreflang();
        return (string) ob_get_clean();
    }

    /**
     * Build a provider that keys translations by normalised raw locales.
     *
     * @since 1.0.0
     *
     * @param string[] $locales        Raw WordPress locales with a translation.
     * @param string   $default_locale Raw site default locale.
     *
     * @return AbstractProvider
     */
    private function provider( array $locales, string $default_locale ): AbstractProvider {
        Functions\when( 'get_locale' )->justReturn( $default_locale );

        return new class( $locales ) extends AbstractProvider {

            /**
             * Raw WordPress locales with a translation.
             *
             * @since 1.0.0
             *
             * @var string[]
             */
            private array $locales;

            /**
             * Store the raw locales.
             *
             * @since 1.0.0
             *
             * @param string[] $locales Raw WordPress locales.
             */
            public function __construct( array $locales ) {
                $this->locales = $locales;
            }

            /**
             * Always active.
             *
             * @since 1.0.0
             *
             * @return bool
             */
            public function is_active(): bool {
                return true;
            }

            /**
             * Provider slug.
             *
             * @since 1.0.0
             *
             * @return string
             */
            public function get_slug(): string {
                return 'stub';
            }

            /**
             * Translations keyed by normalised locale.
             *
             * @since 1.0.0
             *
             * @param int $post_id Post ID.
             *
             * @return array<string, array{id: int, url: string}>
             */
            public function get_translations( int $post_id ): array {
                $result = array();
                foreach ( $this->locales as $locale ) {
                    $result = $this->add_translation( $result, $this->normalize_locale( $locale ), $post_id, 'https://example.com/' . $locale . '/', get_locale() === $locale );
                }
                return $result;
            }

            /**
             * Expose the protected normaliser.
             *
             * @since 1.0.0
             *
             * @param string $locale Raw locale.
             *
             * @return string
             */
            public function normalize( string $locale ): string {
                return $this->normalize_locale( $locale );
            }
        };
    }
}
