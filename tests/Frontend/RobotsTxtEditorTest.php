<?php
/**
 * Tests for the robots.txt editor filters.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\RobotsTxtEditor;

/**
 * Checks that saved robots.txt content keeps the lines other plugins add.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\RobotsTxtEditor
 */
class RobotsTxtEditorTest extends TestCase {

    /**
     * Core base block for a site at the domain root.
     *
     * @var string
     */
    private const CORE_BASE = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";

    /**
     * Saved editor content returned by the get_option stub.
     *
     * @var string
     */
    private string $saved = '';

    /**
     * Stub the WordPress functions the editor calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        $this->saved = '';

        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                if ( RobotsTxtEditor::OPTION_KEY === $name ) {
                    return $this->saved;
                }
                if ( 'blog_public' === $name ) {
                    return '1';
                }
                return $fallback;
            }
        );
        Functions\when( 'admin_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test/wp-admin/' . $path;
            }
        );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        // Site root without a physical robots.txt.
        Functions\when( 'get_home_path' )->justReturn( ABSPATH );
        Functions\when( 'set_url_scheme' )->returnArg();
        Functions\when( 'wp_normalize_path' )->returnArg();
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
     * Add lines the way WooCommerce does: under the first User-agent: * line.
     *
     * @since 1.0.0
     *
     * @param string $output Robots.txt output so far.
     *
     * @return string
     */
    private static function woocommerce_lines( string $output ): string {
        $lines = explode( "\n", $output );
        $index = array_search( 'User-agent: *', $lines, true );
        array_splice( $lines, false === $index ? count( $lines ) : $index + 1, 0, array( 'Disallow: /*?add-to-cart=' ) );
        return implode( "\n", $lines );
    }

    /**
     * Run the robots_txt chain: editor seed, other plugins, editor clean-up.
     *
     * @since 1.0.0
     *
     * @return string Served robots.txt.
     */
    private function serve(): string {
        $editor = new RobotsTxtEditor();
        $output = $editor->filter_robots_txt( self::CORE_BASE, true );
        $output = self::woocommerce_lines( $output );
        $output = $output . "\nSitemap: https://example.test/sitemap_index.xml\n";
        return $editor->remove_duplicate_lines( $output, true );
    }

    /**
     * The editor filters run first and last in the robots_txt chain.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_filters_wrap_the_robots_txt_chain(): void {
        $editor = new RobotsTxtEditor();
        $editor->register_hooks();

        $this->assertSame( 0, has_filter( 'robots_txt', array( $editor, 'filter_robots_txt' ) ) );
        $this->assertSame( PHP_INT_MAX, has_filter( 'robots_txt', array( $editor, 'remove_duplicate_lines' ) ) );
    }

    /**
     * Saved content keeps the lines other plugins add.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_content_keeps_other_plugin_lines(): void {
        $this->saved = "User-agent: *\nDisallow: /private/";

        $this->assertSame(
            "User-agent: *\nDisallow: /*?add-to-cart=\nDisallow: /private/\n\nSitemap: https://example.test/sitemap_index.xml\n",
            $this->serve()
        );
    }

    /**
     * A saved User-Agent line in another case still takes the other plugin lines.
     *
     * The earlier suggestion wrote `User-Agent: *`, which WooCommerce does not
     * match, so its rules started a second `User-agent: *` group.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_user_agent_case_does_not_split_the_group(): void {
        $this->saved = "User-Agent:  *\nDisallow: /private/";

        $served = $this->serve();

        $this->assertSame( 1, preg_match_all( '/^user-agent/mi', $served ) );
        $this->assertSame(
            "User-agent: *\nDisallow: /*?add-to-cart=\nDisallow: /private/\n\nSitemap: https://example.test/sitemap_index.xml\n",
            $served
        );
    }

    /**
     * Lines that the saved content already has are not repeated.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_lines_already_saved_are_not_repeated(): void {
        $this->saved = "User-agent: *\nDisallow: /*?add-to-cart=\nDisallow: /private/\n\nSitemap: https://example.test/sitemap_index.xml";

        $this->assertSame(
            "User-agent: *\nDisallow: /*?add-to-cart=\nDisallow: /private/\n\nSitemap: https://example.test/sitemap_index.xml\n",
            $this->serve()
        );
    }

    /**
     * The same rule under two user agents is kept in both groups.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_same_rule_in_different_groups_is_kept(): void {
        $this->saved = "User-agent: Googlebot\nDisallow: /private/\n\nUser-agent: *\nDisallow: /private/";

        $served = ( new RobotsTxtEditor() )->remove_duplicate_lines( $this->saved, true );

        $this->assertSame( 2, substr_count( $served, 'Disallow: /private/' ) );
    }

    /**
     * Without saved content the output of other filters is not touched.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_output_untouched_without_saved_content(): void {
        $editor = new RobotsTxtEditor();
        $output = self::CORE_BASE . "Disallow: /wp-admin/\n";

        $this->assertSame( self::CORE_BASE, $editor->filter_robots_txt( self::CORE_BASE, true ) );
        $this->assertSame( $output, $editor->remove_duplicate_lines( $output, true ) );
    }

    /**
     * The suggestion includes the lines other filters add, even with saved content.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_suggestion_includes_other_plugin_lines(): void {
        $this->saved = "User-agent: *\nDisallow: /";
        $editor      = new RobotsTxtEditor();

        Filters\expectApplied( 'robots_txt' )->once()->andReturnUsing(
            static function ( $output, $is_public ) use ( $editor ) {
                $output = $editor->filter_robots_txt( $output, $is_public );
                return self::woocommerce_lines( $output );
            }
        );

        $this->assertSame(
            "# Statute SEO will generate robots.txt automatically.\nUser-agent: *\nDisallow: /*?add-to-cart=\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php",
            RobotsTxtEditor::get_default_content()
        );
    }
}
