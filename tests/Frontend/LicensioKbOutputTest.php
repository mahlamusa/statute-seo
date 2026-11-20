<?php
/**
 * Tests for the Licensio KB branches of the canonical, robots and breadcrumb output.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use StatuteSeo\Frontend\Breadcrumbs;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\MetaOutput;
use StatuteSeo\Frontend\RobotsOutput;
use stdClass;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';
require_once __DIR__ . '/stubs/LicensioKb_Test_Term.php';

/**
 * The knowledge base archive has a page 1 canonical, knowledge base search is
 * noindex, follow with exactly one index value, and knowledge base terms sit
 * under the knowledge base archive in the breadcrumb trail. With the module
 * off or Licensio KB inactive, none of this applies.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\MetaOutput
 * @covers \StatuteSeo\Frontend\RobotsOutput
 * @covers \StatuteSeo\Frontend\Breadcrumbs
 */
class LicensioKbOutputTest extends TestCase {

    /**
     * Statute SEO settings keyed by group then key.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>
     */
    private $settings = array();

    /**
     * Set up Brain Monkey, the settings store and a non-singular request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->settings = array();

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                return $this->settings[ $group ][ $key ] ?? $default_value;
            }
        );

        $this->enable_module( true );

        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( false );
        Functions\when( 'is_tag' )->justReturn( false );
        Functions\when( 'is_tax' )->justReturn( false );
        Functions\when( 'is_author' )->justReturn( false );
        Functions\when( 'is_post_type_archive' )->justReturn( false );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'is_404' )->justReturn( false );
        Functions\when( 'is_date' )->justReturn( false );
        Functions\when( 'is_paged' )->justReturn( false );
        Functions\when( 'get_query_var' )->justReturn( '' );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.test/kb/' );
    }

    /**
     * Tear down Brain Monkey and Mockery.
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
     * Set the cached module state, standing in for the module toggle and Licensio KB being active.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether the module is on and Licensio KB is active.
     *
     * @return void
     */
    private function enable_module( bool $enabled ): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, $enabled );
    }

    /**
     * Render the canonical link tag of a knowledge base archive page.
     *
     * @since 1.0.0
     *
     * @param int $paged Current page number, 0 on page 1.
     *
     * @return string Printed canonical markup.
     */
    private function render_archive_canonical( int $paged ): string {
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'is_paged' )->justReturn( $paged > 1 );
        Functions\when( 'get_query_var' )->justReturn( $paged );

        $method = new ReflectionMethod( MetaOutput::class, 'output_canonical_url' );
        $method->setAccessible( true );

        ob_start();
        $method->invoke( new MetaOutput() );

        return (string) ob_get_clean();
    }

    /**
     * Page 1 of the knowledge base archive has the archive link as its canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_archive_canonical_is_archive_link(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.test/kb/" />' . "\n",
            $this->render_archive_canonical( 0 )
        );
    }

    /**
     * Page 2 of the knowledge base archive repeats page 1, so it points at page 1.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_archive_canonical_points_at_page_one(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.test/kb/" />' . "\n",
            $this->render_archive_canonical( 2 )
        );
    }

    /**
     * With the module off or Licensio KB inactive, the archive gets no canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_module_disabled_archive_has_no_canonical(): void {
        $this->enable_module( false );

        $this->assertSame( '', $this->render_archive_canonical( 0 ) );
    }

    /**
     * Stub a knowledge base search request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function query_kb_search(): void {
        Functions\when( 'is_search' )->justReturn( true );
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'get_query_var' )->alias(
            static function ( $name ) {
                return 'post_type' === $name ? LicensioKb::POST_TYPE : '';
            }
        );
    }

    /**
     * Run the wp_robots filter on a search page as core builds it.
     *
     * Core's wp_robots_noindex_search adds noindex and, on a public site,
     * follow to every search page before the plugin filter runs.
     *
     * @since 1.0.0
     *
     * @return array Robots directives keyed by name.
     */
    private function search_robots(): array {
        return ( new RobotsOutput() )->filter_wp_robots(
            array(
                'noindex'           => true,
                'follow'            => true,
                'max-image-preview' => 'large',
            )
        );
    }

    /**
     * Knowledge base search prints noindex, follow with one index value and
     * one follow value, through the general search handling.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_kb_search_is_noindex_follow(): void {
        $this->query_kb_search();
        $this->settings['titles']['robots_global'] = 'index, follow';

        $this->assertSame(
            array(
                'noindex'           => true,
                'follow'            => true,
                'max-image-preview' => 'large',
            ),
            $this->search_robots()
        );
    }

    /**
     * Knowledge base search stays noindex, follow with the general search
     * setting off, since core noindexes every search page.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_kb_search_is_noindex_follow_with_search_setting_off(): void {
        $this->query_kb_search();
        $this->settings['titles']['robots_global']  = 'index, follow';
        $this->settings['titles']['noindex_search'] = false;

        $this->assertSame(
            array(
                'noindex'           => true,
                'follow'            => true,
                'max-image-preview' => 'large',
            ),
            $this->search_robots()
        );
    }

    /**
     * A global nofollow wins over the follow core adds to knowledge base search.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_kb_search_keeps_global_nofollow(): void {
        $this->query_kb_search();
        $this->settings['titles']['robots_global'] = 'index, nofollow';

        $this->assertSame(
            array(
                'noindex'           => true,
                'max-image-preview' => 'large',
                'nofollow'          => true,
            ),
            $this->search_robots()
        );
    }

    /**
     * Build the breadcrumb trail of a child knowledge base category.
     *
     * @since 1.0.0
     *
     * @param callable|null $is_tax Stand-in for is_tax(), or null for a knowledge base taxonomy.
     *
     * @return array<int, array{name: string, url: string}> Trail items.
     */
    private function category_trail( ?callable $is_tax = null ): array {
        $parent           = new LicensioKb_Test_Term();
        $parent->term_id  = 3;
        $parent->taxonomy = LicensioKb::TAXONOMY_CATEGORY;
        $parent->name     = 'Billing';

        $term           = new LicensioKb_Test_Term();
        $term->term_id  = 4;
        $term->taxonomy = LicensioKb::TAXONOMY_CATEGORY;
        $term->name     = 'Refunds';

        $post_type               = new stdClass();
        $post_type->has_archive  = 'kb';
        $post_type->labels       = new stdClass();
        $post_type->labels->name = 'Knowledge Base';

        Functions\when( 'is_tax' )->alias( $is_tax ?? '__return_true' );
        Functions\when( 'get_queried_object' )->justReturn( $term );
        Functions\when( 'get_ancestors' )->justReturn( array( 3 ) );
        Functions\when( 'get_term' )->justReturn( $parent );
        Functions\when( 'get_term_meta' )->justReturn( '' );
        Functions\when( 'get_term_link' )->alias(
            static function ( $term ) {
                return 'https://example.test/kb/category/' . $term->term_id . '/';
            }
        );
        Functions\when( 'get_post_type_object' )->justReturn( $post_type );

        return Breadcrumbs::build_items();
    }

    /**
     * A knowledge base category trail starts with the knowledge base archive.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_kb_category_trail_includes_archive(): void {
        $this->assertSame(
            array( 'Home', 'Knowledge Base', 'Billing', 'Refunds' ),
            array_column( $this->category_trail(), 'name' )
        );
    }

    /**
     * With the module off, a knowledge base category trail has no archive item.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_module_disabled_category_trail_has_no_archive(): void {
        $this->enable_module( false );

        $this->assertSame(
            array( 'Home', 'Billing', 'Refunds' ),
            array_column( $this->category_trail(), 'name' )
        );
    }

    /**
     * With the module on, a term of any other taxonomy keeps its trail
     * without the knowledge base archive.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_other_taxonomy_trail_has_no_kb_archive(): void {
        $trail = $this->category_trail(
            static function ( $taxonomy = '' ) {
                return '' === $taxonomy;
            }
        );

        $this->assertSame( array( 'Home', 'Billing', 'Refunds' ), array_column( $trail, 'name' ) );
    }
}
