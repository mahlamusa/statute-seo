<?php
/**
 * Tests for the Bogo provider translation map.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\Providers\BogoProvider;

/**
 * Checks that Bogo locales sharing an hreflang code resolve the same way on every page.
 *
 * The post exists in English, German and formal German. German (`de_DE`)
 * and formal German (`de_DE_formal`) both print `de-DE`. Bogo leaves the
 * queried post out of its own translation list.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Multilingual\Providers\BogoProvider
 * @covers \StatuteSeo\Multilingual\AbstractProvider
 */
class BogoProviderTest extends TestCase {

    /**
     * Locale to post ID.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private const POSTS = array(
        'en_US'        => 10,
        'de_DE'        => 11,
        'de_DE_formal' => 12,
    );

    /**
     * Set up Brain Monkey and the Bogo API.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'bogo_get_post_translations' )->alias(
            static function ( $post_id ) {
                return array_filter(
                    self::POSTS,
                    static function ( $id ) use ( $post_id ) {
                        return $id !== $post_id;
                    }
                );
            }
        );
        Functions\when( 'bogo_get_post_locale' )->alias(
            static function ( $post_id ) {
                return (string) array_search( $post_id, self::POSTS, true );
            }
        );
        Functions\when( 'get_permalink' )->alias(
            static function ( $id ) {
                return 'https://example.com/?p=' . $id;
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
        parent::tearDown();
    }

    /**
     * Every language version gives the shared code to the same post.
     *
     * @since 1.0.0
     *
     * @dataProvider defaults
     *
     * @param string $default_language Default locale.
     * @param int    $expected         Post ID that takes the shared code.
     *
     * @return void
     */
    public function test_shared_code_is_the_same_on_every_page( string $default_language, int $expected ): void {
        Functions\when( 'bogo_get_default_locale' )->justReturn( $default_language );
        $provider = new BogoProvider();

        foreach ( self::POSTS as $post_id ) {
            $translations = $provider->get_translations( $post_id );

            $this->assertCount( 2, $translations );
            $this->assertSame( $expected, $translations['de-DE']['id'] );
            $this->assertSame( 10, $translations['en-US']['id'] );
        }
    }

    /**
     * Default locales with the post that takes the shared code.
     *
     * Without a shared-code default, the first locale in sorted order
     * (`de_DE`) keeps the code.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function defaults(): array {
        return array(
            'german default'        => array( 'de_DE', 11 ),
            'formal german default' => array( 'de_DE_formal', 12 ),
            'english default'       => array( 'en_US', 11 ),
        );
    }
}
