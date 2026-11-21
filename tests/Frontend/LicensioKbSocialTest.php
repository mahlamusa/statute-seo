<?php
/**
 * Tests for the Open Graph and Twitter Card output of Licensio KB articles.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\OpenGraphOutput;
use StatuteSeo\Frontend\SocialImageSource;
use StatuteSeo\Frontend\TwitterCardOutput;
use WP_Post;
use WP_Term;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';

/**
 * A knowledge base article gets the article Open Graph tags and the image
 * fallbacks only while the module is on, Licensio KB is active and the
 * article OG tags setting is on. Otherwise its output matches any other page.
 *
 * Every test runs alone: a stubbed `licensio_kb()` stays defined for the rest
 * of the process, and the module state and image cache are static.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LicensioKbSocial
 * @covers \StatuteSeo\Frontend\OpenGraphOutput
 * @covers \StatuteSeo\Frontend\SocialImageSource
 */
class LicensioKbSocialTest extends TestCase {

    /**
     * Article post ID.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const ARTICLE_ID = 42;

    /**
     * Saved `licensio_kb` settings.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private $kb_settings = array();

    /**
     * Module slugs the user switched off.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private $disabled_modules = array();

    /**
     * Featured image attachment ID of the article, 0 for none.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private $thumbnail = 0;

    /**
     * Image attachment ID of the primary category, 0 for none.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private $category_image = 0;

    /**
     * The article.
     *
     * @since 1.0.0
     *
     * @var WP_Post
     */
    private $post;

