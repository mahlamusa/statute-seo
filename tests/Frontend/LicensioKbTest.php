<?php
/**
 * Tests for the Licensio Knowledge Base module helpers.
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
use StatuteSeo\Meta\PrimaryTerm;
use WP_Error;
use WP_Term;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';

/**
 * The detection helpers recognise knowledge base pages only while the module
 * is on and Licensio KB is active, and the primary category is the one chosen
 * through Statute SEO while it is assigned, otherwise the deepest assigned
 * category with ties going to the lowest term ID.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LicensioKb
 */
class LicensioKbTest extends TestCase {

    /**
     * Saved Statute SEO settings the module registry reads.
     *
     * @since 1.0.0
     *
     * @var array
     */
    private $settings = array();

    /**
     * Stored primary category term ID of the article, empty when none is chosen.
     *
     * @since 1.0.0
     *
     * @var int|string
     */
    private $primary_meta = '';

    /**
     * Set up Brain Monkey, a fresh module state and the settings store.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, null );

        $this->settings = array();
        Functions\when( 'get_option' )->alias(
            function () {
                return $this->settings;
            }
        );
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
     * Stand in for an active Licensio KB.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function activate_kb(): void {
        Functions\when( 'licensio_kb' )->justReturn( true );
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
        $term->taxonomy = LicensioKb::TAXONOMY_CATEGORY;
        return $term;
    }

    /**
     * Assign terms to a post and give each its ancestors.
     *
     * @since 1.0.0
     *
     * @param WP_Term[]         $terms     Terms assigned to the post.
     * @param array<int, int[]> $ancestors Ancestor term IDs by term ID.
     *
     * @return void
     */
    private function assign( array $terms, array $ancestors ): void {
        Functions\when( 'get_the_terms' )->justReturn( $terms );
        Functions\when( 'get_ancestors' )->alias(
            static function ( $term_id ) use ( $ancestors ) {
                return $ancestors[ $term_id ] ?? array();
            }
        );
    }

