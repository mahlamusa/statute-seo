<?php
/**
 * Tests for ArticleExtensionData.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Admin\PostSeoColumnValues;
use StatuteSeo\Integrations\LicensioKb\ArticleColumns;
use StatuteSeo\Integrations\LicensioKb\ArticleExtensionData;
use WP_Post;

/**
 * The SEO cells of a page of articles are filled in one batch, only for the
 * SEO columns shown, with the post meta of the page read in one call.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\ArticleExtensionData
 */
class ArticleExtensionDataTest extends LicensioKbTestCase {

    /**
     * Column values double.
     *
     * @since 1.0.0
     *
     * @var PostSeoColumnValues|Mockery\MockInterface
     */
    private $values;

    /**
     * IDs passed to each update_meta_cache() call.
     *
     * @since 1.0.0
     *
     * @var array<int, int[]>
     */
    private array $meta_reads = array();

    /**
     * Set up the doubles.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->values     = Mockery::mock( PostSeoColumnValues::class );
        $this->meta_reads = array();

        Functions\when( 'update_meta_cache' )->alias(
            function ( $type, $ids ) {
                $this->meta_reads[] = array( $type, $ids );

                return array();
            }
        );
        $this->stub_capabilities( true );
    }

    /**
     * Build articles.
     *
     * @since 1.0.0
     *
     * @param int ...$ids Article IDs.
     *
     * @return WP_Post[] The articles.
     */
    private function posts( int ...$ids ): array {
        return array_map(
            static function ( int $id ): WP_Post {
                $post     = new WP_Post();
                $post->ID = $id;

                return $post;
            },
            $ids
        );
    }

    /**
     * Fill a batch.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $data  Data other plugins filled.
     * @param WP_Post[]                        $posts The page.
     * @param string[]                         $keys  The keys shown.
     *
     * @return mixed The filled data.
     */
    private function fill( array $data, array $posts, array $keys ) {
        return ( new ArticleExtensionData( $this->values ) )->fill( $data, $posts, $keys );
    }

