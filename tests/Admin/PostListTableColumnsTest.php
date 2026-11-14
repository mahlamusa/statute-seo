<?php
/**
 * Tests for the posts list SEO columns.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\PostListTableColumns;
use WP_Post;

/**
 * Checks that the SEO Title and SEO Desc cells resolve template variables.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\PostListTableColumns
 */
class PostListTableColumnsTest extends TestCase {

    /**
     * Post meta returned by the get_post_meta stub.
     *
     * @var array<string, string>
     */
    private array $meta = array();

    /**
     * Stub the WordPress functions the cells call.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();
        $this->meta = array();

        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                if ( 'statute_seo_settings' === $name ) {
                    return array(
                        'titles' => array(
                            'website_name'    => 'Green Thumb',
                            'title_separator' => '|',
                        ),
                    );
                }
                return $fallback;
            }
        );
        Functions\when( 'get_bloginfo' )->justReturn( 'Grow your own' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                unset( $post_id );
                return $this->meta[ $key ] ?? '';
            }
        );

        $post               = new WP_Post();
        $post->ID           = 7;
        $post->post_type    = 'post';
        $post->post_title   = 'Plan a Small Vegetable Garden';
        $post->post_excerpt = 'The post excerpt.';
        $post->post_content = '';
        Functions\when( 'get_post' )->justReturn( $post );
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
     * Render one column cell and return its output.
     *
     * @since 1.0.0
     *
     * @param string $column Column slug.
     *
     * @return string
     */
    private function cell( string $column ): string {
        ob_start();
        ( new PostListTableColumns() )->render_column( $column, 7 );
        return (string) ob_get_clean();
    }

    /**
     * A custom SEO title shows with its variables resolved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_title_variables_are_resolved(): void {
        $this->meta['_statute_seo_title'] = '%title%: 7 Easy Steps %sep% %sitename%';

        $this->assertSame( 'Plan a Small Vegetable Garden: 7 Easy Steps | Green Thumb', $this->cell( PostListTableColumns::COL_TITLE ) );
    }

    /**
     * A custom SEO description shows with its variables resolved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_description_variables_are_resolved(): void {
        $this->meta['_statute_seo_meta_description'] = '%excerpt% From %sitename%.';

        $this->assertSame( 'The post excerpt. From Green Thumb.', $this->cell( PostListTableColumns::COL_DESC ) );
    }
}
