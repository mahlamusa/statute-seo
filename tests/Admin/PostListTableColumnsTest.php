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
        Functions\when( 'get_the_title' )->justReturn( $post->post_title );
        foreach ( array( 'is_paged', 'is_search', 'is_date', 'is_author' ) as $conditional ) {
            Functions\when( $conditional )->justReturn( false );
        }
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
     * Stub the capabilities of a user who may edit post 7.
     *
     * @since 1.0.0
     *
     * @param bool $optimizer Whether the user has the Content Optimizer capability.
     *
     * @return void
     */
    private function can_edit_post( bool $optimizer ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = null ) use ( $optimizer ): bool {
                if ( 'statute_seo_optimizer' === $cap ) {
                    return $optimizer;
                }

                return 'edit_post' === $cap && 7 === $id;
            }
        );
    }

    /**
     * With the Content Optimizer capability, the score chip opens the drawer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_score_chip_opens_the_drawer_for_an_optimizer(): void {
        $this->can_edit_post( true );
        $this->meta['_statute_seo_score']      = '72';
        $this->meta['_statute_seo_audit_data'] = '{"score":72}';

        $cell = $this->cell( PostListTableColumns::COL_SCORE );

        $this->assertStringContainsString( '<button type="button" class="statute-seo-trigger statute-seo-score-chip" data-id="7"', $cell );
    }

    /**
     * Without the Content Optimizer capability or manage_options, a user who
     * may edit the post gets the read-only chip, still with its score.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_score_chip_is_read_only_without_the_optimizer_capability(): void {
        $this->can_edit_post( false );
        $this->meta['_statute_seo_score']      = '72';
        $this->meta['_statute_seo_audit_data'] = '{"score":72}';

        $cell = $this->cell( PostListTableColumns::COL_SCORE );

        $this->assertStringNotContainsString( 'statute-seo-trigger', $cell );
        $this->assertStringNotContainsString( '<button', $cell );
        $this->assertStringContainsString( '<span class="statute-seo-score-chip__num">72</span>', $cell );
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

    /**
     * A long description is cut at 60 characters with an ellipsis.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_long_description_is_cut(): void {
        $this->meta['_statute_seo_meta_description'] = str_repeat( 'abcde ', 12 ) . 'tail';

        $this->assertSame( str_repeat( 'abcde ', 10 ) . '…', $this->cell( PostListTableColumns::COL_DESC ) );
    }

    /**
     * The details cell prints the score, focus keyword and schema lines, escaped and joined by line breaks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_details_cell_markup(): void {
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        $this->meta['_statute_seo_score']          = '72';
        $this->meta['_statute_seo_audit_data']     = '{"score":72}';
        $this->meta['_statute_seo_focus_keywords'] = array( '<b>kb</b>', 'help' );

        $this->assertSame(
            '<div class="statute-seo-list-details"><span class="statute-seo-list-details__score" data-id="7">72</span><br>Keyword: &lt;b&gt;kb&lt;/b&gt;<br>Schema: Article</div>',
            $this->cell( PostListTableColumns::COL_DETAILS )
        );
    }

    /**
     * Without a score or keyword the details cell says so.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_details_cell_without_score_or_keyword(): void {
        Functions\when( 'get_post_type' )->justReturn( 'post' );

        $this->assertSame(
            '<div class="statute-seo-list-details"><span class="statute-seo-list-details__score" data-id="7">N/A</span><br>Keyword: Not Set<br>Schema: Article</div>',
            $this->cell( PostListTableColumns::COL_DETAILS )
        );
    }

    /**
     * A stored score without its audit gives the chip no score, so the details
     * cell shows none either, and the hydration fills both.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_details_cell_agrees_with_the_score_chip(): void {
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'current_user_can' )->justReturn( true );
        $this->meta['_statute_seo_score'] = '72';

        $this->assertStringContainsString( 'data-needs-hydration="1"', $this->cell( PostListTableColumns::COL_SCORE ) );
        $this->assertStringContainsString( 'data-id="7">N/A</span>', $this->cell( PostListTableColumns::COL_DETAILS ) );
    }

    /**
     * Without a meta description of its own the cell says Missing above the fallback the page prints.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_description_shows_missing_above_the_fallback(): void {
        $this->assertSame(
            '<span class="statute-seo-list-missing">Missing</span><br><span class="statute-seo-list-fallback">Fallback: The post excerpt.</span>',
            $this->cell( PostListTableColumns::COL_DESC )
        );
    }

    /**
     * Without an SEO title of its own the cell says Missing above the title the page prints.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_title_shows_missing_above_the_fallback(): void {
        $this->assertSame(
            '<span class="statute-seo-list-missing">Missing</span><br><span class="statute-seo-list-fallback">Fallback: Plan a Small Vegetable Garden | Green Thumb</span>',
            $this->cell( PostListTableColumns::COL_TITLE )
        );
    }
}
