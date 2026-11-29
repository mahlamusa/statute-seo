<?php
/**
 * Tests for the Settings > Social values in OpenGraphOutput.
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
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\OpenGraphOutput;
use WP_Post;
use WP_User;

/**
 * OpenGraphOutput social settings test suite.
 *
 * @covers \StatuteSeo\Frontend\OpenGraphOutput
 */
class OpenGraphOutputTest extends TestCase {

    /**
     * Whether the stubbed request is the WooCommerce shop.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $is_shop = false;

    /**
     * Set up Brain\Monkey and a latest-posts front page request.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_bloginfo' )->justReturn( 'Nimbly Mail' );
        Functions\when( 'home_url' )->justReturn( 'https://example.com/' );
        Functions\when( 'is_front_page' )->justReturn( true );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'get_option' )->justReturn( 'posts' );
        Functions\when( 'get_site_icon_url' )->justReturn( 'https://example.com/icon.png' );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Stub the plugin settings.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $social Settings > Social values.
     *
     * @return void
     */
    private function stub_settings( array $social ): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) use ( $social ) {
                if ( 'social' === $group && isset( $social[ $key ] ) ) {
                    return $social[ $key ];
                }
                return $default_value;
            }
        );
        $settings->shouldReceive( 'get_raw' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return $default_value;
            }
        );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );

        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( false );
        $woocommerce->shouldReceive( 'is_shop_page' )->andReturn( $this->is_shop );
    }

    /**
     * Build the Open Graph tags for the stubbed request.
     *
     * @return array<string, string>
     */
    private function build_tags(): array {
        $method = new ReflectionMethod( OpenGraphOutput::class, 'build_og_tags' );
        $method->setAccessible( true );

        return $method->invoke( new OpenGraphOutput() );
    }

    /**
     * The homepage uses the homepage OG title, description and default image.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_front_page_uses_homepage_social_settings(): void {
        $this->stub_settings(
            array(
                'homepage_og_title'       => 'Share title',
                'homepage_og_description' => 'Share description',
                'default_og_image'        => 'https://example.com/default.png',
            )
        );

        $tags = $this->build_tags();

        $this->assertSame( 'Share title', $tags['og:title'] );
        $this->assertSame( 'Share description', $tags['og:description'] );
        $this->assertSame( 'https://example.com/default.png', $tags['og:image'] );
    }

    /**
     * Without the homepage social settings the site name, tagline and site icon are used.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_front_page_falls_back_without_social_settings(): void {
        $this->stub_settings( array() );

        $tags = $this->build_tags();

        $this->assertSame( 'Nimbly Mail', $tags['og:title'] );
        $this->assertSame( 'Nimbly Mail', $tags['og:description'] );
        $this->assertSame( 'https://example.com/icon.png', $tags['og:image'] );
    }

    /**
     * A post without a social or featured image uses the default image, and articles name the publisher.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_post_uses_default_image_and_publisher(): void {
        $this->stub_settings(
            array(
                'default_og_image' => 'https://example.com/default.png',
                'facebook_url'     => 'https://facebook.com/nimbly',
            )
        );

        $post              = new WP_Post();
        $post->ID          = 42;
        $post->post_type   = 'post';
        $post->post_author = 1;

        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_the_title' )->justReturn( 'Hello' );
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.com/hello/' );
        Functions\when( 'get_the_date' )->justReturn( '2026-01-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-01-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ada' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );

        $tags = $this->build_tags();

        $this->assertSame( 'https://example.com/default.png', $tags['og:image'] );
        $this->assertSame( 'https://facebook.com/nimbly', $tags['article:publisher'] );
    }

    /**
     * A featured image prints its alt text as og:image:alt; a pasted image prints none.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_featured_image_prints_its_alt_text(): void {
        $this->stub_settings( array() );

        $post              = new WP_Post();
        $post->ID          = 42;
        $post->post_type   = 'page';
        $post->post_author = 1;

        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key ) {
                return 12 === $id && '_wp_attachment_image_alt' === $key ? 'Raised beds in a back garden' : '';
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'get_the_title' )->justReturn( 'Hello' );
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.com/hello/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 12 );
        Functions\when( 'wp_get_attachment_url' )->justReturn( 'https://example.com/uploads/12.jpg' );
        Functions\when( 'wp_get_attachment_metadata' )->justReturn(
            array(
                'width'  => 1200,
                'height' => 630,
            )
        );

        $tags = $this->build_tags();

        $this->assertSame( 'https://example.com/uploads/12.jpg', $tags['og:image'] );
        $this->assertSame( 'Raised beds in a back garden', $tags['og:image:alt'] );
    }

    /**
     * A pasted OG image has no alt text, so og:image:alt is left out.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_pasted_image_has_no_alt_text(): void {
        $this->stub_settings( array() );

        $post              = new WP_Post();
        $post->ID          = 42;
        $post->post_type   = 'page';
        $post->post_author = 1;

        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key ) {
                return '_statute_seo_facebook_image' === $key ? 'https://cdn.example.net/card.png' : '';
            }
        );
        Functions\when( 'get_the_title' )->justReturn( 'Hello' );
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.com/hello/' );

        $tags = $this->build_tags();

        $this->assertSame( 'https://cdn.example.net/card.png', $tags['og:image'] );
        $this->assertArrayNotHasKey( 'og:image:alt', $tags );
    }

    /**
     * A term's SEO title and description resolve their variables in the Open Graph tags.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_term_og_tags_resolve_variables(): void {
        $this->stub_settings( array() );
        Functions\when( 'is_front_page' )->justReturn( false );
        foreach ( array( 'is_category', 'is_tag', 'is_tax', 'is_author' ) as $tag ) {
            Functions\when( $tag )->justReturn( 'is_category' === $tag );
        }
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'get_term_link' )->justReturn( 'https://example.com/category/news/' );
        Functions\when( 'is_paged' )->justReturn( false );
        $term              = Mockery::mock( 'WP_Term' );
        $term->term_id     = 5;
        $term->name        = 'News';
        $term->description = '';
        Functions\when( 'get_queried_object' )->justReturn( $term );
        Functions\when( 'get_term_meta' )->alias(
            function ( $term_id, $key ) {
                $meta = array(
                    '_statute_seo_title'            => '%term_title% %sep% %sitename%',
                    '_statute_seo_meta_description' => 'Posts filed under %term_title%.',
                );
                return $meta[ $key ] ?? '';
            }
        );

        ob_start();
        ( new OpenGraphOutput() )->output_og_tags();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString( '<meta property="og:title" content="News - Nimbly Mail" />', $html );
        $this->assertStringContainsString( '<meta property="og:description" content="Posts filed under News." />', $html );
    }

    /**
     * On page 2 of a term archive og:url names page 2, like the canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_term_og_url_matches_canonical(): void {
        $this->stub_settings( array() );
        Functions\when( 'is_front_page' )->justReturn( false );
        foreach ( array( 'is_category', 'is_tag', 'is_tax', 'is_author' ) as $tag ) {
            Functions\when( $tag )->justReturn( 'is_category' === $tag );
        }
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'get_term_link' )->justReturn( 'https://example.com/category/news/' );
        Functions\when( 'get_term_meta' )->justReturn( '' );
        Functions\when( 'is_paged' )->justReturn( true );
        Functions\when( 'get_query_var' )->justReturn( 2 );
        Functions\when( 'trailingslashit' )->alias(
            static function ( $url ) {
                return rtrim( $url, '/' ) . '/';
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            static function ( $url ) {
                return rtrim( $url, '/' ) . '/';
            }
        );
        $rewrite                  = Mockery::mock();
        $rewrite->pagination_base = 'page';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the rewrite object.

        $term              = Mockery::mock( 'WP_Term' );
        $term->term_id     = 5;
        $term->name        = 'News';
        $term->description = '';
        Functions\when( 'get_queried_object' )->justReturn( $term );

        $this->assertSame( 'https://example.com/category/news/page/2/', $this->build_tags()['og:url'] );
    }

    /**
     * Stub an archive request on the given page.
     *
     * @since 1.0.0
     *
     * @param string          $conditional The archive conditional that is true, such as `is_author`.
     * @param int             $paged       Current page number, 0 on page 1.
     * @param string|string[] $post_type   The post_type query var.
     *
     * @return void
     */
    private function stub_archive_request( string $conditional, int $paged, $post_type = '' ): void {
        $this->stub_settings( array() );
        Functions\when( 'is_front_page' )->justReturn( false );
        foreach ( array( 'is_category', 'is_tag', 'is_tax', 'is_author' ) as $tag ) {
            Functions\when( $tag )->justReturn( $conditional === $tag );
        }
        Functions\when( 'is_post_type_archive' )->alias(
            static function ( $type = '' ) use ( $conditional, $post_type ) {
                return 'is_post_type_archive' === $conditional && ( '' === $type || in_array( $type, (array) $post_type, true ) );
            }
        );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'is_paged' )->justReturn( $paged > 1 );
        Functions\when( 'get_query_var' )->alias(
            static function ( $key ) use ( $paged, $post_type ) {
                return 'post_type' === $key ? $post_type : $paged;
            }
        );
        Functions\when( 'trailingslashit' )->alias(
            static function ( $url ) {
                return rtrim( $url, '/' ) . '/';
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            static function ( $url ) {
                return rtrim( $url, '/' ) . '/';
            }
        );
        $rewrite                  = Mockery::mock();
        $rewrite->pagination_base = 'page';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the rewrite object.

        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, true );
    }

    /**
     * Stub the queried author archive.
     *
     * @since 1.0.0
     *
     * @param string $custom Custom canonical URL stored on the author, or empty.
     *
     * @return void
     */
    private function stub_author( string $custom ): void {
        $author               = new WP_User();
        $author->ID           = 3;
        $author->display_name = 'Ada';
        $author->description  = 'Bio';
        Functions\when( 'get_queried_object' )->justReturn( $author );
        Functions\when( 'get_queried_object_id' )->justReturn( 3 );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.com/author/ada/' );
        Functions\when( 'get_user_meta' )->alias(
            static function ( $user_id, $key ) use ( $custom ) {
                return '_statute_seo_canonical_url' === $key ? $custom : '';
            }
        );
    }

    /**
     * On page 2 of an author archive og:url names page 2, like the canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_author_og_url_matches_canonical(): void {
        $this->stub_archive_request( 'is_author', 2 );
        $this->stub_author( '' );

        $this->assertSame( 'https://example.com/author/ada/page/2/', $this->build_tags()['og:url'] );
    }

    /**
     * A custom canonical set on the author is the og:url on every page.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_author_custom_canonical_is_og_url(): void {
        $this->stub_archive_request( 'is_author', 2 );
        $this->stub_author( 'https://example.com/about-ada/' );

        $this->assertSame( 'https://example.com/about-ada/', $this->build_tags()['og:url'] );
    }

    /**
     * A post type archive prints its archive URL, with the page number when paged.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_post_type_archive_og_url(): void {
        $this->stub_archive_request( 'is_post_type_archive', 3, 'book' );
        Functions\when( 'get_post_type_archive_link' )->alias(
            static function ( $post_type ) {
                return 'https://example.com/' . $post_type . 's/';
            }
        );

        $this->assertSame( 'https://example.com/books/page/3/', $this->build_tags()['og:url'] );
    }

    /**
     * The WooCommerce shop, whose queried object is the shop page, prints the shop URL.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_shop_og_url_is_the_product_archive(): void {
        $this->stub_archive_request( 'is_post_type_archive', 0, array( 'product' ) );
        $shop     = new WP_Post();
        $shop->ID = 7;
        Functions\when( 'get_queried_object' )->justReturn( $shop );
        Functions\when( 'get_post_type_archive_link' )->alias(
            static function ( $post_type ) {
                return 'product' === $post_type ? 'https://example.com/shop/' : false;
            }
        );

        $this->assertSame( 'https://example.com/shop/', $this->build_tags()['og:url'] );
    }

    /**
     * A custom canonical set on the shop page is the og:url on every page, like the canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_shop_custom_canonical_is_og_url(): void {
        $this->is_shop = true;
        $this->stub_archive_request( 'is_post_type_archive', 2, array( 'product' ) );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/shop/' );
        Functions\when( 'wc_get_page_id' )->justReturn( 7 );
        Functions\expect( 'get_post_meta' )->with( 7, '_statute_seo_canonical_url', true )->andReturn( 'https://example.com/store/' );

        $this->assertSame( 'https://example.com/store/', $this->build_tags()['og:url'] );
    }

    /**
     * Every page of the knowledge base archive names page 1, like its canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_kb_archive_og_url_stays_on_page_one(): void {
        $this->stub_archive_request( 'is_post_type_archive', 2, LicensioKb::POST_TYPE );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/kb/' );

        $this->assertSame( 'https://example.com/kb/', $this->build_tags()['og:url'] );
    }

    /**
     * A search scoped to a post type archive prints no og:url.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_post_type_archive_search_has_no_og_url(): void {
        $this->stub_archive_request( 'is_post_type_archive', 0, 'book' );
        Functions\when( 'is_search' )->justReturn( true );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.com/books/' );

        $this->assertArrayNotHasKey( 'og:url', $this->build_tags() );
    }
}
