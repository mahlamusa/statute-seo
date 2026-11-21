<?php
/**
 * Tests for the tracked post types.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Settings;
use StatuteSeo\Sitemap\SitemapCache;
use StatuteSeo\TrackedPostTypes;

/**
 * Checks that Elementor landing pages are tracked by default, that sites
 * without Elementor see no unknown post type, that Licensio Knowledge Base
 * articles join the defaults while KB is active, and that a saved list wins.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\TrackedPostTypes
 * @covers \StatuteSeo\Settings
 */
class TrackedPostTypesTest extends TestCase {

    /**
     * In-memory options table.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Whether Elementor has registered its landing page post type.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $landing_pages = true;

    /**
     * Stub the option store, sanitizers and the post type check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options       = array();
        $this->landing_pages = true;

        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_kses_post' )->returnArg();
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'post_type_exists' )->alias(
            function ( $type ): bool {
                return in_array( $type, array( 'post', 'page', 'product' ), true )
                    || ( TrackedPostTypes::LANDING_PAGE === $type && $this->landing_pages )
                    || ( LicensioKb::POST_TYPE === $type && defined( 'LICENSIO_KB_VERSION' ) );
            }
        );

        foreach ( array( SitemapCache::class, LlmsTxtOutput::class ) as $class ) {
            $flag = new ReflectionProperty( $class, 'invalidated' );
            $flag->setAccessible( true );
            $flag->setValue( null, false );
        }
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
     * Store a tracked post type list as the owner would.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $types Post type slugs.
     *
     * @return void
     */
    private function save( array $types ): void {
        Settings::update_from_nested( array( 'optimization' => array( 'post_types' => $types ) ) );
    }

