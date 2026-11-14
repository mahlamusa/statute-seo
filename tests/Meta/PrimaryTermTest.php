<?php
/**
 * Tests for PrimaryTerm.
 *
 * @package StatuteSeo\Tests\Meta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Meta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Meta\PrimaryTerm;
use StatuteSeo\Tests\Frontend\Breadcrumbs_Test_Term;
use stdClass;
use WP_Post;
use WP_Term;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';
require_once dirname( __DIR__ ) . '/Frontend/stubs/Breadcrumbs_Test_Term.php';

/**
 * The %category% permalink tag uses the primary category when it is assigned.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Meta\PrimaryTerm
 */
class PrimaryTermTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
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
     * Build a category.
     *
     * @since 1.0.0
     *
     * @param int $id Term ID.
     *
     * @return WP_Term The category.
     */
    private function category( int $id ): WP_Term {
        $term           = new Breadcrumbs_Test_Term();
        $term->term_id  = $id;
        $term->taxonomy = 'category';

        return $term;
    }

    /**
     * Filter the permalink category of post 7 with the given stored primary category.
     *
     * @since 1.0.0
     *
     * @param mixed $stored Stored `_statute_seo_primary_term_category` value.
     *
     * @return int ID of the category the permalink uses.
     */
    private function permalink_category( $stored ): int {
        Functions\expect( 'get_post_meta' )->once()->with( 7, '_statute_seo_primary_term_category', true )->andReturn( $stored );

        $post       = new WP_Post( new stdClass() );
        $post->ID   = 7;
        $categories = array( $this->category( 3 ), $this->category( 4 ) );

        return ( new PrimaryTerm() )->filter_post_link_category( $categories[0], $categories, $post )->term_id;
    }

    /**
     * The primary category replaces the one WordPress picked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_permalink_uses_primary_category(): void {
        $this->assertSame( 4, $this->permalink_category( '4' ) );
    }

    /**
     * Without a primary category the permalink keeps the category WordPress picked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_permalink_keeps_default_without_primary_category(): void {
        $this->assertSame( 3, $this->permalink_category( '' ) );
    }

    /**
     * A primary category no longer assigned to the post is ignored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_permalink_ignores_unassigned_primary_category(): void {
        $this->assertSame( 3, $this->permalink_category( 9 ) );
    }

    /**
     * The SEO panel offers the post's saved categories with decoded names.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_options_list_saved_categories(): void {
        $news       = $this->category( 3 );
        $news->name = 'News &amp; Views';
        Functions\when( 'is_object_in_taxonomy' )->justReturn( true );
        Functions\expect( 'get_the_terms' )->once()->with( 7, 'category' )->andReturn( array( $news ) );

        $post            = new WP_Post( new stdClass() );
        $post->ID        = 7;
        $post->post_type = 'post';

        $this->assertSame(
            array(
                array(
                    'id'   => 3,
                    'name' => 'News & Views',
                ),
            ),
            PrimaryTerm::category_options( $post )
        );
    }

    /**
     * A post type without categories gets no options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_options_empty_without_categories(): void {
        Functions\when( 'is_object_in_taxonomy' )->justReturn( false );

        $post            = new WP_Post( new stdClass() );
        $post->ID        = 7;
        $post->post_type = 'page';

        $this->assertSame( array(), PrimaryTerm::category_options( $post ) );
    }

    /**
     * Name of post 7's category for %primary_category%, with the given stored primary category.
     *
     * @since 1.0.0
     *
     * @param mixed $stored Stored `_statute_seo_primary_term_category` value.
     *
     * @return string The category name.
     */
    private function primary_category_name( $stored ): string {
        $news         = $this->category( 3 );
        $news->name   = 'News';
        $guides       = $this->category( 4 );
        $guides->name = 'Guides';

        Functions\when( 'is_object_in_taxonomy' )->justReturn( true );
        Functions\expect( 'get_the_category' )->once()->with( 7 )->andReturn( array( $news, $guides ) );
        Functions\when( 'get_post_meta' )->justReturn( $stored );

        $post            = new WP_Post( new stdClass() );
        $post->ID        = 7;
        $post->post_type = 'post';

        return PrimaryTerm::category_name( $post );
    }

    /**
     * The %primary_category% variable is the primary category.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_name_uses_primary_category(): void {
        $this->assertSame( 'Guides', $this->primary_category_name( '4' ) );
    }

    /**
     * Without a primary category the %primary_category% variable is the first category.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_name_falls_back_to_first_category(): void {
        $this->assertSame( 'News', $this->primary_category_name( '' ) );
    }

    /**
     * A post type without categories has an empty %primary_category%.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_name_empty_without_categories(): void {
        Functions\when( 'is_object_in_taxonomy' )->justReturn( false );
        Functions\expect( 'get_the_category' )->never();

        $post            = new WP_Post( new stdClass() );
        $post->ID        = 7;
        $post->post_type = 'page';

        $this->assertSame( '', PrimaryTerm::category_name( $post ) );
    }

    /**
     * The hook is registered with the arguments the filter reads.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_post_link_category_filter(): void {
        ( new PrimaryTerm() )->register_hooks();

        $this->assertNotFalse( has_filter( 'post_link_category', PrimaryTerm::class . '->filter_post_link_category()' ) );
    }
}
