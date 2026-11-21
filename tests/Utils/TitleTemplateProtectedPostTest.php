<?php
/**
 * Tests for TitleTemplate with password protected posts.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;

/**
 * TitleTemplate password protected post test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Utils\TitleTemplate
 */
class TitleTemplateProtectedPostTest extends TestCase {

    /**
     * Set up Brain Monkey and the WordPress functions the templates use.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_bloginfo' )->justReturn( '' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_trim_words' )->returnArg();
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
     * Build a post with an excerpt and body.
     *
     * @since 1.0.0
     *
     * @param string $password Post password, empty for none.
     * @param string $excerpt  Manual excerpt.
     *
     * @return WP_Post Post.
     */
    private function post( string $password, string $excerpt ): WP_Post {
        $post                = new WP_Post();
        $post->post_type     = 'post';
        $post->post_title    = 'My Test Post';
        $post->post_content  = 'Secret post content.';
        $post->post_excerpt  = $excerpt;
        $post->post_password = $password;

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get_group' )->andReturn( array( 'post_description_template' => '%title% %excerpt%' ) );
        $settings->shouldReceive( 'get' )->andReturn( '' );

        return $post;
    }

    /**
     * A post without a password resolves %excerpt% from its content.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unprotected_post_resolves_excerpt_from_content(): void {
        $post = $this->post( '', '' );

        $this->assertSame( 'My Test Post Secret post content.', TitleTemplate::resolve_description( $post ) );
    }

    /**
     * A password protected post resolves %excerpt% to nothing, from neither its excerpt nor its content.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_resolves_no_excerpt(): void {
        $post = $this->post( 'secret', 'Secret excerpt.' );

        $this->assertSame( 'My Test Post', trim( TitleTemplate::resolve_description( $post ) ) );
        $this->assertSame( 'My Test Post', trim( TitleTemplate::resolve_description_template( '%title% %excerpt%', $post ) ) );

        $post->post_excerpt = '';
        $this->assertSame( 'My Test Post', trim( TitleTemplate::resolve_description( $post ) ) );
    }
}