    /**
     * The setting and the IndexNow auto-submit list default to posts, pages and landing pages.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_defaults_include_landing_pages(): void {
        $defaults = Settings::get_defaults();

        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), $defaults['optimization']['post_types'] );
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), $defaults['instant_indexing']['auto_submit_post_types'] );
    }

    /**
     * With Elementor active and nothing saved, landing pages are tracked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_landing_pages_are_tracked_by_default(): void {
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), TrackedPostTypes::get() );
    }

    /**
     * A user passes when they hold the edit capability of any tracked type, and only a tracked one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_current_user_can_edit_any_checks_each_tracked_type_capability(): void {
        $caps = array();
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $type ) {
                return (object) array( 'cap' => (object) array( 'edit_posts' => 'post' === $type ? 'edit_posts' : 'edit_' . $type . 's' ) );
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) use ( &$caps ): bool {
                return in_array( $cap, $caps, true );
            }
        );

        $this->assertFalse( TrackedPostTypes::current_user_can_edit_any(), 'A user with no edit capability is refused.' );

        $caps = array( 'edit_products' );
        $this->assertFalse( TrackedPostTypes::current_user_can_edit_any(), 'An untracked type does not count.' );

        $this->save( array( 'post', 'product' ) );
        $this->assertTrue( TrackedPostTypes::current_user_can_edit_any(), 'The edit capability of a tracked type counts without edit_posts.' );

        $caps = array( 'edit_posts' );
        $this->assertTrue( TrackedPostTypes::current_user_can_edit_any() );
    }

    /**
     * Without Elementor, the default drops the unregistered landing page type.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_landing_pages_without_elementor(): void {
        $this->landing_pages = false;

        $this->assertSame( array( 'post', 'page' ), TrackedPostTypes::get() );
    }

    /**
     * Before init the raw reader keeps the full default, registered or not.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_raw_reader_does_not_check_registration(): void {
        $this->landing_pages = false;

        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), TrackedPostTypes::get_raw() );
    }

    /**
     * A saved list without landing pages keeps them untracked, sitemap included.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_list_without_landing_pages_is_respected(): void {
        $this->save( array( 'post', 'page' ) );

        $this->assertSame( array( 'page', 'post' ), $this->options[ Settings::OPTION_KEY ]['optimization']['post_types'] );
        $this->assertSame( array( 'page', 'post' ), TrackedPostTypes::get() );
        $this->assertSame( array( 'page', 'post' ), TrackedPostTypes::get_raw() );
    }

    /**
     * An empty or malformed stored list falls back to the defaults.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_empty_or_malformed_list_falls_back_to_defaults(): void {
        $this->options[ Settings::OPTION_KEY ] = array( 'optimization' => array( 'post_types' => array() ) );
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), TrackedPostTypes::get() );

        $this->options[ Settings::OPTION_KEY ] = array( 'optimization' => array( 'post_types' => 'post' ) );
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), TrackedPostTypes::get_raw() );
    }

    /**
     * A stored type that is no longer registered is dropped after init.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unregistered_saved_type_is_dropped(): void {
        $this->options[ Settings::OPTION_KEY ] = array( 'optimization' => array( 'post_types' => array( 'post', 'gone' ) ) );

        $this->assertSame( array( 'post' ), TrackedPostTypes::get() );
    }

    /**
     * Without Elementor, the Settings page values show no unknown post type.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_settings_values_hide_unregistered_landing_pages(): void {
        $this->landing_pages = false;

        $values = Settings::get_nested_values();

        $this->assertSame( array( 'post', 'page' ), $values['optimization']['post_types'] );
        $this->assertSame( array( 'post', 'page' ), $values['instant_indexing']['auto_submit_post_types'] );
    }

    /**
     * Without Elementor, saving the shown list keeps the default, so landing pages are tracked once Elementor is installed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saving_without_elementor_keeps_the_default(): void {
        $this->landing_pages = false;

        $this->save( array( 'post', 'page' ) );

        $this->assertArrayNotHasKey( 'post_types', $this->options[ Settings::OPTION_KEY ]['optimization'] );

        $this->landing_pages = true;
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), TrackedPostTypes::get() );
    }

    /**
     * A saved list re-saved while its plugin is inactive survives, so the plugin's type stays untracked when it returns.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_resaving_a_stored_list_while_a_plugin_is_inactive_keeps_it(): void {
        $this->save( array( 'post', 'page' ) );

        $this->landing_pages = false;
        $this->save( array( 'post', 'page' ) );

        $this->assertSame( array( 'page', 'post' ), $this->options[ Settings::OPTION_KEY ]['optimization']['post_types'] );

        $this->landing_pages = true;
        $this->assertSame( array( 'page', 'post' ), TrackedPostTypes::get() );
    }

    /**
     * Changing a stored list back to the default still removes it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_changing_a_stored_list_to_the_default_removes_it(): void {
        $this->save( array( 'post' ) );

        $this->save( array( 'post', 'page', 'e-landing-page' ) );

        $this->assertArrayNotHasKey( 'post_types', $this->options[ Settings::OPTION_KEY ]['optimization'] );
    }

    /**
     * The order the types were ticked in does not make a default list differ.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saving_in_another_order_keeps_the_default(): void {
        $this->landing_pages = false;

        $this->save( array( 'page', 'post' ) );

        $this->assertArrayNotHasKey( 'post_types', $this->options[ Settings::OPTION_KEY ]['optimization'] );
    }

    /**
     * Saving drops post types that are not registered.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saving_drops_unregistered_types(): void {
        $this->save( array( 'post', 'product', 'gone' ) );

        $this->assertSame( array( 'post', 'product' ), $this->options[ Settings::OPTION_KEY ]['optimization']['post_types'] );
    }

    /**
     * Load Licensio Knowledge Base, which defines its version constant when its main file loads.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function activate_kb(): void {
        define( 'LICENSIO_KB_VERSION', '1.0.0' );
    }

    /**
     * With KB active and nothing saved, KB articles are tracked before and after init, and the setting defaults to them.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_kb_articles_join_the_defaults(): void {
        $this->activate_kb();
        $expected = array( 'post', 'page', 'e-landing-page', 'licensio_article' );

        $this->assertSame( $expected, TrackedPostTypes::defaults() );
        $this->assertSame( $expected, Settings::get_defaults()['optimization']['post_types'] );
        $this->assertSame( $expected, TrackedPostTypes::get() );
        $this->assertSame( $expected, TrackedPostTypes::get_raw() );
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), Settings::get_defaults()['instant_indexing']['auto_submit_post_types'] );
    }

    /**
     * Without KB the defaults leave KB articles out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_kb_articles_without_kb(): void {
        $this->assertSame( TrackedPostTypes::DEFAULTS, TrackedPostTypes::defaults() );
    }

    /**
     * With KB active, a saved list without KB articles wins before and after init.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_list_without_kb_articles_wins(): void {
        $this->activate_kb();

        $this->save( array( 'post', 'page', 'e-landing-page' ) );

        $this->assertSame( array( 'e-landing-page', 'page', 'post' ), $this->options[ Settings::OPTION_KEY ]['optimization']['post_types'] );
        $this->assertNotContains( 'licensio_article', TrackedPostTypes::get() );
        $this->assertNotContains( 'licensio_article', TrackedPostTypes::get_raw() );
    }

    /**
     * With KB active, saving the default list with KB articles keeps the default.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saving_the_kb_default_keeps_the_default(): void {
        $this->activate_kb();

        $this->save( array( 'licensio_article', 'post', 'page', 'e-landing-page' ) );

        $this->assertArrayNotHasKey( 'post_types', $this->options[ Settings::OPTION_KEY ]['optimization'] );
        $this->assertContains( 'licensio_article', TrackedPostTypes::get() );
    }

    /**
     * Labels name each registered type by its singular and plural label, and skip unknown types.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_labels_name_registered_types(): void {
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $type ) {
                $names = array(
                    'post'             => array( 'Post', 'Posts' ),
                    'licensio_article' => array( 'Article', 'Articles' ),
                );
                if ( ! isset( $names[ $type ] ) ) {
                    return null;
                }

                return (object) array(
                    'labels' => (object) array(
                        'singular_name' => $names[ $type ][0],
                        'name'          => $names[ $type ][1],
                    ),
                );
            }
        );

        $this->assertSame(
            array(
                'post'             => array(
                    'singular' => 'Post',
                    'plural'   => 'Posts',
                ),
                'licensio_article' => array(
                    'singular' => 'Article',
                    'plural'   => 'Articles',
                ),
            ),
            TrackedPostTypes::labels( array( 'post', 'unknown', 'licensio_article' ) )
        );
    }
}
