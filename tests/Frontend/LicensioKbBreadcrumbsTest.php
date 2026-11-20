<?php
/**
 * Tests for the Licensio KB article breadcrumb trail.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\LicensioKbBreadcrumbs;
use StatuteSeo\Meta\PrimaryTerm;
use WP_Term;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';

/**
 * A knowledge base article's trail runs Home > archive > parent categories >
 * primary category > article, following the module's primary category rule
 * (the chosen category, otherwise the deepest assigned one) rather than the
 * first assigned category. Any other page keeps its trail.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LicensioKbBreadcrumbs
 */
class LicensioKbBreadcrumbsTest extends TestCase {

    /**
     * Stored primary category term ID, empty when none is chosen.
     *
     * @since 1.0.0
     *
     * @var int|string
     */
    private $primary_meta = '';

    /**
     * Categories by term ID: name and parent ID.
     *
     * @since 1.0.0
     *
     * @var array<int, array{0: string, 1: int}>
     */
    private const CATEGORIES = array(
        3  => array( 'Billing', 0 ),
        10 => array( 'Guides', 0 ),
        11 => array( 'Setup', 10 ),
        12 => array( 'Install', 11 ),
    );

    /**
     * Set up Brain Monkey and a knowledge base article request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, true );

        $this->primary_meta = '';
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return PrimaryTerm::META_PREFIX . LicensioKb::TAXONOMY_CATEGORY === $key ? $this->primary_meta : '';
            }
        );
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\when( 'is_singular' )->alias(
            static function ( $post_type = '' ) {
                return LicensioKb::POST_TYPE === $post_type;
            }
        );
        Functions\when( 'get_queried_object_id' )->justReturn( 9 );
        Functions\when( 'get_post_type' )->justReturn( LicensioKb::POST_TYPE );

        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.test/kb/' );

        // Shallow Billing and the three-level Guides > Setup > Install are both assigned.
        Functions\when( 'get_the_terms' )->justReturn( array( $this->term( 3 ), $this->term( 12 ) ) );
        Functions\when( 'get_ancestors' )->alias(
            static function ( $term_id ) {
                $ancestors = array();
                $parent    = self::CATEGORIES[ $term_id ][1];
                while ( $parent ) {
                    $ancestors[] = $parent;
                    $parent      = self::CATEGORIES[ $parent ][1];
                }
                return $ancestors;
            }
        );
        Functions\when( 'get_term' )->alias(
            function ( $term_id ) {
                return $this->term( (int) $term_id );
            }
        );
        Functions\when( 'get_term_link' )->alias(
            static function ( $term ) {
                return 'https://example.test/kb-category/' . strtolower( $term->name ) . '/';
            }
        );
        Functions\when( 'get_term_meta' )->justReturn( '' );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, null );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Build a category term.
     *
     * @since 1.0.0
     *
     * @param int $term_id Term ID.
     *
     * @return WP_Term
     */
    private function term( int $term_id ): WP_Term {
        $term           = new WP_Term();
        $term->term_id  = $term_id;
        $term->name     = self::CATEGORIES[ $term_id ][0];
        $term->taxonomy = LicensioKb::TAXONOMY_CATEGORY;
        return $term;
    }

    /**
     * The trail Breadcrumbs builds before the filter, led by the first assigned category.
     *
     * @since 1.0.0
     *
     * @return array<int, array{name: string, url: string}>
     */
    private static function core_trail(): array {
        return array(
            array(
                'name' => 'Home',
                'url'  => 'https://example.test/',
            ),
            array(
                'name' => 'Documentation',
                'url'  => 'https://example.test/kb/',
            ),
            array(
                'name' => 'Billing',
                'url'  => 'https://example.test/kb-category/billing/',
            ),
            array(
                'name' => 'Custom article crumb',
                'url'  => 'https://example.test/kb/install-it/',
            ),
        );
    }

    /**
     * The trail follows the deepest assigned category through all three levels.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_trail_follows_three_level_category(): void {
        $items = ( new LicensioKbBreadcrumbs() )->filter_items( self::core_trail() );

        $this->assertSame( array( 'Home', 'Documentation', 'Guides', 'Setup', 'Install', 'Custom article crumb' ), array_column( $items, 'name' ) );
        $this->assertSame( 'https://example.test/kb-category/setup/', $items[3]['url'] );
        $this->assertSame( 'https://example.test/kb/install-it/', $items[5]['url'] );
    }

    /**
     * A chosen primary category leads the trail while it is assigned.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_trail_follows_chosen_primary_category(): void {
        $this->primary_meta = 3;

        $items = ( new LicensioKbBreadcrumbs() )->filter_items( self::core_trail() );

        $this->assertSame( array( 'Home', 'Documentation', 'Billing', 'Custom article crumb' ), array_column( $items, 'name' ) );
    }

    /**
     * Categories show their custom breadcrumb title.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_trail_uses_custom_category_titles(): void {
        Functions\when( 'get_term_meta' )->alias(
            static function ( $term_id, $key ) {
                return 11 === $term_id && '_statute_seo_breadcrumb_title' === $key ? 'First steps' : '';
            }
        );

        $items = ( new LicensioKbBreadcrumbs() )->filter_items( self::core_trail() );

        $this->assertSame( 'First steps', $items[3]['name'] );
    }

    /**
     * An article without categories runs Home > archive > article.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_trail_without_categories(): void {
        Functions\when( 'get_the_terms' )->justReturn( false );

        $items = ( new LicensioKbBreadcrumbs() )->filter_items( self::core_trail() );

        $this->assertSame( array( 'Home', 'Documentation', 'Custom article crumb' ), array_column( $items, 'name' ) );
    }

    /**
     * Other pages keep their trail.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_pages_keep_trail(): void {
        Functions\when( 'is_singular' )->justReturn( false );

        $this->assertSame( self::core_trail(), ( new LicensioKbBreadcrumbs() )->filter_items( self::core_trail() ) );
    }

    /**
     * With the module off the trail is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_off_keeps_trail(): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, false );

        $this->assertSame( self::core_trail(), ( new LicensioKbBreadcrumbs() )->filter_items( self::core_trail() ) );
    }

    /**
     * The module registers the breadcrumb filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_registers_filter(): void {
        ( new LicensioKb() )->register_hooks();

        $this->assertNotFalse( has_filter( 'statute_seo_breadcrumbs_items', 'StatuteSeo\Frontend\LicensioKbBreadcrumbs->filter_items()' ) );
    }
}