    /**
     * Set up Brain Monkey and a single knowledge base article request.
     *
     * The article sits in a top category and its third-level sub-category,
     * has two tags and an image in its content.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->kb_settings      = array();
        $this->disabled_modules = array();
        $this->thumbnail        = 0;
        $this->category_image   = 0;

        $this->post               = new WP_Post();
        $this->post->ID           = self::ARTICLE_ID;
        $this->post->post_type    = LicensioKb::POST_TYPE;
        $this->post->post_author  = 1;
        $this->post->post_excerpt = 'How to install the plugin on Ubuntu.';
        $this->post->post_content = '<!-- wp:image --><figure><img src="https://example.com/inline.png" class="wp-image-7" alt=""/></figure><!-- /wp:image -->';

        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_bloginfo' )->justReturn( 'Docs Site' );
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( self::ARTICLE_ID );
        Functions\when( 'get_queried_object' )->justReturn( $this->post );
        Functions\when( 'get_post' )->justReturn( $this->post );
        Functions\when( 'get_post_type' )->justReturn( LicensioKb::POST_TYPE );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_the_title' )->justReturn( 'Install on Ubuntu' );
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.com/docs/install-on-ubuntu/' );
        Functions\when( 'get_the_date' )->justReturn( '2026-11-01T10:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-11-02T10:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ada' );
        Functions\when( 'home_url' )->justReturn( 'https://example.com' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\when( 'wp_get_attachment_metadata' )->justReturn( array() );
        Functions\when( 'wp_get_attachment_url' )->alias(
            static function ( $id ) {
                return 'https://example.com/uploads/' . $id . '.png';
            }
        );
        Functions\when( 'get_post_thumbnail_id' )->alias(
            function () {
                return $this->thumbnail;
            }
        );
        Functions\when( 'get_term_meta' )->alias(
            function ( $term_id, $key ) {
                return 3 === $term_id && LicensioKb::CATEGORY_IMAGE_META_KEY === $key ? $this->category_image : '';
            }
        );
        Functions\when( 'get_the_terms' )->alias(
            function ( $post_id, $taxonomy ) {
                if ( LicensioKb::TAXONOMY_CATEGORY === $taxonomy ) {
                    return array( $this->term( 1, 'Getting Started', $taxonomy ), $this->term( 3, 'Linux Servers', $taxonomy ) );
                }
                if ( LicensioKb::TAXONOMY_TAG === $taxonomy ) {
                    return array( $this->term( 8, 'ubuntu', $taxonomy ), $this->term( 9, 'linux', $taxonomy ) );
                }
                return false;
            }
        );
        Functions\when( 'get_ancestors' )->alias(
            static function ( $term_id ) {
                return 3 === $term_id ? array( 2, 1 ) : array();
            }
        );
        Functions\when( 'wp_list_pluck' )->alias(
            static function ( $items, $field ) {
                return array_map(
                    static function ( $item ) use ( $field ) {
                        return $item->$field;
                    },
                    $items
                );
            }
        );

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                if ( 'licensio_kb' === $group && array_key_exists( $key, $this->kb_settings ) ) {
                    return $this->kb_settings[ $key ];
                }
                if ( 'social' === $group && 'default_og_image' === $key ) {
                    return 'https://example.com/default.png';
                }
                return $default_value;
            }
        );
        $settings->shouldReceive( 'get_raw' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                return 'modules' === $group && 'disabled' === $key ? $this->disabled_modules : $default_value;
            }
        );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );

        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( false );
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
     * Build a term.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param string $name     Term name.
     * @param string $taxonomy Taxonomy.
     *
     * @return WP_Term
     */
    private function term( int $term_id, string $name, string $taxonomy ): WP_Term {
        $term           = new WP_Term();
        $term->term_id  = $term_id;
        $term->name     = $name;
        $term->taxonomy = $taxonomy;
        return $term;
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
     * Render the Open Graph tags.
     *
     * @since 1.0.0
     *
     * @return string Printed markup.
     */
    private function render_og(): string {
        ob_start();
        ( new OpenGraphOutput() )->output_og_tags();
        return (string) ob_get_clean();
    }

    /**
     * Render the Twitter Card tags.
     *
     * @since 1.0.0
     *
     * @return string Printed markup.
     */
    private function render_twitter(): string {
        ob_start();
        ( new TwitterCardOutput() )->output_twitter_tags();
        return (string) ob_get_clean();
    }

    /**
     * Assert the page carries no knowledge base specific Open Graph output.
     *
     * @since 1.0.0
     *
     * @param string $html Printed Open Graph markup.
     *
     * @return void
     */
    private function assert_plain_page( string $html ): void {
        $this->assertStringContainsString( '<meta property="og:type" content="website" />', $html );
        $this->assertStringNotContainsString( 'article:', $html );
        $this->assertStringContainsString( '<meta property="og:image" content="https://example.com/default.png" />', $html );
    }

    /**
     * An article prints the article type, section, tags, times and featured image.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_article_prints_article_tags(): void {
        $this->activate_kb();
        $this->thumbnail = 5;

        $html = $this->render_og();

        $this->assertStringContainsString( '<meta property="og:type" content="article" />', $html );
        $this->assertStringContainsString( '<meta property="og:title" content="Install on Ubuntu" />', $html );
        $this->assertStringContainsString( '<meta property="og:url" content="https://example.com/docs/install-on-ubuntu/" />', $html );
        $this->assertStringContainsString( '<meta property="article:published_time" content="2026-11-01T10:00:00+00:00" />', $html );
        $this->assertStringContainsString( '<meta property="article:modified_time" content="2026-11-02T10:00:00+00:00" />', $html );
        $this->assertStringContainsString( '<meta property="article:section" content="Linux Servers" />', $html );
        $this->assertStringContainsString(
            '<meta property="article:tag" content="ubuntu" />' . "\n" . '<meta property="article:tag" content="linux" />' . "\n",
            $html
        );
        $this->assertStringContainsString( '<meta property="og:image" content="https://example.com/uploads/5.png" />', $html );

        $twitter = $this->render_twitter();
        $this->assertStringContainsString( '<meta name="twitter:card" content="summary_large_image" />', $twitter );
        $this->assertStringContainsString( '<meta name="twitter:title" content="Install on Ubuntu" />', $twitter );
        $this->assertStringContainsString( '<meta name="twitter:description" content="How to install the plugin on Ubuntu." />', $twitter );
        $this->assertStringContainsString( '<meta name="twitter:image" content="https://example.com/uploads/5.png" />', $twitter );
    }

    /**
     * Without a featured image the first content image is the article image.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_content_image_follows_featured_image(): void {
        $this->activate_kb();
        $this->category_image = 6;

        $this->assertStringContainsString( '<meta property="og:image" content="https://example.com/inline.png" />', $this->render_og() );
        $this->assertSame( 'https://example.com/inline.png', SocialImageSource::og_image_url( self::ARTICLE_ID ) );
        $this->assertStringContainsString( '<meta name="twitter:image" content="https://example.com/inline.png" />', $this->render_twitter() );
    }

    /**
     * An external content image without a media library class is used as it is, without a lookup.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_external_content_image_needs_no_lookup(): void {
        $this->activate_kb();
        $this->post->post_content = '<p>Intro</p><p><img src="https://cdn.example.net/diagram.png" alt="Diagram"></p>';
        Functions\expect( 'attachment_url_to_postid' )->never();

        $this->assertStringContainsString( '<meta property="og:image" content="https://cdn.example.net/diagram.png" />', $this->render_og() );
        $this->assertStringContainsString( '<meta name="twitter:image" content="https://cdn.example.net/diagram.png" />', $this->render_twitter() );
    }

    /**
     * A password protected article shows no content image and no excerpt.
     *
     * The primary category image stands in for the content image.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_protected_article_shows_no_content_image_or_excerpt(): void {
        $this->activate_kb();
        $this->category_image      = 6;
        $this->post->post_password = 'secret';

        $og      = $this->render_og();
        $twitter = $this->render_twitter();

        $this->assertStringNotContainsString( 'inline.png', $og );
        $this->assertStringNotContainsString( 'inline.png', $twitter );
        $this->assertStringNotContainsString( 'How to install the plugin on Ubuntu.', $og );
        $this->assertStringNotContainsString( 'How to install the plugin on Ubuntu.', $twitter );
        $this->assertStringContainsString( '<meta property="og:image" content="https://example.com/uploads/6.png" />', $og );
        $this->assertStringContainsString( '<meta property="og:title" content="Install on Ubuntu" />', $og );
    }

    /**
     * Content image sources and the absolute URL each one gives.
     *
     * Sources that can't make an absolute http(s) URL fall through to the
     * primary category image.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}> Source and expected image URL.
     */
    public static function content_image_sources(): array {
        return array(
            'protocol-relative' => array( '//cdn.example.net/diagram.png', 'https://cdn.example.net/diagram.png' ),
            'root-relative'     => array( '/wp-content/uploads/diagram.png', 'https://example.com/wp-content/uploads/diagram.png' ),
            'page-relative'     => array( 'images/diagram.png', 'https://example.com/uploads/6.png' ),
            'data URI'          => array( 'data:image/png;base64,iVBORw0KGgo=', 'https://example.com/uploads/6.png' ),
            'script URI'        => array( 'javascript:alert(1)', 'https://example.com/uploads/6.png' ),
            'empty'             => array( '', 'https://example.com/uploads/6.png' ),
        );
    }

    /**
     * A content image source is made absolute against the site URL, or skipped when it can't be.
     *
     * @since 1.0.0
     *
     * @dataProvider content_image_sources
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @param string $src      Image source in the content.
     * @param string $expected Expected article image URL.
     *
     * @return void
     */
    public function test_content_image_source_is_made_absolute( string $src, string $expected ): void {
        $this->activate_kb();
        $this->category_image     = 6;
        $this->post->post_content = '<p><img src="' . $src . '" alt=""></p>';

        $this->assertStringContainsString( '<meta property="og:image" content="' . $expected . '" />', $this->render_og() );
        $this->assertSame( $expected, SocialImageSource::og_image_url( self::ARTICLE_ID ) );
        $this->assertStringContainsString( '<meta name="twitter:image" content="' . $expected . '" />', $this->render_twitter() );
    }

    /**
     * Without a featured or content image the primary category image is the article image.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_category_image_follows_content_image(): void {
        $this->activate_kb();
        $this->post->post_content = '<p>No images here.</p>';
        $this->category_image     = 6;

        $this->assertStringContainsString( '<meta property="og:image" content="https://example.com/uploads/6.png" />', $this->render_og() );
        $this->assertStringContainsString( '<meta name="twitter:image" content="https://example.com/uploads/6.png" />', $this->render_twitter() );
    }

    /**
     * Without any article image the default image from Settings > Social is used.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_default_image_follows_category_image(): void {
        $this->activate_kb();
        $this->post->post_content = '';

        $this->assertStringContainsString( '<meta property="og:image" content="https://example.com/default.png" />', $this->render_og() );
        $this->assertSame( '', SocialImageSource::og_image_url( self::ARTICLE_ID ) );
    }

    /**
     * With the article OG tags setting off the article is a plain page.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_setting_off_gives_plain_page(): void {
        $this->activate_kb();
        $this->kb_settings['enable_og_article'] = false;

        $this->assert_plain_page( $this->render_og() );
        $this->assertSame( '', SocialImageSource::og_image_url( self::ARTICLE_ID ) );
    }

    /**
     * With the module switched off the article is a plain page.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_module_off_gives_plain_page(): void {
        $this->activate_kb();
        $this->disabled_modules = array( 'licensio-kb' );

        $this->assert_plain_page( $this->render_og() );
        $this->assertSame( '', SocialImageSource::og_image_url( self::ARTICLE_ID ) );
    }

    /**
     * With Licensio KB inactive the output is unchanged and no KB data is read.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_inactive_kb_gives_plain_page_without_kb_lookups(): void {
        Functions\expect( 'get_the_terms' )->never();
        Functions\expect( 'get_term_meta' )->never();

        $this->assert_plain_page( $this->render_og() );
        $this->assertSame( '', SocialImageSource::og_image_url( self::ARTICLE_ID ) );
        $this->assertStringNotContainsString( 'twitter:image', $this->render_twitter() );
    }
}
