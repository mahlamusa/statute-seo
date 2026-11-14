<?php
/**
 * Tests for the hreflang and sitemap alternates filtering.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Multilingual\MultilingualService;
use StatuteSeo\Multilingual\ProviderInterface;
use StatuteSeo\Multilingual\ProviderRegistry;
use WP_Term;

require_once __DIR__ . '/stubs/WP_Term.php';

/**
 * Checks that only published, indexable translations are advertised.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Multilingual\MultilingualService
 */
class MultilingualServiceTest extends TestCase {

    /**
     * Object ID of the published, indexable translation.
     *
     * @var int
     */
    private const PUBLISHED = 1;

    /**
     * Object ID of the draft translation.
     *
     * @var int
     */
    private const DRAFT = 2;

    /**
     * Object ID of the private translation.
     *
     * @var int
     */
    private const PRIVATE_ID = 3;

    /**
     * Object ID of the published translation marked noindex.
     *
     * @var int
     */
    private const NOINDEX = 4;

    /**
     * Translations the stub provider returns, or null for the default set.
     *
     * @var array<string, array{id: int, url: string}>|null
     */
    private ?array $map = null;

    /**
     * Slug the stub provider reports.
     *
     * @var string
     */
    private string $slug = 'stub';

    /**
     * Stub the WordPress functions and make the stub provider active.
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

        $this->map  = null;
        $this->slug = 'stub';
        Filters\expectApplied( 'statute_seo_multilingual_active_provider' )->andReturnUsing(
            function () {
                return $this->stub_provider( $this->map, $this->slug );
            }
        );

        Functions\when( 'is_post_publicly_viewable' )->alias(
            static function ( $post_id ) {
                return in_array( (int) $post_id, array( self::PUBLISHED, self::NOINDEX ), true );
            }
        );
        $robots = static function ( $object_id, $key ) {
            return RobotsDirectives::META_KEY === $key && self::NOINDEX === (int) $object_id ? array( 'noindex' ) : '';
        };
        Functions\when( 'get_post_meta' )->alias( $robots );
        Functions\when( 'get_term_meta' )->alias( $robots );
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
     * Sitemap post alternates keep only the published, indexable translation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sitemap_post_alternates_skip_unpublished_and_noindex(): void {
        $entry = ( new MultilingualService() )->annotate_sitemap_entry(
            array( 'loc' => 'https://example.com/en/' ),
            array(
                'type'      => 'post',
                'object_id' => self::PUBLISHED,
            )
        );

        $this->assertSame( array( 'en-US' => 'https://example.com/en/' ), $entry['alternates'] );
    }

    /**
     * Sitemap term alternates drop the noindex translation and keep the rest.
     *
     * Terms have no publish status, so only the noindex check applies.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sitemap_term_alternates_skip_noindex(): void {
        $entry = ( new MultilingualService() )->annotate_sitemap_entry(
            array( 'loc' => 'https://example.com/en/' ),
            array(
                'type'      => 'term',
                'object_id' => self::PUBLISHED,
                'taxonomy'  => 'category',
            )
        );

        $this->assertSame(
            array(
                'en-US' => 'https://example.com/en/',
                'fr-FR' => 'https://example.com/fr/',
                'de-DE' => 'https://example.com/de/',
            ),
            $entry['alternates']
        );
    }

    /**
     * Head hreflang for a post lists only the published, indexable translation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_for_post_skips_unpublished_and_noindex(): void {
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $html = $this->capture_head();

        $this->assertSame(
            '<link rel="alternate" hreflang="en-US" href="https://example.com/en/" />' . "\n"
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/en/" />' . "\n",
            $html
        );
    }

    /**
     * Head hreflang for a term drops the noindex translation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_for_term_skips_noindex(): void {
        $term           = new WP_Term();
        $term->term_id  = self::PUBLISHED;
        $term->taxonomy = 'category';

        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $term );

        $html = $this->capture_head();

        $this->assertStringContainsString( 'hreflang="fr-FR"', $html );
        $this->assertStringContainsString( 'hreflang="de-DE"', $html );
        $this->assertStringNotContainsString( 'hreflang="es-ES"', $html );
    }

    /**
     * Entries without a local object ID are kept as they are.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_entries_without_local_id_are_kept(): void {
        $this->map = array(
            'en-US' => array(
                'id'  => 0,
                'url' => 'https://en.example.com/',
            ),
            'fr-FR' => array(
                'id'  => 0,
                'url' => 'https://fr.example.com/',
            ),
        );

        $entry = ( new MultilingualService() )->annotate_sitemap_entry(
            array( 'loc' => 'https://en.example.com/' ),
            array(
                'type'      => 'post',
                'object_id' => self::PUBLISHED,
            )
        );

        $this->assertSame(
            array(
                'en-US' => 'https://en.example.com/',
                'fr-FR' => 'https://fr.example.com/',
            ),
            $entry['alternates']
        );
    }

    /**
     * Polylang head hreflang is emptied on a post while our Polylang provider is active.
     *
     * Our own set still prints, so the page carries one hreflang set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_head_hreflang_is_suppressed_on_post(): void {
        $this->slug = 'polylang';
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $service = new MultilingualService();
        $this->assertSame( array(), $service->filter_polylang_hreflang( array( 'en' => 'https://example.com/en/' ) ) );
        $this->assertStringContainsString( 'hreflang="en-US"', $this->capture_head() );
    }

    /**
     * Polylang head hreflang is emptied on a term archive while our Polylang provider is active.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_head_hreflang_is_suppressed_on_term(): void {
        $this->slug     = 'polylang';
        $term           = new WP_Term();
        $term->term_id  = self::PUBLISHED;
        $term->taxonomy = 'category';

        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $term );

        $this->assertSame( array(), ( new MultilingualService() )->filter_polylang_hreflang( array( 'en' => 'https://example.com/en/' ) ) );
    }

    /**
     * Polylang keeps its hreflang on pages we print none for, such as date archives or a blog front page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_head_hreflang_is_kept_where_we_print_none(): void {
        $this->slug = 'polylang';
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( false );
        Functions\when( 'is_tag' )->justReturn( false );
        Functions\when( 'is_tax' )->justReturn( false );

        $hreflangs = array( 'en' => 'https://example.com/en/' );
        $this->assertSame( $hreflangs, ( new MultilingualService() )->filter_polylang_hreflang( $hreflangs ) );
    }

    /**
     * Polylang hreflang is left alone when another provider is the active one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_head_hreflang_is_kept_when_another_provider_is_active(): void {
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $hreflangs = array( 'en' => 'https://example.com/en/' );
        $this->assertSame( $hreflangs, ( new MultilingualService() )->filter_polylang_hreflang( $hreflangs ) );
    }

    /**
     * The Polylang filter is registered with the other multilingual hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_filter_is_registered(): void {
        $service = new MultilingualService();
        $service->register_hooks();

        $this->assertNotFalse( has_filter( 'pll_rel_hreflang_attributes', array( $service, 'filter_polylang_hreflang' ) ) );
    }

    /**
     * WPML head hreflang is emptied on a post while our WPML provider is active.
     *
     * Our own set still prints, so the page carries one hreflang set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_wpml_head_hreflang_is_suppressed_on_post(): void {
        $this->slug = 'wpml';
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $service = new MultilingualService();
        $this->assertSame( array(), $service->filter_wpml_hreflang( array( 'en' => 'https://example.com/en/' ) ) );
        $this->assertStringContainsString( 'hreflang="en-US"', $this->capture_head() );
    }

    /**
     * WPML hreflang is left alone when another provider is the active one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_wpml_head_hreflang_is_kept_when_another_provider_is_active(): void {
        $this->slug = 'polylang';
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $hreflangs = array( 'en' => 'https://example.com/en/' );
        $this->assertSame( $hreflangs, ( new MultilingualService() )->filter_wpml_hreflang( $hreflangs ) );
    }

    /**
     * The WPML filter is registered with the other multilingual hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_wpml_filter_is_registered(): void {
        $service = new MultilingualService();
        $service->register_hooks();

        $this->assertNotFalse( has_filter( 'wpml_hreflangs', array( $service, 'filter_wpml_hreflang' ) ) );
    }

    /**
     * Run the head output and return what it printed.
     *
     * @since 1.0.0
     *
     * @return string
     */
    private function capture_head(): string {
        ob_start();
        ( new MultilingualService() )->output_hreflang();
        return (string) ob_get_clean();
    }