    /**
     * The batch filter is hooked with its three arguments.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_the_batch_filter(): void {
        $data = new ArticleExtensionData( $this->values );
        Filters\expectAdded( 'licensio_kb_article_extension_data_batch' )->once()->with( array( $data, 'fill' ), 10, 3 );

        $data->register_hooks();
    }

    /**
     * With no SEO column shown nothing is read and the data is returned as given.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_the_data_alone_when_no_seo_column_is_shown(): void {
        $data = array( 1 => array( 'acme/x' => array( 'text' => 'x' ) ) );
        $this->values->shouldNotReceive( 'title', 'title_missing', 'description', 'details', 'links', 'score' );

        $this->assertSame( $data, $this->fill( $data, $this->posts( 1, 2 ), array( 'acme/x' ) ) );
        $this->assertSame( array(), $this->meta_reads );
    }

    /**
     * The page's post meta is read in one call, whatever the number of rows.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reads_the_page_meta_once(): void {
        $this->values->shouldReceive( 'title_missing' )->times( 20 )->andReturn( false );
        $this->values->shouldReceive( 'title' )->times( 20 )->andReturn( 'T' );

        $this->fill( array(), $this->posts( ...range( 1, 20 ) ), array( ArticleColumns::TITLE ) );

        $this->assertSame( array( array( 'post', range( 1, 20 ) ) ), $this->meta_reads );
    }

    /**
     * Only the SEO columns shown are worked out, and other plugins' data is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fills_only_the_shown_columns(): void {
        $posts = $this->posts( 1, 2 );
        $this->values->shouldReceive( 'title_missing' )->twice()->andReturn( false );
        $this->values->shouldReceive( 'title' )->twice()->andReturnUsing(
            static function ( WP_Post $post ): string {
                return 'Title ' . $post->ID;
            }
        );
        $this->values->shouldReceive( 'details' )->with( 1 )->once()->andReturn( array( '72', 'Keyword: kb', 'Schema: Article' ) );
        $this->values->shouldReceive( 'details' )->with( 2 )->once()->andReturn( array( 'N/A', 'Keyword: Not Set', 'Schema: None' ) );
        $this->values->shouldReceive( 'score' )->with( 1 )->andReturn( 72 );
        $this->values->shouldReceive( 'score' )->with( 2 )->andReturn( null );
        $this->values->shouldNotReceive( 'description', 'links' );

        $data = $this->fill(
            array( 1 => array( 'acme/x' => array( 'text' => 'x' ) ) ),
            $posts,
            array( 'acme/x', ArticleColumns::TITLE, ArticleColumns::DETAILS )
        );

        $this->assertSame(
            array(
                1 => array(
                    'acme/x'                => array( 'text' => 'x' ),
                    ArticleColumns::TITLE   => array(
                        'text'    => 'Title 1',
                        'missing' => false,
                    ),
                    ArticleColumns::DETAILS => array(
                        'lines' => array( '72', 'Keyword: kb', 'Schema: Article' ),
                        'score' => 72,
                        'text'  => '72 · Keyword: kb · Schema: Article',
                    ),
                ),
                2 => array(
                    ArticleColumns::TITLE   => array(
                        'text'    => 'Title 2',
                        'missing' => false,
                    ),
                    ArticleColumns::DETAILS => array(
                        'lines' => array( 'N/A', 'Keyword: Not Set', 'Schema: None' ),
                        'score' => null,
                        'text'  => 'N/A · Keyword: Not Set · Schema: None',
                    ),
                ),
            ),
            $data
        );
    }

    /**
     * The score cell carries the band and whether the user may edit the article.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_score_cell_has_the_band_and_the_edit_capability(): void {
        $this->values->shouldReceive( 'score' )->with( 1 )->andReturn( 92 );
        $this->values->shouldReceive( 'score' )->with( 2 )->andReturn( null );

        $data = $this->fill( array(), $this->posts( 1, 2 ), array( ArticleColumns::SCORE ) );

        $this->assertSame( 92, $data[1][ ArticleColumns::SCORE ]['score'] );
        $this->assertSame( 'Excellent', $data[1][ ArticleColumns::SCORE ]['label'] );
        $this->assertTrue( $data[1][ ArticleColumns::SCORE ]['can_edit'] );
        $this->assertSame( '92', $data[1][ ArticleColumns::SCORE ]['text'] );
        $this->assertStringContainsString( '#1f8a5b', $data[1][ ArticleColumns::SCORE ]['tone'] );

        $this->assertNull( $data[2][ ArticleColumns::SCORE ]['score'] );
        $this->assertSame( 'No data', $data[2][ ArticleColumns::SCORE ]['label'] );
        $this->assertFalse( $data[2][ ArticleColumns::SCORE ]['can_edit'] );
        $this->assertSame( '—', $data[2][ ArticleColumns::SCORE ]['text'] );
    }

    /**
     * Without the Content Optimizer capability or manage_options, the chip of
     * an article the user may edit is read-only, because the drawer's routes
     * would refuse the user.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_score_cell_is_read_only_without_the_optimizer_capability(): void {
        $this->stub_capabilities( false );
        $this->values->shouldReceive( 'score' )->with( 1 )->andReturn( 92 );

        $data = $this->fill( array(), $this->posts( 1 ), array( ArticleColumns::SCORE ) );

        $this->assertSame( 92, $data[1][ ArticleColumns::SCORE ]['score'] );
        $this->assertFalse( $data[1][ ArticleColumns::SCORE ]['can_edit'] );
    }

    /**
     * Let the user edit article 1 only.
     *
     * @since 1.0.0
     *
     * @param bool $optimizer Whether the user has the Content Optimizer capability.
     *
     * @return void
     */
    private function stub_capabilities( bool $optimizer ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = null ) use ( $optimizer ): bool {
                if ( 'statute_seo_optimizer' === $cap ) {
                    return $optimizer;
                }

                return 'edit_post' === $cap && 1 === $id;
            }
        );
    }

    /**
     * The description and link counts are text, with a dash for missing counts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_description_and_links_cells(): void {
        $this->values->shouldReceive( 'description_missing' )->andReturn( false );
        $this->values->shouldReceive( 'description' )->andReturn( 'A description' );
        $this->values->shouldReceive( 'links' )->with( 1 )->andReturn( '3 internal, 1 external' );
        $this->values->shouldReceive( 'links' )->with( 2 )->andReturn( null );

        $data = $this->fill( array(), $this->posts( 1, 2 ), array( ArticleColumns::DESC, ArticleColumns::LINKS ) );

        $this->assertSame(
            array(
                'text'    => 'A description',
                'missing' => false,
            ),
            $data[1][ ArticleColumns::DESC ]
        );
        $this->assertSame( array( 'text' => '3 internal, 1 external' ), $data[1][ ArticleColumns::LINKS ] );
        $this->assertSame( array( 'text' => '—' ), $data[2][ ArticleColumns::LINKS ] );
    }

    /**
     * An article without a meta description of its own says Missing above the fallback, as the Posts list does.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_description_cell(): void {
        $this->values->shouldReceive( 'description_missing' )->andReturn( true );
        $this->values->shouldReceive( 'missing_description_lines' )->andReturn( array( 'Missing', 'Fallback: Coming soon.' ) );

        $data = $this->fill( array(), $this->posts( 1 ), array( ArticleColumns::DESC ) );

        $this->assertSame(
            array(
                'text'    => 'Missing · Fallback: Coming soon.',
                'missing' => true,
                'lines'   => array( 'Missing', 'Fallback: Coming soon.' ),
            ),
            $data[1][ ArticleColumns::DESC ]
        );
    }

    /**
     * An article without an SEO title of its own says Missing above the title the page prints, as the Posts list does.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_title_cell(): void {
        $this->values->shouldReceive( 'title_missing' )->andReturn( true );
        $this->values->shouldReceive( 'missing_title_lines' )->andReturn( array( 'Missing', 'Fallback: Guide - Site' ) );
        $this->values->shouldNotReceive( 'title' );

        $data = $this->fill( array(), $this->posts( 1 ), array( ArticleColumns::TITLE ) );

        $this->assertSame(
            array(
                'text'    => 'Missing · Fallback: Guide - Site',
                'missing' => true,
                'lines'   => array( 'Missing', 'Fallback: Guide - Site' ),
            ),
            $data[1][ ArticleColumns::TITLE ]
        );
    }
}
