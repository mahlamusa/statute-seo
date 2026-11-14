<?php
namespace StatuteSeo\Tests\Frontend;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Frontend\CrawlOptimization;

/**
 * Tests for the CrawlOptimization frontend cleanup orchestrator.
 *
 * @covers \StatuteSeo\Frontend\CrawlOptimization
 */
class CrawlOptimizationTest extends TestCase {

    /**
     * Map of crawl_optimization toggle => expected (action_name, callback, priority) tuples
     * that register_hooks() must unregister when the toggle is on.
     *
     * @var array<string, array<int, array{0:string,1:string,2:int}>>
     */
    private const REMOVAL_MAP = array(
        'remove_shortlinks'    => array(
            array( 'wp_head', 'wp_shortlink_wp_head', 10 ),
            array( 'template_redirect', 'wp_shortlink_header', 11 ),
        ),
        'remove_rsd'           => array(
            array( 'wp_head', 'rsd_link', 10 ),
        ),
        'remove_wlw'           => array(
            array( 'wp_head', 'wlwmanifest_link', 10 ),
        ),
        'remove_generator'     => array(
            array( 'wp_head', 'wp_generator', 10 ),
        ),
        'remove_rest_api_link' => array(
            array( 'wp_head', 'rest_output_link_wp_head', 10 ),
            array( 'template_redirect', 'rest_output_link_header', 11 ),
        ),
        'remove_oembed'        => array(
            array( 'wp_head', 'wp_oembed_add_discovery_links', 10 ),
        ),
        'remove_adjacent'      => array(
            array( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 ),
        ),
        'remove_feed_links'    => array(
            array( 'wp_head', 'feed_links', 2 ),
            array( 'wp_head', 'feed_links_extra', 3 ),
        ),
        'remove_global_styles' => array(
            array( 'wp_enqueue_scripts', 'wp_enqueue_global_styles', 10 ),
            array( 'wp_footer', 'wp_enqueue_global_styles', 1 ),
        ),
    );

    /**
     * Captured calls to remove_action during the test, populated by the
     * mocked remove_action function. Each entry is [ hook, callback, priority ].
     *
     * @var array<int, array{0:string,1:string,2:int}>
     */
    private array $remove_action_calls = array();

    /**
     * Captured calls to remove_filter during the test.
     *
     * @var array<int, array{0:string,1:string,2:int}>
     */
    private array $remove_filter_calls = array();

    /**
     * Captured calls to add_filter during the test.
     *
     * @var array<int, array{0:string,1:int}>
     */
    private array $add_filter_calls = array();

    /**
     * Wire Brain Monkey mocks for WP globals before each test.
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_admin' )->justReturn( false );
        Functions\when( 'remove_action' )->alias(
            function ( $hook, $callback, $priority = 10 ) {
                $this->remove_action_calls[] = array( $hook, (string) $callback, (int) $priority );
                return true;
            }
        );
        Functions\when( 'remove_filter' )->alias(
            function ( $hook, $callback, $priority = 10 ) {
                $this->remove_filter_calls[] = array( $hook, (string) $callback, (int) $priority );
                return true;
            }
        );
        Functions\when( 'add_filter' )->alias(
            function ( $hook, $_callback, $priority = 10 ) {
                $this->add_filter_calls[] = array( $hook, (int) $priority );
                return true;
            }
        );
    }

    /**
     * Reset Brain Monkey state and captured call arrays.
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        $this->remove_action_calls = array();
        $this->remove_filter_calls = array();
        $this->add_filter_calls    = array();
        parent::tearDown();
    }

    /**
     * Stub Settings::get to return the given crawl_optimization values.
     *
     * @param array<string,bool> $values Field key => boolean.
     */
    private function stub_settings( array $values ): void {
        Functions\when( 'get_option' )->justReturn(
            array( 'crawl_optimization' => $values )
        );
    }

