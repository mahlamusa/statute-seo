<?php
/**
 * Tests that LinkModifier keeps $0 and backslashes in rel values as text.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LinkModifier;
use StatuteSeo\Settings;

/**
 * A rel value that holds $0 or a backslash sequence must not be read as a
 * regular expression back-reference, which would copy markup into the tag.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LinkModifier
 */
class LinkModifierRelBackReferenceTest extends TestCase {

    /**
     * Set up Brain\Monkey with a real attribute escaper.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'esc_attr' )->alias(
            static function ( $text ) {
                return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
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
     * Run the content filter with nofollow and new window on for external links.
     *
     * @since 1.0.0
     *
     * @param string $content Post content.
     *
     * @return string Filtered content.
     */
    private function filter( string $content ): string {
        $settings = Mockery::mock( 'alias:' . Settings::class );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key ) {
                return in_array( $key, array( 'nofollow_external_links', 'new_window_external_links' ), true );
            }
        );

        return ( new LinkModifier() )->modify_links( $content );
    }

    /**
     * A $0 in an existing rel stays literal text inside the one rel attribute.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_dollar_zero_in_existing_rel_is_kept_as_text(): void {
        $out = $this->filter( '<a href="https://other.example.org/" rel="me$0">x</a>' );

        $this->assertSame( '<a target="_blank" href="https://other.example.org/" rel="me$0 nofollow noopener">x</a>', $out );
        $this->assertSame( 1, substr_count( $out, 'rel=' ) );
    }

    /**
     * Backslash back-references in an existing rel stay literal text.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_backslash_reference_in_existing_rel_is_kept_as_text(): void {
        $out = $this->filter( '<a href="https://other.example.org/" rel="me\\0 \\\\1">x</a>' );

        $this->assertStringContainsString( 'rel="me\\0 \\\\1 nofollow noopener"', $out );
        $this->assertSame( 1, substr_count( $out, 'rel=' ) );
    }

    /**
     * A link without rel still gets a rel attribute right after the tag name.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_link_without_rel_gets_one(): void {
        $out = $this->filter( '<a href="https://other.example.org/">x</a>' );

        $this->assertSame( '<a target="_blank" rel="nofollow noopener" href="https://other.example.org/">x</a>', $out );
    }
}
