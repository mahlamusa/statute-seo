<?php
/**
 * Tests for llms.txt entry formatting.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Frontend\LlmsTxtOutput;
use WP_Post;

/**
 * Checks that SEO title and description variables are resolved in llms.txt.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LlmsTxtOutput
 */
class LlmsTxtOutputEntryTest extends TestCase {

    /**
     * Post meta returned by the get_post_meta stub.
     *
     * @var array<string, string>
     */
    private array $meta = array();

    /**
     * Stub the WordPress functions the entry formatter calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();
        $this->meta = array();

        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                if ( 'statute_seo_settings' === $name ) {
                    return array(
                        'titles' => array(
                            'website_name'    => 'Green Thumb',
                            'title_separator' => '|',
                        ),
                    );
                }
                return $fallback;
            }
        );
        Functions\when( 'get_bloginfo' )->justReturn( 'Grow your own' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/garden/' );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                unset( $post_id );
                return $this->meta[ $key ] ?? '';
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
     * Format a post entry through the private formatter.
     *
     * @since 1.0.0
     *
     * @param string $password Post password, empty for none.
     * @param bool   $full     Whether to format the llms-full.txt entry.
     *
     * @return string Formatted entry.
     */
    private function format( string $password = '', bool $full = false ): string {
        $post                = new WP_Post();
        $post->post_password = $password;
        $post->ID            = 7;
        $post->post_type     = 'post';
        $post->post_title    = 'Plan a Small Vegetable Garden';
        $post->post_excerpt  = 'The post excerpt.';
        $post->post_content  = 'The secret body.';

        $method = new ReflectionMethod( LlmsTxtOutput::class, 'format_entry' );
        $method->setAccessible( true );
        return $method->invoke( new LlmsTxtOutput(), $post, $full );
    }

    /**
     * Title variables in the SEO title are resolved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_seo_title_variables_are_resolved(): void {
        $this->meta['_statute_seo_title'] = '%title%: 7 Easy Steps %sep% %sitename%';

        $entry = $this->format();

        $this->assertStringStartsWith( '- [Plan a Small Vegetable Garden: 7 Easy Steps | Green Thumb](https://example.test/garden/)', $entry );
        $this->assertStringNotContainsString( '%', $entry );
    }

    /**
     * Variables in the SEO meta description are resolved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_seo_description_variables_are_resolved(): void {
        $this->meta['_statute_seo_meta_description'] = '%excerpt% From %sitename%.';

        $entry = $this->format();

        $this->assertStringEndsWith( ': The post excerpt. From Green Thumb.', $entry );
    }

    /**
     * Without an SEO title the post title is used as is.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_title_used_without_seo_title(): void {
        $this->assertSame( '- [Plan a Small Vegetable Garden](https://example.test/garden/): The post excerpt.', $this->format() );
    }

    /**
     * The llms-full.txt entry of a post without a password carries its body.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_full_entry_includes_body_of_unprotected_post(): void {
        Functions\when( 'wp_trim_words' )->returnArg();

        $this->assertStringEndsWith( "\n\nThe secret body.", $this->format( '', true ) );
    }

    /**
     * The entry of a password protected post carries only its title and link.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_entry_has_no_excerpt_or_body(): void {
        Functions\when( 'wp_trim_words' )->returnArg();

        $this->assertSame( '- [Plan a Small Vegetable Garden](https://example.test/garden/)', $this->format( 'secret', true ) );
    }

    /**
     * An %excerpt% token in the SEO description of a password protected post stays empty.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_seo_description_resolves_without_excerpt(): void {
        Functions\when( 'wp_trim_words' )->returnArg();
        $this->meta['_statute_seo_meta_description'] = '%excerpt% From %sitename%.';

        $entry = $this->format( 'secret', true );

        $this->assertStringNotContainsString( 'excerpt.', $entry );
        $this->assertStringNotContainsString( 'secret body', $entry );
        $this->assertStringContainsString( 'From Green Thumb.', $entry );
    }
}
