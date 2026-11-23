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
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Multilingual\MultilingualService;
use StatuteSeo\Multilingual\ProviderInterface;
use StatuteSeo\Multilingual\ProviderRegistry;
use WP_Post;
use WP_Post_Type;
use WP_Query;
use WP_Term;

require_once __DIR__ . '/stubs/WP_Term.php';
require_once __DIR__ . '/stubs/WP_Post_Type.php';
require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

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
     * Post type archive URLs the stub provider returns.
     *
     * @var array<string, array{id: int, url: string}>
     */
    private array $archive = array();

    /**
     * Slug the stub provider reports.
     *
     * @var string
     */
    private string $slug = 'stub';

    /**
     * Minimum post count the service last asked the stub provider for.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public static int $min_posts = 0;

    /**
     * Locales the service ran a page check in, in order.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public static array $check_locales = array();

    /**
     * Saved Statute SEO settings, as `get_option` returns them.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $settings = array();

    /**
     * Term IDs whose archive has a second page.
     *
     * @since 1.0.0
     *
     * @var array<int, int>
     */
    private array $terms_with_page_two = array();

    /**
     * Post type the query of the request names.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $query_post_type = '';

    /**
     * Post type the stub provider was last asked for the archive of.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public static string $archive_post_type = '';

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
        Functions\stubTranslationFunctions();
        ProviderRegistry::reset();

        $this->map                 = null;
        $this->archive             = array();
        $this->slug                = 'stub';
        $this->settings            = array();
        $this->terms_with_page_two = array();
        $this->query_post_type     = '';
        self::$archive_post_type   = '';
        self::$min_posts           = 0;
        self::$check_locales       = array();
        WP_Query::$last_args       = array();
        WP_Query::$handler         = function ( array $args ): array {
            return in_array( $args['tax_query'][0]['terms'], $this->terms_with_page_two, true ) ? array( 99 ) : array();
        };
        Functions\when( 'get_option' )->alias(
            function () {
                return $this->settings;
            }
        );
        Filters\expectApplied( 'statute_seo_multilingual_active_provider' )->andReturnUsing(
            function () {
                return $this->stub_provider( $this->map, $this->slug, $this->archive );
            }
        );
        Functions\when( 'is_post_type_archive' )->justReturn( false );
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'is_paged' )->justReturn( false );
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, false );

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
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, null );
        WP_Query::$handler = null;
        unset( $GLOBALS['wp_rewrite'] );
        Monkey\tearDown();
        Mockery::close();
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
     * Bogo head hreflang is emptied on a post while our Bogo provider is active.
     *
     * Our own set still prints, so the page carries one hreflang set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bogo_head_hreflang_is_suppressed_on_post(): void {
        $this->slug = 'bogo';
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $service = new MultilingualService();
        $this->assertSame( array(), $service->filter_bogo_hreflang( $this->bogo_hreflangs() ) );
        $this->assertStringContainsString( 'hreflang="en-US"', $this->capture_head() );
    }

    /**
     * Bogo keeps its hreflang on a post we have no translations for.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bogo_head_hreflang_is_kept_on_post_without_translations(): void {
        $this->slug = 'bogo';
        $this->map  = array();
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $this->assertSame( $this->bogo_hreflangs(), ( new MultilingualService() )->filter_bogo_hreflang( $this->bogo_hreflangs() ) );
    }

    /**
     * Bogo keeps its hreflang on a term archive, which our Bogo provider does not map.
     *
     * Bogo lists every available locale there, and we print none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bogo_head_hreflang_is_kept_on_unmapped_term(): void {
        $this->slug     = 'bogo';
        $this->map      = array();
        $term           = new WP_Term();
        $term->term_id  = self::PUBLISHED;
        $term->taxonomy = 'category';

        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $term );

        $this->assertSame( $this->bogo_hreflangs(), ( new MultilingualService() )->filter_bogo_hreflang( $this->bogo_hreflangs() ) );
        $this->assertSame( '', $this->capture_head() );
    }

    /**
     * Bogo keeps its hreflang on pages we print none for, such as date archives.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bogo_head_hreflang_is_kept_where_we_print_none(): void {
        $this->slug = 'bogo';
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( false );
        Functions\when( 'is_tag' )->justReturn( false );
        Functions\when( 'is_tax' )->justReturn( false );

        $this->assertSame( $this->bogo_hreflangs(), ( new MultilingualService() )->filter_bogo_hreflang( $this->bogo_hreflangs() ) );
    }

    /**
     * Bogo hreflang is left alone when another provider is the active one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bogo_head_hreflang_is_kept_when_another_provider_is_active(): void {
        $this->slug = 'polylang';
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::PUBLISHED );

        $this->assertSame( $this->bogo_hreflangs(), ( new MultilingualService() )->filter_bogo_hreflang( $this->bogo_hreflangs() ) );
    }

    /**
     * The Bogo filter is registered with the other multilingual hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bogo_filter_is_registered(): void {
        $service = new MultilingualService();
        $service->register_hooks();

        $this->assertNotFalse( has_filter( 'bogo_rel_alternate_hreflang', array( $service, 'filter_bogo_hreflang' ) ) );
    }

    /**
     * A Bogo hreflang list, in the shape its filter passes.
     *
     * @since 1.0.0
     *
     * @return array<int, array{hreflang: string, href: string}>
     */
    private function bogo_hreflangs(): array {
        return array(
            array(
                'hreflang' => 'en-US',
                'href'     => 'https://example.com/en/',
            ),
        );
    }

    /**
     * On page 2 of a term archive each alternate is page 2 of that translation.
     *
     * The set then matches the canonical, which points page 2 at itself.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_term_points_at_same_page(): void {
        $this->map                 = array(
            'en-US' => array(
                'id'  => self::PUBLISHED,
                'url' => 'https://example.com/category/news/',
            ),
            'fr-FR' => array(
                'id'  => 5,
                'url' => 'https://example.com/fr/category/actualites/',
            ),
        );
        $this->terms_with_page_two = array( 5 );
        $this->view_term_page_two();

        $this->assertSame(
            '<link rel="alternate" hreflang="en-US" href="https://example.com/category/news/page/2/" />' . "\n"
            . '<link rel="alternate" hreflang="fr-FR" href="https://example.com/fr/category/actualites/page/2/" />' . "\n"
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/category/news/page/2/" />' . "\n",
            $this->capture_head()
        );
    }

    /**
     * The page check looks for the first post of the current page in the translated term.
     *
     * It queries every language, because the term itself belongs to one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_paged_term_check_queries_first_post_of_the_page(): void {
        $this->map = $this->term_map( 5 );
        $this->view_term_page_two();

        $this->capture_head();

        $args = WP_Query::$last_args;
        $this->assertSame(
            array(
                array(
                    'taxonomy' => 'category',
                    'terms'    => 5,
                ),
            ),
            $args['tax_query']
        );
        $this->assertSame( 10, $args['offset'] );
        $this->assertSame( 1, $args['posts_per_page'] );
        $this->assertSame( 'publish', $args['post_status'] );
        $this->assertSame( '', $args['post_type'] );
        $this->assertSame( '', $args['lang'] );
        $this->assertArrayNotHasKey( 'suppress_filters', $args );
    }

    /**
     * Each translation's page check runs in that translation's language.
     *
     * The term being viewed is kept without a check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_paged_term_check_runs_in_the_translation_language(): void {
        $this->map                 = $this->term_map( 5 );
        $this->terms_with_page_two = array( 5 );
        $this->view_term_page_two();

        $this->capture_head();

        $this->assertSame( array( 'fr-FR' ), self::$check_locales );
    }

    /**
     * Page 2 leaves out a translation with fewer pages, and x-default moves to one that exists.
     *
     * The English archive, the site default, has one page only, so x-default
     * falls back to the first remaining language.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_term_skips_translation_without_that_page(): void {
        $this->map                 = array(
            'en-US' => array(
                'id'  => 6,
                'url' => 'https://example.com/category/news/',
            ),
            'fr-FR' => array(
                'id'  => self::PUBLISHED,
                'url' => 'https://example.com/fr/category/actualites/',
            ),
            'de-DE' => array(
                'id'  => 7,
                'url' => 'https://example.com/de/category/nachrichten/',
            ),
        );
        $this->terms_with_page_two = array( 7 );
        $this->view_term_page_two();

        $this->assertSame(
            '<link rel="alternate" hreflang="fr-FR" href="https://example.com/fr/category/actualites/page/2/" />' . "\n"
            . '<link rel="alternate" hreflang="de-DE" href="https://example.com/de/category/nachrichten/page/2/" />' . "\n"
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/fr/category/actualites/page/2/" />' . "\n",
            $this->capture_head()
        );
    }

    /**
     * Page 2 prints no hreflang when no other language has that page.
     *
     * Polylang's own links stay removed: they would point at page 1.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_term_prints_nothing_when_only_the_page_itself_remains(): void {
        $this->slug = 'polylang';
        $this->map  = $this->term_map( 6 );
        $this->view_term_page_two();

        $this->assertSame( '', $this->capture_head() );
        $this->assertSame( array(), ( new MultilingualService() )->filter_polylang_hreflang( array( 'en' => 'https://example.com/category/news/' ) ) );
    }

    /**
     * Page 2 leaves out a translation without a local term, because its pages cannot be counted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_term_skips_translation_without_local_id(): void {
        $this->map                 = $this->term_map( 0 );
        $this->map['de-DE']        = array(
            'id'  => 7,
            'url' => 'https://example.com/de/category/nachrichten/',
        );
        $this->terms_with_page_two = array( 7 );
        $this->view_term_page_two();

        $html = $this->capture_head();

        $this->assertStringContainsString( 'hreflang="en-US"', $html );
        $this->assertStringContainsString( 'hreflang="de-DE"', $html );
        $this->assertStringNotContainsString( 'hreflang="fr-FR"', $html );
    }

    /**
     * Page 2 prints no hreflang when the settings noindex paginated pages.
     *
     * Like any other noindex page, it carries no set at all: Polylang's own
     * links are removed too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_skips_paged_page_when_paginated_pages_are_noindex(): void {
        $this->slug                = 'polylang';
        $this->settings            = array( 'titles' => array( 'noindex_paginated_pages' => true ) );
        $this->map                 = $this->term_map( 5 );
        $this->terms_with_page_two = array( 5 );
        $this->view_term_page_two();

        $this->assertSame( '', $this->capture_head() );
        $this->assertSame( array(), ( new MultilingualService() )->filter_polylang_hreflang( array( 'en' => 'https://example.com/category/news/' ) ) );
    }

    /**
     * Sitemap alternates stay on page 1 whatever page the request is on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sitemap_term_alternates_stay_on_first_page(): void {
        $this->map = array(
            'en-US' => array(
                'id'  => self::PUBLISHED,
                'url' => 'https://example.com/category/news/',
            ),
        );
        $this->view_term_page_two();

        $entry = ( new MultilingualService() )->annotate_sitemap_entry(
            array( 'loc' => 'https://example.com/category/news/' ),
            array(
                'type'      => 'term',
                'object_id' => self::PUBLISHED,
                'taxonomy'  => 'category',
            )
        );

        $this->assertSame( array( 'en-US' => 'https://example.com/category/news/' ), $entry['alternates'] );
    }

    /**
     * A post type archive prints the archive in every language the provider maps.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_post_type_archive(): void {
        $this->archive = $this->archive_map();
        $this->view_post_type_archive( 'docs' );

        $this->assertSame(
            '<link rel="alternate" hreflang="en-US" href="https://example.com/docs/" />' . "\n"
            . '<link rel="alternate" hreflang="fr-FR" href="https://example.com/fr/docs/" />' . "\n"
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/docs/" />' . "\n",
            $this->capture_head()
        );
    }

    /**
     * The WooCommerce shop prints the product archive in every language the provider maps.
     *
     * WooCommerce makes the shop page the queried object there, so the
     * post type comes from the query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_shop_page(): void {
        $this->archive = $this->shop_map();
        $this->view_post_type_archive( 'product', new WP_Post() );

        $this->assertSame(
            '<link rel="alternate" hreflang="en-US" href="https://example.com/shop/" />' . "\n"
            . '<link rel="alternate" hreflang="fr-FR" href="https://example.com/fr/boutique/" />' . "\n"
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/shop/" />' . "\n",
            $this->capture_head()
        );
        $this->assertSame( 'product', self::$archive_post_type );
    }

    /**
     * Page 2 of the shop points each alternate at page 2.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_shop_points_at_same_page(): void {
        $this->archive = $this->shop_map();
        $this->view_post_type_archive( 'product', new WP_Post() );
        $this->stub_page_two();

        $html = $this->capture_head();

        $this->assertStringContainsString( 'hreflang="en-US" href="https://example.com/shop/page/2/"', $html );
        $this->assertStringContainsString( 'hreflang="fr-FR" href="https://example.com/fr/boutique/page/2/"', $html );
        $this->assertSame( 'product', self::$archive_post_type );
    }

    /**
     * A shop set as the front page prints no product archive alternates, as its canonical is the home URL.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_skips_shop_on_front_page(): void {
        $this->archive = $this->shop_map();
        $this->view_post_type_archive( 'product', new WP_Post() );
        Functions\when( 'is_front_page' )->justReturn( true );

        $this->assertSame( '', $this->capture_head() );
    }

    /**
     * Polylang's hreflang is emptied on the shop when the provider maps it, so only ours prints.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_head_hreflang_is_suppressed_on_mapped_shop(): void {
        $this->slug    = 'polylang';
        $this->archive = $this->shop_map();
        $this->view_post_type_archive( 'product', new WP_Post() );

        $this->assertSame( array(), ( new MultilingualService() )->filter_polylang_hreflang( array( 'en' => 'https://example.com/shop/' ) ) );
    }

    /**
     * Page 2 of a post type archive points each alternate at page 2.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_post_type_archive_points_at_same_page(): void {
        $this->archive = $this->archive_map();
        $this->view_post_type_archive( 'docs' );
        $this->stub_page_two();

        $html = $this->capture_head();

        $this->assertStringContainsString( 'hreflang="en-US" href="https://example.com/docs/page/2/"', $html );
        $this->assertStringContainsString( 'hreflang="fr-FR" href="https://example.com/fr/docs/page/2/"', $html );
    }

    /**
     * The provider is asked for languages with enough posts to have the current page.
     *
     * With 10 posts a page, page 2 needs at least 11 posts. Page 1 and the
     * knowledge base archive, whose alternates stay on page 1, need one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_archive_asks_for_posts_of_the_current_page(): void {
        $this->archive = $this->archive_map();
        $this->view_post_type_archive( 'docs' );
        $this->capture_head();
        $this->assertSame( 1, self::$min_posts );

        $this->stub_page_two();
        $this->capture_head();
        $this->assertSame( 11, self::$min_posts );

        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, true );
        $this->view_post_type_archive( LicensioKb::POST_TYPE );
        $this->capture_head();
        $this->assertSame( 1, self::$min_posts );
    }

    /**
     * Page 2 of a post type archive prints nothing when only its own language has that page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_post_type_archive_prints_nothing_for_one_language(): void {
        $this->archive = array_slice( $this->archive_map(), 0, 1 );
        $this->view_post_type_archive( 'docs' );
        $this->stub_page_two();

        $this->assertSame( '', $this->capture_head() );
    }

    /**
     * The knowledge base archive keeps its alternates on page 1, like its canonical.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_on_paged_kb_archive_stays_on_first_page(): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, true );
        $this->archive = $this->archive_map();
        $this->view_post_type_archive( LicensioKb::POST_TYPE );
        $this->stub_page_two();

        $html = $this->capture_head();

        $this->assertStringContainsString( 'hreflang="en-US" href="https://example.com/docs/"', $html );
        $this->assertStringNotContainsString( 'page/2', $html );
    }

    /**
     * A search on a post type gets no hreflang, even though WordPress flags it as the archive.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_hreflang_skips_post_type_search(): void {
        $this->archive = $this->archive_map();
        $this->view_post_type_archive( 'docs' );
        Functions\when( 'is_search' )->justReturn( true );

        $this->assertSame( '', $this->capture_head() );
    }

    /**
     * Polylang's hreflang is emptied on a post type archive the provider maps.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_head_hreflang_is_suppressed_on_mapped_post_type_archive(): void {
        $this->slug    = 'polylang';
        $this->archive = $this->archive_map();
        $this->view_post_type_archive( 'docs' );

        $this->assertSame( array(), ( new MultilingualService() )->filter_polylang_hreflang( array( 'en' => 'https://example.com/docs/' ) ) );
    }

    /**
     * Polylang keeps its hreflang on a post type archive the provider cannot map.
     *
     * We print none there, so removing Polylang's would leave the page without any.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_polylang_head_hreflang_is_kept_on_unmapped_post_type_archive(): void {
        $this->slug = 'polylang';
        $this->view_post_type_archive( 'docs' );

        $hreflangs = array( 'en' => 'https://example.com/docs/' );
        $this->assertSame( $hreflangs, ( new MultilingualService() )->filter_polylang_hreflang( $hreflangs ) );
        $this->assertSame( '', $this->capture_head() );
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
     * Category translations in English and French, the request being the English one.
     *
     * @since 1.0.0
     *
     * @param int $french_id Term ID of the French category, 0 for none on this site.
     *
     * @return array<string, array{id: int, url: string}>
     */
    private function term_map( int $french_id ): array {
        return array(
            'en-US' => array(
                'id'  => self::PUBLISHED,
                'url' => 'https://example.com/category/news/',
            ),
            'fr-FR' => array(
                'id'  => $french_id,
                'url' => 'https://example.com/fr/category/actualites/',
            ),
        );
    }

    /**
     * Archive URLs of the docs post type in English and French.
     *
     * @since 1.0.0
     *
     * @return array<string, array{id: int, url: string}>
     */
    private function archive_map(): array {
        return array(
            'en-US' => array(
                'id'  => 0,
                'url' => 'https://example.com/docs/',
            ),
            'fr-FR' => array(
                'id'  => 0,
                'url' => 'https://example.com/fr/docs/',
            ),
        );
    }

    /**
     * Shop URLs in English and French.
     *
     * @since 1.0.0
     *
     * @return array<string, array{id: int, url: string}>
     */
    private function shop_map(): array {
        return array(
            'en-US' => array(
                'id'  => 0,
                'url' => 'https://example.com/shop/',
            ),
            'fr-FR' => array(
                'id'  => 0,
                'url' => 'https://example.com/fr/boutique/',
            ),
        );
    }

    /**
     * Make the request the archive of a post type.
     *
     * The query names the post type, as WordPress sets it. The queried
     * object is the post type, or the given object, such as the shop page
     * WooCommerce sets on the shop.
     *
     * @since 1.0.0
     *
     * @param string      $post_type Post type key.
     * @param object|null $queried   Queried object, or null for the post type.
     *
     * @return void
     */
    private function view_post_type_archive( string $post_type, ?object $queried = null ): void {
        $object       = new WP_Post_Type();
        $object->name = $post_type;

        $this->query_post_type = $post_type;

        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( false );
        Functions\when( 'is_tag' )->justReturn( false );
        Functions\when( 'is_tax' )->justReturn( false );
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $queried ?? $object );
        Functions\when( 'get_query_var' )->alias(
            function ( $name ) {
                return 'post_type' === $name ? $this->query_post_type : '';
            }
        );
    }

    /**
     * Make the request page 2 of a category archive.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function view_term_page_two(): void {
        $term           = new WP_Term();
        $term->term_id  = self::PUBLISHED;
        $term->taxonomy = 'category';

        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $term );
        $this->stub_page_two();
    }

    /**
     * Make the request page 2 under pretty permalinks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function stub_page_two(): void {
        $rewrite                  = Mockery::mock();
        $rewrite->pagination_base = 'page';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Stands in for the rewrite object.

        Functions\when( 'is_paged' )->justReturn( true );
        Functions\when( 'get_query_var' )->alias(
            function ( $name ) {
                $vars = array(
                    'paged'          => 2,
                    'posts_per_page' => 10,
                    'post_type'      => $this->query_post_type,
                );
                return $vars[ $name ] ?? '';
            }
        );
        Functions\when( 'trailingslashit' )->alias(
            static function ( $url ) {
                return rtrim( $url, '/' ) . '/';
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            static function ( $url ) {
                return rtrim( $url, '/' ) . '/';
            }
        );
    }

    /**
     * Build a provider returning a published, a draft, a private and a noindex translation.
     *
     * @since 1.0.0
     *
     * @param array<string, array{id: int, url: string}>|null $map  Translations to return, or null for the default set.
     * @param string                                          $slug    Slug the provider reports.
     * @param array<string, array{id: int, url: string}>      $archive Post type archive URLs to return.
     *
     * @return ProviderInterface
     */
    private function stub_provider( ?array $map, string $slug, array $archive ): ProviderInterface {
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

        return new class( $map, $slug, $archive ) implements ProviderInterface {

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
             * Post type archive URLs.
             *
             * @since 1.0.0
             *
             * @var array<string, array{id: int, url: string}>
             */
            private array $archive;

            /**
             * Store the translations map and slug.
             *
             * @param array<string, array{id: int, url: string}> $map  Translations map.
             * @param string                                     $slug    Provider slug.
             * @param array<string, array{id: int, url: string}> $archive Post type archive URLs.
             */
            public function __construct( array $map, string $slug, array $archive ) {
                $this->map     = $map;
                $this->slug    = $slug;
                $this->archive = $archive;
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

            /**
             * Post type archive URLs.
             *
             * @since 1.0.0
             *
             * @param string $post_type Post type slug.
             * @param int    $min_posts Posts a language's archive needs for the current page to exist.
             *
             * @return array<string, array{id: int, url: string}>
             */
            public function get_post_type_archive_translations( string $post_type, int $min_posts ): array {
                MultilingualServiceTest::$archive_post_type = $post_type;
                MultilingualServiceTest::$min_posts         = $min_posts;
                return $this->archive;
            }

            /**
             * Run a check, recording the locale it runs in.
             *
             * @since 1.0.0
             *
             * @param string   $locale BCP-47 locale of the translation.
             * @param callable $check  Check to run.
             *
             * @return bool What the check returns.
             */
            public function in_language( string $locale, callable $check ): bool {
                MultilingualServiceTest::$check_locales[] = $locale;
                return (bool) $check();
            }
        };
    }
}
