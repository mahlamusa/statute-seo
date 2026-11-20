<?php
/**
 * Tests for the Licensio KB FAQ block reader.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Licensio_KB_Article_Order;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LicensioKbFaqReader;
use WP_Post;
use WP_Term;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';

/**
 * The reader takes the attributes of every `licensio-kb/faq` block from the
 * parsed blocks, inner blocks included, runs the block's article query and
 * turns the articles into plain-text pairs. Articles without an answer are
 * left out, and nothing is read while Licensio KB is not loaded.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LicensioKbFaqReader
 */
class LicensioKbFaqReaderTest extends TestCase {

    /**
     * Query arguments of each get_posts() call.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    private $queries = array();

    /**
     * Set up Brain Monkey and the query double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Stands in for wp_strip_all_tags() itself.
            }
        );
        $this->queries = array();
        Functions\when( 'get_posts' )->alias(
            function ( $args ) {
                $this->queries[] = $args;
                return array(
                    $this->article( 'How do I install &amp; activate it?', '<p>Upload the zip.</p>' ),
                    $this->article( 'No excerpt', '' ),
                );
            }
        );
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
     * Build an article.
     *
     * @since 1.0.0
     *
     * @param string $title   Title.
     * @param string $excerpt Excerpt.
     *
     * @return WP_Post
     */
    private function article( string $title, string $excerpt ): WP_Post {
        $post               = new WP_Post();
        $post->post_title   = $title;
        $post->post_excerpt = $excerpt;
        return $post;
    }

    /**
     * Build the post holding the blocks.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $blocks Parsed blocks.
     *
     * @return WP_Post
     */
    private function post( array $blocks ): WP_Post {
        Functions\when( 'parse_blocks' )->justReturn( $blocks );
        $post               = new WP_Post();
        $post->post_content = '<!-- wp:licensio-kb/faq /-->';
        return $post;
    }

    /**
     * A parsed FAQ block.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $attrs Block attributes.
     *
     * @return array<string, mixed>
     */
    private static function faq_block( array $attrs = array() ): array {
        return array(
            'blockName'   => 'licensio-kb/faq',
            'attrs'       => $attrs,
            'innerBlocks' => array(),
        );
    }

    /**
     * Load the Licensio KB class doubles.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function load_kb(): void {
        require_once __DIR__ . '/stubs/LicensioKbClasses.php';
        Licensio_KB_Article_Order::$ordered = array();
    }

    /**
     * A nested FAQ block gives decoded plain-text pairs, articles without an answer left out.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reads_pairs_from_nested_block(): void {
        $this->load_kb();
        Filters\expectApplied( 'licensio_block_article_query_args' )->once()->with( Mockery::type( 'array' ), 'licensio-kb/faq' )->andReturnFirstArg();
        $post = $this->post(
            array(
                array(
                    'blockName'   => 'core/group',
                    'attrs'       => array(),
                    'innerBlocks' => array( self::faq_block( array( 'count' => 5 ) ) ),
                ),
            )
        );

        $pairs = ( new LicensioKbFaqReader() )->read( $post );

        $this->assertSame(
            array(
                array(
                    'question' => 'How do I install & activate it?',
                    'answer'   => 'Upload the zip.',
                ),
            ),
            $pairs
        );
        $this->assertCount( 1, $this->queries );
        $this->assertSame( 'licensio_article', $this->queries[0]['post_type'] );
        $this->assertSame( 'publish', $this->queries[0]['post_status'] );
        $this->assertSame( 5, $this->queries[0]['posts_per_page'] );
        $this->assertSame( 'menu_order', $this->queries[0]['orderby'] );
        $this->assertSame( 'ASC', $this->queries[0]['order'] );
        $this->assertArrayNotHasKey( 'tax_query', $this->queries[0] );
    }

    /**
     * A category block queries that category, in its saved order when it has one.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_category_block_follows_saved_order(): void {
        $this->load_kb();
        Licensio_KB_Article_Order::$ordered = array( 7 );
        $term                               = new WP_Term();
        $term->term_id                      = 7;
        Functions\when( 'get_term_by' )->justReturn( $term );

        ( new LicensioKbFaqReader() )->read( $this->post( array( self::faq_block( array( 'category' => 'billing' ) ) ) ) );

        $this->assertSame( 'licensio_order', $this->queries[0]['orderby'] );
        $this->assertSame( 'billing', $this->queries[0]['tax_query'][0]['terms'] );
        $this->assertSame( 'licensio_category', $this->queries[0]['tax_query'][0]['taxonomy'] );
    }

    /**
     * The same question listed by two blocks appears once.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_two_blocks_list_each_question_once(): void {
        $this->load_kb();

        $pairs = ( new LicensioKbFaqReader() )->read( $this->post( array( self::faq_block(), self::faq_block( array( 'order' => 'desc' ) ) ) ) );

        $this->assertCount( 2, $this->queries );
        $this->assertSame( 'DESC', $this->queries[1]['order'] );
        $this->assertCount( 1, $pairs );
    }

    /**
     * A block that hides the excerpts shows no answers, so it gives no pairs.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_block_without_excerpts_gives_no_pairs(): void {
        $this->load_kb();

        $pairs = ( new LicensioKbFaqReader() )->read( $this->post( array( self::faq_block( array( 'showExcerpt' => false ) ) ) ) );

        $this->assertSame( array(), $pairs );
        $this->assertSame( array(), $this->queries );
    }

    /**
     * Content without the block is not parsed.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_content_without_block_gives_no_pairs(): void {
        $this->load_kb();
        Functions\expect( 'parse_blocks' )->never();
        $post               = new WP_Post();
        $post->post_content = '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->';

        $this->assertSame( array(), ( new LicensioKbFaqReader() )->read( $post ) );
    }

    /**
     * Nothing is read while Licensio KB is not loaded.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_kb_inactive_gives_no_pairs(): void {
        Functions\expect( 'parse_blocks' )->never();
        $post               = new WP_Post();
        $post->post_content = '<!-- wp:licensio-kb/faq /-->';

        $this->assertSame( array(), ( new LicensioKbFaqReader() )->read( $post ) );
        $this->assertSame( array(), $this->queries );
    }
}