    /**
     * Build a provider returning a published, a draft, a private and a noindex translation.
     *
     * @since 1.0.0
     *
     * @param array<string, array{id: int, url: string}>|null $map  Translations to return, or null for the default set.
     * @param string                                          $slug Slug the provider reports.
     *
     * @return ProviderInterface
     */
    private function stub_provider( ?array $map, string $slug ): ProviderInterface {
        $map = $map ?? array(
            'en-US' => array(
                'id'  => self::PUBLISHED,
                'url' => 'https://example.com/en/',
            ),
            'fr-FR' => array(
                'id'  => self::DRAFT,
                'url' => 'https://example.com/fr/',
            ),
            'de-DE' => array(
                'id'  => self::PRIVATE_ID,
                'url' => 'https://example.com/de/',
            ),
            'es-ES' => array(
                'id'  => self::NOINDEX,
                'url' => 'https://example.com/es/',
            ),
        );

        return new class( $map, $slug ) implements ProviderInterface {

            /**
             * Translations returned for posts and terms.
             *
             * @var array<string, array{id: int, url: string}>
             */
            private array $map;

            /**
             * Provider slug.
             *
             * @var string
             */
            private string $slug;

            /**
             * Store the translations map and slug.
             *
             * @param array<string, array{id: int, url: string}> $map  Translations map.
             * @param string                                     $slug Provider slug.
             */
            public function __construct( array $map, string $slug ) {
                $this->map  = $map;
                $this->slug = $slug;
            }

            /**
             * Always active.
             *
             * @return bool
             */
            public function is_active(): bool {
                return true;
            }

            /**
             * Provider slug.
             *
             * @return string
             */
            public function get_slug(): string {
                return $this->slug;
            }

            /**
             * Leaves hreflang to the plugin.
             *
             * @return bool
             */
            public function owns_hreflang(): bool {
                return false;
            }

            /**
             * Current language.
             *
             * @return string
             */
            public function get_current_language(): string {
                return 'en-US';
            }

            /**
             * Default language.
             *
             * @return string
             */
            public function get_default_language(): string {
                return 'en-US';
            }

            /**
             * Post translations.
             *
             * @param int $post_id Post ID.
             *
             * @return array<string, array{id: int, url: string}>
             */
            public function get_translations( int $post_id ): array {
                unset( $post_id );
                return $this->map;
            }

            /**
             * Term translations.
             *
             * @param int    $term_id  Term ID.
             * @param string $taxonomy Taxonomy slug.
             *
             * @return array<string, array{id: int, url: string}>
             */
            public function get_term_translations( int $term_id, string $taxonomy ): array {
                unset( $term_id, $taxonomy );
                return $this->map;
            }
        };
    }
}
