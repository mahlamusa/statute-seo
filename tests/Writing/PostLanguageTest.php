<?php
/**
 * Tests for the post language Content AI translates into by default.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use StatuteSeo\Multilingual\AbstractProvider;
use StatuteSeo\Multilingual\ProviderRegistry;
use StatuteSeo\Writing\PostLanguage;

/**
 * Covers the multilingual plugin's post locale and the site language fallback.
 *
 * @covers \StatuteSeo\Writing\PostLanguage
 */
class PostLanguageTest extends WritingTestCase {

    /**
     * Translations the stub provider reports.
     *
     * @var array<string, array{id: int, url: string}>
     */
    private array $translations = array();

    /**
     * Make the stub provider the active multilingual plugin.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        ProviderRegistry::reset();
        Functions\when( 'get_locale' )->justReturn( 'de_DE' );
        Filters\expectApplied( 'statute_seo_multilingual_active_provider' )->andReturnUsing(
            function () {
                return $this->provider( $this->translations );
            }
        );
    }

    /**
     * Forget the memoised provider.
     *
     * @return void
     */
    protected function tearDown(): void {
        ProviderRegistry::reset();
        parent::tearDown();
    }

    /**
     * The post's own locale wins over the site language.
     *
     * @return void
     */
    public function test_uses_the_post_locale_from_the_multilingual_plugin(): void {
        $this->translations = array(
            'en-US' => array(
                'id'  => 10,
                'url' => 'https://example.test/en/',
            ),
            'pt-BR' => array(
                'id'  => 11,
                'url' => 'https://example.test/pt/',
            ),
        );

        $this->assertSame( 'pt', ( new PostLanguage() )->code( 11 ) );
        ProviderRegistry::reset();
        $this->assertSame( 'en', ( new PostLanguage() )->code( 10 ) );
    }

    /**
     * Without a language of its own for the post, or without a post, the site language is used.
     *
     * @return void
     */
    public function test_falls_back_to_the_site_language(): void {
        $this->translations = array(
            'en-US' => array(
                'id'  => 10,
                'url' => 'https://example.test/en/',
            ),
        );
        $this->assertSame( 'de', ( new PostLanguage() )->code( 11 ) );

        // Every language on the same post, as plugins that keep all languages in one post report it.
        ProviderRegistry::reset();
        $this->translations = array(
            'en-US' => array(
                'id'  => 11,
                'url' => 'https://example.test/en/',
            ),
            'fr-FR' => array(
                'id'  => 11,
                'url' => 'https://example.test/fr/',
            ),
        );
        $this->assertSame( 'de', ( new PostLanguage() )->code( 11 ) );

        ProviderRegistry::reset();
        $this->translations = array();
        $this->assertSame( 'de', ( new PostLanguage() )->code( 11 ) );
        $this->assertSame( 'de', ( new PostLanguage() )->code( 0 ) );
    }

    /**
     * A provider that reports fixed translations.
     *
     * @param array<string, array{id: int, url: string}> $translations Translations by locale.
     *
     * @return AbstractProvider Provider.
     */
    private function provider( array $translations ): AbstractProvider {
        return new class( $translations ) extends AbstractProvider {

            /**
             * Translations by locale.
             *
             * @var array<string, array{id: int, url: string}>
             */
            private array $translations;

            /**
             * Keep the translations.
             *
             * @param array<string, array{id: int, url: string}> $translations Translations by locale.
             */
            public function __construct( array $translations ) {
                $this->translations = $translations;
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
             * Slug.
             *
             * @return string
             */
            public function get_slug(): string {
                return 'stub';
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
                return $this->translations;
            }
        };
    }
}
