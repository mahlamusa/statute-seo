<?php
/**
 * Tests for TitleTemplate.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace {
    if ( ! class_exists( 'WP_Post' ) ) {
        class WP_Post {
            public $post_type;
            public $post_title;
            public $post_content;
            public $post_excerpt;
            public function __construct( $post = null ) {
                if ( $post ) {
                    foreach ( get_object_vars( $post ) as $key => $value ) {
                        $this->$key = $value;
                    }
                }
            }
        }
    }
}

namespace StatuteSeo\Tests\Utils {

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\TitleTemplate;
use stdClass;
use WP_Post;
use WP_User;

/**
 * TitleTemplate test suite.
 *
 * @covers \StatuteSeo\Utils\TitleTemplate
 */
class TitleTemplateTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_bloginfo' )->justReturn( 'Test Site Name' );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'wp_trim_words' )->returnArg();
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
     * Resolving titles works correctly.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_resolve_title(): void {
        $post             = new WP_Post( new stdClass() );
        $post->post_type  = 'post';
        $post->post_title = 'My Test Post';

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get_group' )->with( 'titles' )->andReturn(
            array(
                'post_title_template' => '%title% %sep% %sitename%',
            )
        );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default ) {
            if ( 'title_separator' === $key ) {
                return '-';
            }
            if ( 'website_name' === $key ) {
                return 'Test Site Name';
            }
            return $default;
            }
        );

        $resolved = TitleTemplate::resolve_title( $post );
        $this->assertSame( 'My Test Post - Test Site Name', $resolved );
    }

    /**
     * Resolving description works correctly.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_resolve_description(): void {
        $post               = new WP_Post( new stdClass() );
        $post->post_type    = 'post';
        $post->post_title   = 'My Test Post';
        $post->post_content = 'This is my post content.';
        $post->post_excerpt = '';

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get_group' )->with( 'titles' )->andReturn(
            array(
                'post_description_template' => '%excerpt%',
            )
        );
        $settings->shouldReceive( 'get' )->andReturn( '' );

        $resolved = TitleTemplate::resolve_description( $post );
        $this->assertSame( 'This is my post content.', $resolved );
    }

    /**
     * The %primary_category% variable resolves to the post's primary category.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_resolve_title_template_with_primary_category(): void {
        $post             = new WP_Post( new stdClass() );
        $post->post_type  = 'post';
        $post->post_title = 'My Test Post';

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                return 'title_separator' === $key ? '-' : $default_value;
            }
        );
        $primary_term = Mockery::mock( 'alias:\StatuteSeo\Meta\PrimaryTerm' );
        $primary_term->shouldReceive( 'category_name' )->once()->with( $post )->andReturn( 'Guides' );

        $this->assertSame( 'My Test Post - Guides', TitleTemplate::resolve_title_template( '%title% %sep% %primary_category%', $post ) );
    }

    /**
     * Templates without %primary_category% do no category lookup.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_primary_category_not_looked_up_when_unused(): void {
        $post               = new WP_Post( new stdClass() );
        $post->post_type    = 'post';
        $post->post_title   = 'My Test Post';
        $post->post_content = '';
        $post->post_excerpt = 'Short.';

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                return $default_value;
            }
        );
        $primary_term = Mockery::mock( 'alias:\StatuteSeo\Meta\PrimaryTerm' );
        $primary_term->shouldReceive( 'category_name' )->never();

        $this->assertSame( 'Short.', TitleTemplate::resolve_description_template( '%excerpt%', $post ) );
        $this->assertSame( 'My Test Post', TitleTemplate::resolve_title_template( '%title%', $post ) );
    }

    /**
     * Replace placeholders works directly.
     *
     * @return void
     */
    public function test_replace_placeholders(): void {
        $template = 'Hello %name%';
        $vars     = array( 'name' => 'World' );

        $resolved = TitleTemplate::replace_placeholders( $template, $vars );
        $this->assertSame( 'Hello World', $resolved );
    }

    /**
     * Resolving an ad-hoc title template substitutes its tokens against the
     * post — this is what lets the auditor and drawer score/preview a per-post
     * title that itself contains variables.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_resolve_title_template_substitutes_tokens(): void {
        $post             = new WP_Post( new stdClass() );
        $post->post_type  = 'post';
        $post->post_title = 'My Test Post';

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default ) {
            if ( 'title_separator' === $key ) {
                return '-';
            }
            if ( 'website_name' === $key ) {
                return 'Test Site Name';
            }
            return $default;
            }
        );

        $resolved = TitleTemplate::resolve_title_template( '%title% %sep% %sitename%', $post );
        $this->assertSame( 'My Test Post - Test Site Name', $resolved );
    }

    /**
     * A literal title with no %placeholders% is returned untouched. The guard
     * matters: without it, separator trimming would strip the leading/trailing
     * dashes from a plain custom title.
     *
     * @return void
     */
    public function test_resolve_title_template_leaves_literal_untouched(): void {
        $post             = new WP_Post( new stdClass() );
        $post->post_type  = 'post';
        $post->post_title = 'My Test Post';

        $literal = '- A literal custom title -';
        $this->assertSame( $literal, TitleTemplate::resolve_title_template( $literal, $post ) );
    }

    /**
     * Resolving an ad-hoc description template substitutes %excerpt%.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_resolve_description_template_substitutes_tokens(): void {
        $post               = new WP_Post( new stdClass() );
        $post->post_type    = 'post';
        $post->post_title   = 'My Test Post';
        $post->post_content = 'This is my post content.';
        $post->post_excerpt = 'Hand-written excerpt.';

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturn( '' );

        $resolved = TitleTemplate::resolve_description_template( '%excerpt%', $post );
        $this->assertSame( 'Hand-written excerpt.', $resolved );
    }

    /**
     * Without a context (the front page showing the latest posts, a search
     * or a 404) only the site variables resolve; the post variables stay.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_resolve_title_template_without_context_resolves_site_variables_only(): void {
        $this->stub_archive_settings();

        $this->assertSame( 'Some Term Name', TitleTemplate::resolve_title_template( 'Some Term Name', null ) );
        $this->assertSame( '%title% - Test Site Name', TitleTemplate::resolve_title_template( '%title% %sep% %sitename%', null ) );
    }

    /**
     * Same guarantee as above for resolve_description_template().
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_resolve_description_template_without_context_resolves_site_variables_only(): void {
        $this->stub_archive_settings();

        $this->assertSame( 'Some term description.', TitleTemplate::resolve_description_template( 'Some term description.', null ) );
        $this->assertSame( '%excerpt%', TitleTemplate::resolve_description_template( '%excerpt%', null ) );
        $this->assertSame( 'Welcome to Test Site Name.', TitleTemplate::resolve_description_template( 'Welcome to %sitename%.', null ) );
    }

    /**
     * Stub the settings a term or author template reads.
     *
     * @return void
     */
    private function stub_archive_settings(): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                if ( 'title_separator' === $key ) {
                    return '-';
                }
                return $default_value;
            }
        );
    }

    /**
     * A term title and description resolve %title%, %term_title%, %term_description% and %sitename%.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_templates_resolve_against_a_term(): void {
        $this->stub_archive_settings();
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        $term              = Mockery::mock( 'WP_Term' );
        $term->name        = 'News';
        $term->description = '<p>Latest <strong>news</strong>.</p>';

        $this->assertSame( 'News - Test Site Name', TitleTemplate::resolve_title_template( '%term_title% %sep% %sitename%', $term ) );
        $this->assertSame( 'News: Latest news.', TitleTemplate::resolve_description_template( '%title%: %term_description%', $term ) );
    }

    /**
     * An author title and description resolve %user_name% and %title% to the author name.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_templates_resolve_against_an_author(): void {
        $this->stub_archive_settings();
        $author               = new WP_User();
        $author->display_name = 'Ada Lovelace';

        $this->assertSame( 'Posts by Ada Lovelace.', TitleTemplate::resolve_description_template( 'Posts by %user_name%.', $author ) );
        $this->assertSame( 'Ada Lovelace - Test Site Name', TitleTemplate::resolve_title_template( '%title% %sep% %sitename%', $author ) );
    }
}

}
