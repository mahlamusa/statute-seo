<?php
/**
 * Tests for the breadcrumb trail of singular pages.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\Breadcrumbs;
use stdClass;
use WP_Term;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';
require_once __DIR__ . '/stubs/Breadcrumbs_Test_Post.php';
require_once __DIR__ . '/stubs/Breadcrumbs_Test_Term.php';

/**
 * Pages and other hierarchical post types list their parents, and posts use
 * their primary category.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\Breadcrumbs
 * @covers \StatuteSeo\Meta\PrimaryTerm
 */
class BreadcrumbsTrailTest extends TestCase {

    /**
     * Post meta returned by get_post_meta, keyed by post ID then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and the WordPress functions every trail uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta = array();

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return $default_value;
            }
        );

        Functions\when( '__' )->returnArg();
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $post_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'get_the_title' )->alias(
            static function ( $post_id ) {
                return 'Title ' . $post_id;
            }
        );
        Functions\when( 'get_permalink' )->alias(
            static function ( $post_id ) {
                return 'https://example.test/p/' . $post_id . '/';
            }
        );
        Functions\when( 'get_term_link' )->alias(
            static function ( $term ) {
                return 'https://example.test/t/' . $term->term_id . '/';
            }
        );
        Functions\when( 'get_term_meta' )->justReturn( '' );
        Functions\when( 'get_ancestors' )->justReturn( array() );
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\when( 'apply_filters' )->returnArg( 2 );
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
     * Make the given post the queried object.
     *
     * @since 1.0.0
     *
     * @param int    $id        Post ID.
     * @param string $post_type Post type.
     * @param int    $parent_id Parent post ID.
     *
     * @return void
     */
    private function query_post( int $id, string $post_type, int $parent_id = 0 ): void {
        $post              = new Breadcrumbs_Test_Post( new stdClass() );
        $post->ID          = $id;
        $post->post_type   = $post_type;
        $post->post_parent = $parent_id;

        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( $id );
    }

    /**
     * Build a term.
     *
     * @since 1.0.0
     *
     * @param int    $id       Term ID.
     * @param string $taxonomy Taxonomy.
     *
     * @return WP_Term The term.
     */
    private function term( int $id, string $taxonomy ): WP_Term {
        $term           = new Breadcrumbs_Test_Term();
        $term->term_id  = $id;
        $term->name     = 'Term ' . $id;
        $term->taxonomy = $taxonomy;

        return $term;
    }

    /**
     * Names of the trail items.
     *
     * @since 1.0.0
     *
     * @return string[] Item names in order.
     */
    private function trail(): array {
        return array_column( Breadcrumbs::build_items(), 'name' );
    }

    /**
     * A child page lists its parent pages between Home and itself.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_child_page_lists_its_parent_pages(): void {
        $this->query_post( 30, 'page', 20 );
        Functions\when( 'get_post_ancestors' )->justReturn( array( 20, 10 ) );

        $this->assertSame( array( 'Home', 'Title 10', 'Title 20', 'Title 30' ), $this->trail() );
    }

    /**
     * A child post of a hierarchical custom post type lists its parents too.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_hierarchical_custom_post_lists_its_parents(): void {
        $this->query_post( 30, 'docs', 20 );
        Functions\when( 'get_post_ancestors' )->justReturn( array( 20 ) );
        Functions\when( 'get_post_type_object' )->justReturn( (object) array( 'has_archive' => false ) );
        Functions\when( 'is_post_type_hierarchical' )->justReturn( true );
        Functions\when( 'get_object_taxonomies' )->justReturn( array() );

        $this->assertSame( array( 'Home', 'Title 20', 'Title 30' ), $this->trail() );
    }

    /**
     * A post uses its primary category, not the first one.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_uses_its_primary_category(): void {
        $this->query_post( 30, 'post' );
        $this->meta[30]['_statute_seo_primary_term_category'] = '6';
        Functions\when( 'get_the_category' )->justReturn( array( $this->term( 5, 'category' ), $this->term( 6, 'category' ) ) );

        $this->assertSame( array( 'Home', 'Term 6', 'Title 30' ), $this->trail() );
    }

    /**
     * A primary category no longer assigned to the post is ignored.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unassigned_primary_category_falls_back_to_the_first(): void {
        $this->query_post( 30, 'post' );
        $this->meta[30]['_statute_seo_primary_term_category'] = '9';
        Functions\when( 'get_the_category' )->justReturn( array( $this->term( 5, 'category' ), $this->term( 6, 'category' ) ) );

        $this->assertSame( array( 'Home', 'Term 5', 'Title 30' ), $this->trail() );
    }

    /**
     * A custom post type uses its primary term in its hierarchical taxonomy.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_post_uses_its_primary_term(): void {
        $this->query_post( 30, 'product' );
        $this->meta[30]['_statute_seo_primary_term_product_cat'] = 8;
        Functions\when( 'get_post_type_object' )->justReturn( (object) array( 'has_archive' => false ) );
        Functions\when( 'is_post_type_hierarchical' )->justReturn( false );
        Functions\when( 'get_object_taxonomies' )->justReturn(
            array(
                (object) array(
                    'name'         => 'product_cat',
                    'hierarchical' => true,
                    'public'       => true,
                ),
            )
        );
        Functions\when( 'get_the_terms' )->justReturn( array( $this->term( 7, 'product_cat' ), $this->term( 8, 'product_cat' ) ) );

        $this->assertSame( array( 'Home', 'Term 8', 'Title 30' ), $this->trail() );
    }
}
