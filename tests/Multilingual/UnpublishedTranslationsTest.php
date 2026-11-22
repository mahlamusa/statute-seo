<?php
/**
 * Tests that unpublished translations never reach hreflang output.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\MultilingualService;
use StatuteSeo\Multilingual\ProviderInterface;
use StatuteSeo\Multilingual\ProviderRegistry;
use StatuteSeo\Multilingual\Providers\BogoProvider;
use StatuteSeo\Multilingual\Providers\PolylangProvider;
use StatuteSeo\Multilingual\Providers\QTranslateXtProvider;
use StatuteSeo\Multilingual\Providers\WpmlProvider;

/**
 * Runs each real provider through the head and sitemap output with an unpublished translation.
 *
 * The queried post is published English post 10; its French translation,
 * post 11, has the status under test. The translation plugin APIs are
 * stubbed, so the providers' own code builds the translation map.
 * qTranslate-XT keeps every language in one post, so for it the queried
 * post itself has the status under test.
 *
 * Each test runs in its own process because the WPML case defines the
 * WPML version constant and the plugin API functions stay defined.
 *
 * @since 1.0.0
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @covers \StatuteSeo\Multilingual\MultilingualService
 */
class UnpublishedTranslationsTest extends TestCase {

    /**
     * ID of the queried English post.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const ENGLISH = 10;

    /**
     * ID of the French translation.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const FRENCH = 11;

    /**
     * Post status by post ID.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $statuses = array();

    /**
     * Stub the WordPress functions the hreflang and sitemap output call.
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

        $this->statuses = array(
            self::ENGLISH => 'publish',
            self::FRENCH  => 'publish',
        );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'is_paged' )->justReturn( false );
        Functions\when( 'get_queried_object_id' )->justReturn( self::ENGLISH );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'is_post_publicly_viewable' )->alias(
            function ( $post_id ): bool {
                return 'publish' === ( $this->statuses[ (int) $post_id ] ?? '' );
            }
        );
        Functions\when( 'get_permalink' )->alias(
            static function ( $post_id ): string {
                return self::FRENCH === (int) $post_id ? 'https://example.com/fr/bonjour/' : 'https://example.com/hello/';
            }
        );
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
        unset( $GLOBALS['q_config'] );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Every provider with a translated post ID, paired with every unpublished status.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function providers_and_statuses(): array {
        $cases = array();
        foreach ( array( 'polylang', 'wpml', 'bogo' ) as $provider ) {
            foreach ( self::unpublished_statuses() as $status ) {
                $cases[ $provider . ' ' . $status ] = array( $provider, $status );
            }
        }
        return $cases;
    }

    /**
     * Every unpublished status.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string}>
     */
    public static function statuses(): array {
        $cases = array();
        foreach ( self::unpublished_statuses() as $status ) {
            $cases[ $status ] = array( $status );
        }
        return $cases;
    }

    /**
     * The published translation is listed in the head and the sitemap.
     *
     * Guards the tests below: the French URL is missing because of its
     * status, not because the provider stubs return nothing.
     *
     * @since 1.0.0
     *
     * @dataProvider provider_slugs
     *
     * @param string $slug Provider slug.
     *
     * @return void
     */
    public function test_published_translation_is_listed( string $slug ): void {
        $service = $this->activate( $slug );

        $this->assertStringContainsString( 'hreflang="fr-FR" href="https://example.com/fr/bonjour/"', $this->capture_head( $service ) );
        $this->assertSame(
            array(
                'en-US' => 'https://example.com/hello/',
                'fr-FR' => 'https://example.com/fr/bonjour/',
            ),
            $this->sitemap_alternates( $service )
        );
    }

    /**
     * Provider slugs with a translated post ID.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string}>
     */
    public static function provider_slugs(): array {
        return array(
            'polylang' => array( 'polylang' ),
            'wpml'     => array( 'wpml' ),
            'bogo'     => array( 'bogo' ),
        );
    }

    /**
     * An unpublished translation is left out of the head and the sitemap.
     *
     * @since 1.0.0
     *
     * @dataProvider providers_and_statuses
     *
     * @param string $slug   Provider slug.
     * @param string $status Status of the French translation.
     *
     * @return void
     */
    public function test_unpublished_translation_is_left_out( string $slug, string $status ): void {
        $service                        = $this->activate( $slug );
        $this->statuses[ self::FRENCH ] = $status;

        $this->assertSame(
            '<link rel="alternate" hreflang="en-US" href="https://example.com/hello/" />' . "\n"
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/hello/" />' . "\n",
            $this->capture_head( $service )
        );
        $this->assertSame( array( 'en-US' => 'https://example.com/hello/' ), $this->sitemap_alternates( $service ) );
    }

