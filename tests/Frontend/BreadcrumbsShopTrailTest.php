<?php
/**
 * Tests for the breadcrumb trail of a post type archive shown by a page.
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

require_once __DIR__ . '/stubs/WP_Post_Type.php';
require_once __DIR__ . '/stubs/Breadcrumbs_Test_Post.php';

/**
 * On the WooCommerce shop the queried object is the shop page, not the
 * product post type, so the trail names the shop page after Home.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\Breadcrumbs
 */
class BreadcrumbsShopTrailTest extends TestCase {

    /**
     * Set up Brain\Monkey and a post type archive request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return $default_value;
            }
        );

        Functions\when( '__' )->returnArg();
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        foreach ( array( 'is_front_page', 'is_singular', 'is_category', 'is_tag', 'is_tax', 'is_search' ) as $tag ) {
            Functions\when( $tag )->justReturn( false );
        }
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_the_title' )->justReturn( 'Shop' );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/shop/' );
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
     * The shop trail is Home then the shop page.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_shop_trail_ends_with_the_shop_page(): void {
        $shop            = new Breadcrumbs_Test_Post( new stdClass() );
        $shop->ID        = 7;
        $shop->post_type = 'page';
        Functions\when( 'get_queried_object' )->justReturn( $shop );

        $this->assertSame(
            array(
                array(
                    'name' => 'Home',
                    'url'  => 'https://example.test/',
                ),
                array(
                    'name' => 'Shop',
                    'url'  => 'https://example.test/shop/',
                ),
            ),
            Breadcrumbs::build_items()
        );
    }

    /**
     * The shop page's own breadcrumb title names the shop crumb.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_shop_crumb_uses_the_breadcrumb_title(): void {
        $shop            = new Breadcrumbs_Test_Post( new stdClass() );
        $shop->ID        = 7;
        $shop->post_type = 'page';
        Functions\when( 'get_queried_object' )->justReturn( $shop );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) {
                return 7 === $post_id && '_statute_seo_breadcrumb_title' === $key ? 'Store' : '';
            }
        );

        $this->assertSame( 'Store', Breadcrumbs::build_items()[1]['name'] );
    }
}