    /**
     * With Licensio KB inactive every helper answers false or empty, without a fatal.
     *
     * Runs alone because a stubbed `licensio_kb()` stays defined for the rest
     * of the process.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_inactive_kb_gives_false_everywhere(): void {
        Functions\when( 'get_post_type' )->justReturn( LicensioKb::POST_TYPE );
        Functions\when( 'is_tax' )->justReturn( true );
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'is_search' )->justReturn( true );
        Functions\when( 'get_query_var' )->justReturn( LicensioKb::POST_TYPE );
        Functions\when( 'get_the_terms' )->justReturn( new WP_Error( 'invalid_taxonomy', 'Invalid taxonomy.' ) );
        Functions\when( 'get_term_meta' )->justReturn( '' );

        $this->assertFalse( LicensioKb::is_module_enabled() );
        $this->assertFalse( LicensioKb::is_kb_article( 5 ) );
        $this->assertFalse( LicensioKb::is_kb_taxonomy() );
        $this->assertFalse( LicensioKb::is_kb_archive() );
        $this->assertFalse( LicensioKb::is_kb_search() );
        $this->assertNull( LicensioKb::get_primary_category( 5 ) );
        $this->assertSame( '', LicensioKb::get_category_image( 3 ) );
    }

    /**
     * The module is on while Licensio KB is active, and the answer is memoised.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_enabled_while_kb_active_and_memoised(): void {
        $this->activate_kb();

        $this->assertTrue( LicensioKb::is_module_enabled() );

        $this->settings = array( 'modules' => array( 'disabled' => array( 'licensio-kb' ) ) );
        $this->assertTrue( LicensioKb::is_module_enabled(), 'The first answer is kept for the request.' );
    }

    /**
     * Switching the module off turns every detection helper off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_switched_off_module_detects_nothing(): void {
        $this->activate_kb();
        $this->settings = array( 'modules' => array( 'disabled' => array( 'licensio-kb' ) ) );
        Functions\when( 'get_post_type' )->justReturn( LicensioKb::POST_TYPE );
        Functions\when( 'is_tax' )->justReturn( true );
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'is_search' )->justReturn( true );
        Functions\when( 'get_query_var' )->justReturn( LicensioKb::POST_TYPE );

        $this->assertFalse( LicensioKb::is_module_enabled() );
        $this->assertFalse( LicensioKb::is_kb_article( 5 ) );
        $this->assertFalse( LicensioKb::is_kb_taxonomy() );
        $this->assertFalse( LicensioKb::is_kb_archive() );
        $this->assertFalse( LicensioKb::is_kb_search() );
    }

    /**
     * Only the article post type is a knowledge base article.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_is_kb_article_matches_the_article_post_type(): void {
        $this->activate_kb();
        Functions\when( 'get_post_type' )->alias(
            static function ( $post_id ) {
                return 5 === $post_id ? LicensioKb::POST_TYPE : 'post';
            }
        );

        $this->assertTrue( LicensioKb::is_kb_article( 5 ) );
        $this->assertFalse( LicensioKb::is_kb_article( 6 ) );
    }

    /**
     * Category and tag archives are knowledge base taxonomy pages.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_is_kb_taxonomy_checks_both_taxonomies(): void {
        $this->activate_kb();
        Functions\expect( 'is_tax' )
            ->twice()
            ->with( array( LicensioKb::TAXONOMY_CATEGORY, LicensioKb::TAXONOMY_TAG ) )
            ->andReturn( true, false );

        $this->assertTrue( LicensioKb::is_kb_taxonomy() );
        $this->assertFalse( LicensioKb::is_kb_taxonomy() );
    }

    /**
     * The article archive counts, but not a search WordPress also flags as the archive.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_is_kb_archive_leaves_out_search(): void {
        $this->activate_kb();
        $searching = false;
        Functions\expect( 'is_post_type_archive' )->with( LicensioKb::POST_TYPE )->andReturn( true );
        Functions\when( 'is_search' )->alias(
            static function () use ( &$searching ) {
                return $searching;
            }
        );

        $this->assertTrue( LicensioKb::is_kb_archive() );

        $searching = true;
        $this->assertFalse( LicensioKb::is_kb_archive() );
    }

    /**
     * A search scoped to the article post type, as a string or in a list, is a knowledge base search.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_is_kb_search_reads_the_post_type_query_var(): void {
        $this->activate_kb();
        $searching = true;
        $post_type = LicensioKb::POST_TYPE;
        Functions\when( 'is_search' )->alias(
            static function () use ( &$searching ) {
                return $searching;
            }
        );
        Functions\when( 'get_query_var' )->alias(
            static function () use ( &$post_type ) {
                return $post_type;
            }
        );

        $this->assertTrue( LicensioKb::is_kb_search() );

        $post_type = array( 'post', LicensioKb::POST_TYPE );
        $this->assertTrue( LicensioKb::is_kb_search() );

        $post_type = '';
        $this->assertFalse( LicensioKb::is_kb_search(), 'A site wide search is not a knowledge base search.' );

        $post_type = array( 'post', 'page' );
        $this->assertFalse( LicensioKb::is_kb_search() );

        $post_type = LicensioKb::POST_TYPE;
        $searching = false;
        $this->assertFalse( LicensioKb::is_kb_search(), 'The article archive is not a search.' );
    }

    /**
     * In a three level hierarchy the deepest assigned category wins, whatever the term order.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_primary_category_is_the_deepest_assigned(): void {
        $ancestors = array(
            5 => array(),
            9 => array( 5 ),
            3 => array( 9, 5 ),
        );

        $this->assign( array( $this->term( 5 ), $this->term( 9 ), $this->term( 3 ) ), $ancestors );
        $this->assertSame( 3, LicensioKb::get_primary_category( 1 )->term_id );

        $this->assign( array( $this->term( 3 ), $this->term( 5 ), $this->term( 9 ) ), $ancestors );
        $this->assertSame( 3, LicensioKb::get_primary_category( 1 )->term_id );
    }

    /**
     * Equally deep categories go to the lowest term ID, whatever the term order.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_primary_category_tie_goes_to_lowest_term_id(): void {
        $ancestors = array(
            1  => array(),
            12 => array( 1 ),
            7  => array( 1 ),
        );

        $this->assign( array( $this->term( 12 ), $this->term( 7 ), $this->term( 1 ) ), $ancestors );
        $this->assertSame( 7, LicensioKb::get_primary_category( 1 )->term_id );

        $this->assign( array( $this->term( 7 ), $this->term( 12 ) ), $ancestors );
        $this->assertSame( 7, LicensioKb::get_primary_category( 1 )->term_id );
    }

    /**
     * A primary category chosen through Statute SEO wins over a deeper assigned category.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_chosen_primary_category_wins(): void {
        $this->assign(
            array( $this->term( 5 ), $this->term( 9 ), $this->term( 3 ) ),
            array(
                5 => array(),
                9 => array( 5 ),
                3 => array( 9, 5 ),
            )
        );
        $this->primary_meta = '9';

        $this->assertSame( 9, LicensioKb::get_primary_category( 1 )->term_id );
    }

    /**
     * A chosen primary category that is no longer assigned is ignored, so the deepest category wins.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unassigned_primary_category_is_ignored(): void {
        $this->assign(
            array( $this->term( 5 ), $this->term( 3 ) ),
            array(
                5 => array(),
                3 => array( 9, 5 ),
            )
        );
        $this->primary_meta = '9';

        $this->assertSame( 3, LicensioKb::get_primary_category( 1 )->term_id );
    }

    /**
     * An article without categories has no primary category.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_article_without_categories_has_no_primary_category(): void {
        Functions\expect( 'get_the_terms' )->once()->with( 1, LicensioKb::TAXONOMY_CATEGORY )->andReturn( false );

        $this->assertNull( LicensioKb::get_primary_category( 1 ) );
    }

    /**
     * The category image URL is read from the KB image term meta, given a term or its ID.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_image_reads_the_image_term_meta(): void {
        Functions\expect( 'get_term_meta' )
            ->twice()
            ->with( 3, LicensioKb::CATEGORY_IMAGE_META_KEY, true )
            ->andReturn( '42' );
        Functions\expect( 'wp_get_attachment_url' )->twice()->with( 42 )->andReturn( 'https://example.test/cat.png' );

        $this->assertSame( 'https://example.test/cat.png', LicensioKb::get_category_image( $this->term( 3 ) ) );
        $this->assertSame( 'https://example.test/cat.png', LicensioKb::get_category_image( 3 ) );
    }

    /**
     * A category without an image, or with a missing attachment, gives an empty string.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_without_image_gives_empty_string(): void {
        $meta = '';
        Functions\when( 'get_term_meta' )->alias(
            static function () use ( &$meta ) {
                return $meta;
            }
        );
        Functions\when( 'wp_get_attachment_url' )->justReturn( false );

        $this->assertSame( '', LicensioKb::get_category_image( 3 ) );

        $meta = '42';
        $this->assertSame( '', LicensioKb::get_category_image( 3 ), 'The attachment was deleted.' );
        $this->assertSame( '', LicensioKb::get_category_image( 0 ) );
    }
}