    /**
     * A qTranslate-XT post lists every language while it is published.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_qtranslate_xt_published_post_lists_every_language(): void {
        $service = $this->activate( 'qtranslate-xt' );

        $this->assertSame(
            '<link rel="alternate" hreflang="en-US" href="https://example.com/hello/" />' . "\n"
            . '<link rel="alternate" hreflang="fr-FR" href="https://example.com/fr/hello/" />' . "\n"
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/hello/" />' . "\n",
            $this->capture_head( $service )
        );
    }

    /**
     * An unpublished qTranslate-XT post, seen in a preview, gets no hreflang or sitemap alternates.
     *
     * @since 1.0.0
     *
     * @dataProvider statuses
     *
     * @param string $status Status of the post.
     *
     * @return void
     */
    public function test_qtranslate_xt_unpublished_post_gets_nothing( string $status ): void {
        $service                         = $this->activate( 'qtranslate-xt' );
        $this->statuses[ self::ENGLISH ] = $status;

        $this->assertSame( '', $this->capture_head( $service ) );
        $this->assertSame( array(), $this->sitemap_alternates( $service ) );
    }

    /**
     * The unpublished post statuses a translation can have.
     *
     * @since 1.0.0
     *
     * @return string[]
     */
    private static function unpublished_statuses(): array {
        return array( 'draft', 'pending', 'private', 'future' );
    }

    /**
     * Stub a translation plugin's API and make its real provider the active one.
     *
     * @since 1.0.0
     *
     * @param string $slug Provider slug.
     *
     * @return MultilingualService
     */
    private function activate( string $slug ): MultilingualService {
        $provider = $this->stub_plugin( $slug );
        Filters\expectApplied( 'statute_seo_multilingual_active_provider' )->andReturn( $provider );

        return new MultilingualService();
    }

    /**
     * Stub one translation plugin's API with an English post and its French translation.
     *
     * @since 1.0.0
     *
     * @param string $slug Provider slug.
     *
     * @return ProviderInterface The provider for that plugin.
     */
    private function stub_plugin( string $slug ): ProviderInterface {
        if ( 'polylang' === $slug ) {
            Functions\when( 'pll_languages_list' )->alias(
                static function ( $args = array() ): array {
                    return isset( $args['fields'] ) && 'locale' === $args['fields'] ? array( 'en_US', 'fr_FR' ) : array( 'en', 'fr' );
                }
            );
            Functions\when( 'pll_default_language' )->justReturn( 'en' );
            Functions\when( 'pll_get_post_translations' )->justReturn(
                array(
                    'en' => self::ENGLISH,
                    'fr' => self::FRENCH,
                )
            );
            return new PolylangProvider();
        }

        if ( 'wpml' === $slug ) {
            define( 'ICL_SITEPRESS_VERSION', '4.7.0' );
            Filters\expectApplied( 'wpml_active_languages' )->andReturn(
                array(
                    'en' => array( 'default_locale' => 'en_US' ),
                    'fr' => array( 'default_locale' => 'fr_FR' ),
                )
            );
            Filters\expectApplied( 'wpml_default_language' )->andReturn( 'en' );
            Filters\expectApplied( 'wpml_object_id' )->andReturnUsing(
                static function ( $id, $type, $return_original, $code ) {
                    unset( $id, $type, $return_original );
                    return 'fr' === $code ? self::FRENCH : self::ENGLISH;
                }
            );
            return new WpmlProvider();
        }

        if ( 'bogo' === $slug ) {
            // Bogo queries translations with any post status, so its list includes unpublished ones.
            Functions\when( 'bogo_get_post_translations' )->justReturn( array( 'fr_FR' => self::FRENCH ) );
            Functions\when( 'bogo_get_post_locale' )->justReturn( 'en_US' );
            Functions\when( 'bogo_get_default_locale' )->justReturn( 'en_US' );
            return new BogoProvider();
        }

        $GLOBALS['q_config'] = array(
            'enabled_languages' => array( 'en', 'fr' ),
            'default_language'  => 'en',
            'locale'            => array(
                'en' => 'en_US',
                'fr' => 'fr_FR',
            ),
        );
        Functions\when( 'qtranxf_convertURL' )->alias(
            static function ( $url, $lang ): string {
                return 'en' === $lang ? $url : str_replace( 'https://example.com/', 'https://example.com/' . $lang . '/', $url );
            }
        );
        return new QTranslateXtProvider();
    }

    /**
     * Print the head hreflang links.
     *
     * @since 1.0.0
     *
     * @param MultilingualService $service Service under test.
     *
     * @return string
     */
    private function capture_head( MultilingualService $service ): string {
        ob_start();
        $service->output_hreflang();
        return (string) ob_get_clean();
    }

    /**
     * Sitemap alternates for the English post.
     *
     * @since 1.0.0
     *
     * @param MultilingualService $service Service under test.
     *
     * @return array<string, string>
     */
    private function sitemap_alternates( MultilingualService $service ): array {
        $entry = $service->annotate_sitemap_entry(
            array( 'loc' => 'https://example.com/hello/' ),
            array(
                'type'      => 'post',
                'object_id' => self::ENGLISH,
            )
        );

        return $entry['alternates'] ?? array();
    }
}