    /**
     * In wp-admin requests, no toggles should fire even if settings are on.
     */
    public function test_admin_request_skips_all_hook_removals(): void {
        Functions\when( 'is_admin' )->justReturn( true );
        $this->stub_settings(
            array(
                'remove_shortlinks' => true,
                'remove_generator'  => true,
            )
        );

        ( new CrawlOptimization() )->register_hooks();

        $this->assertSame( array(), $this->remove_action_calls );
        $this->assertSame( array(), $this->remove_filter_calls );
        $this->assertSame( array(), $this->add_filter_calls );
    }

    /**
     * Default state (all toggles off) must not unregister any hook.
     */
    public function test_all_toggles_off_removes_nothing(): void {
        $this->stub_settings( array() );

        ( new CrawlOptimization() )->register_hooks();

        $this->assertSame( array(), $this->remove_action_calls );
        $this->assertSame( array(), $this->remove_filter_calls );
        $this->assertSame( array(), $this->add_filter_calls );
    }

    /**
     * Each toggle, in isolation, must unregister its expected action(s).
     *
     * @dataProvider toggle_provider
     *
     * @param string                                     $toggle   The crawl_optimization field key under test.
     * @param array<int, array{0:string,1:string,2:int}> $expected Expected remove_action tuples.
     */
    public function test_toggle_removes_expected_actions( string $toggle, array $expected ): void {
        $this->stub_settings( array( $toggle => true ) );

        ( new CrawlOptimization() )->register_hooks();

        foreach ( $expected as $tuple ) {
            $this->assertContains(
                $tuple,
                $this->remove_action_calls,
                sprintf(
                    'Expected remove_action(%s, %s, %d) when toggle %s is enabled.',
                    $tuple[0],
                    $tuple[1],
                    $tuple[2],
                    $toggle
                )
            );
        }
    }

    /**
     * Data provider for {@see self::test_toggle_removes_expected_actions()}.
     *
     * @return array<string, array{0:string,1:array<int, array{0:string,1:string,2:int}>}>
     */
    public static function toggle_provider(): array {
        $cases = array();
        foreach ( self::REMOVAL_MAP as $toggle => $tuples ) {
            $cases[ $toggle ] = array( $toggle, $tuples );
        }
        return $cases;
    }

    /**
     * Emoji toggle removes scripts/styles/filters and registers the TinyMCE override.
     */
    public function test_emoji_toggle_removes_actions_filters_and_registers_tinymce_filter(): void {
        $this->stub_settings( array( 'remove_emoji' => true ) );

        ( new CrawlOptimization() )->register_hooks();

        $this->assertContains( array( 'wp_head', 'print_emoji_detection_script', 7 ), $this->remove_action_calls );
        $this->assertContains( array( 'wp_print_styles', 'print_emoji_styles', 10 ), $this->remove_action_calls );
        $this->assertContains( array( 'the_content_feed', 'wp_staticize_emoji', 10 ), $this->remove_filter_calls );
        $this->assertContains( array( 'comment_text_rss', 'wp_staticize_emoji', 10 ), $this->remove_filter_calls );
        $this->assertContains( array( 'wp_mail', 'wp_staticize_emoji_for_email', 10 ), $this->remove_filter_calls );

        $hook_names = array_column( $this->add_filter_calls, 0 );
        $this->assertContains( 'tiny_mce_plugins', $hook_names );
        $this->assertContains( 'emoji_svg_url', $hook_names );
    }

    /**
     * The DNS-prefetch toggle wires a filter onto wp_resource_hints.
     */
    public function test_dns_prefetch_toggle_registers_resource_hints_filter(): void {
        $this->stub_settings( array( 'remove_dns_prefetch' => true ) );

        ( new CrawlOptimization() )->register_hooks();

        $hook_names = array_column( $this->add_filter_calls, 0 );
        $this->assertContains( 'wp_resource_hints', $hook_names );
    }
}
