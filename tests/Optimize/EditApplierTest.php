<?php
/**
 * Tests for EditApplier with Gutenberg and classic documents.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\Blocks\ClassicDocument;
use StatuteSeo\Optimize\Blocks\GutenbergDocument;
use StatuteSeo\Optimize\Blocks\HtmlFragment;
use StatuteSeo\Optimize\EditApplier;

/**
 * Covers every edit operation, the skip rules and descending-order application.
 *
 * @covers \StatuteSeo\Optimize\EditApplier
 * @covers \StatuteSeo\Optimize\Blocks\GutenbergDocument
 * @covers \StatuteSeo\Optimize\Blocks\ClassicDocument
 * @covers \StatuteSeo\Optimize\Blocks\HtmlEditor
 */
class EditApplierTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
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
     * Link resolver that only knows post 7.
     *
     * @return callable(int): (string|null) Resolver.
     */
    private function resolver(): callable {
        return static function ( int $post_id ): ?string {
            return 7 === $post_id ? 'https://example.test/divorce-mediation/' : null;
        };
    }

    /**
     * Apply edits to the sample Gutenberg post.
     *
     * @param array<int, mixed> $edits Edits.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array{applied: int, skipped: int}} Blocks and counts.
     */
    private function apply_gutenberg( array $edits ): array {
        $document = new GutenbergDocument( BlockFixtures::gutenberg_post() );
        $counts   = ( new EditApplier() )->apply( $document, $edits, $this->resolver() );
        return array( $document->to_blocks(), $counts );
    }

    /**
     * Named, non-gap blocks of a parsed list.
     *
     * @param array<int, array<string, mixed>> $blocks Parsed blocks.
     *
     * @return array<int, array<string, mixed>> Real blocks.
     */
    private function real_blocks( array $blocks ): array {
        return array_values(
            array_filter(
                $blocks,
                static function ( $block ) {
                    return ! empty( $block['blockName'] );
                }
            )
        );
    }

    /**
     * The replace_text op keeps the element and attributes and escapes the text.
     *
     * @return void
     */
    public function test_gutenberg_replace_text_paragraph_and_heading(): void {
        $document = new GutenbergDocument(
            array(
                BlockFixtures::block( 'core/paragraph', "\n<p>First para about divorce mediation.</p>\n" ),
                BlockFixtures::gap(),
                BlockFixtures::block( 'core/heading', "\n<h2 class=\"wp-block-heading\">Default level</h2>\n" ),
            )
        );
        $counts   = ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'text'  => 'Fees <b>are</b> a < b & c',
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'text'  => 'New heading',
                ),
            ),
            $this->resolver()
        );
        $blocks   = $document->to_blocks();

        $this->assertSame( "\n<p>Fees are a &lt; b &amp; c</p>\n", $blocks[0]['innerHTML'] );
        $this->assertSame( array( $blocks[0]['innerHTML'] ), $blocks[0]['innerContent'] );
        $this->assertSame( "\n<h2 class=\"wp-block-heading\">New heading</h2>\n", $blocks[2]['innerHTML'] );
        $this->assertSame(
            array(
                'applied' => 2,
                'skipped' => 0,
            ),
            $counts
        );
    }

    /**
     * The replace_text op on a list rebuilds its list-item inner blocks.
     *
     * @return void
     */
    public function test_gutenberg_replace_text_list(): void {
        $document = new GutenbergDocument( array( BlockFixtures::list_block( array( 'One', 'Two items' ) ) ) );
        ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'text'  => "Alpha\n\nBeta & co\n",
                ),
            ),
            $this->resolver()
        );

        $this->assertSame(
            '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Alpha</li><!-- /wp:list-item --><!-- wp:list-item --><li>Beta &amp; co</li><!-- /wp:list-item --></ul><!-- /wp:list -->',
            BlockFixtures::serialize( $document->to_blocks() )
        );
    }

    /**
     * The replace_text op on a legacy list rewrites its li elements.
     *
     * @return void
     */
    public function test_gutenberg_replace_text_legacy_list(): void {
        $document = new GutenbergDocument( array( BlockFixtures::block( 'core/list', '<ol class="x"><li>A</li></ol>' ) ) );
        ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'text'  => "B\nC",
                ),
            ),
            $this->resolver()
        );
        $this->assertSame( '<ol class="x"><li>B</li><li>C</li></ol>', $document->to_blocks()[0]['innerHTML'] );
    }

    /**
     * The set_alt op updates the img tag and the block attribute.
     *
     * @return void
     */
    public function test_gutenberg_set_alt(): void {
        list( $blocks ) = $this->apply_gutenberg(
            array(
                array(
                    'op'    => 'set_alt',
                    'index' => 2,
                    'alt'   => 'Lawyer "meeting" client',
                ),
            )
        );

        $this->assertSame(
            array(
                'src' => 'https://example.test/a.jpg',
                'alt' => 'Lawyer "meeting" client',
            ),
            HtmlFragment::image( $blocks[4]['innerHTML'] )
        );
        $this->assertSame( array( $blocks[4]['innerHTML'] ), $blocks[4]['innerContent'] );
        $this->assertArrayNotHasKey( 'alt', $blocks[4]['attrs'] );
        $this->assertSame(
            "\n<figure class=\"wp-block-image\"><img src=\"https://example.test/a.jpg\" alt=\"Lawyer &quot;meeting&quot; client\" class=\"wp-image-9\"/></figure>\n",
            $blocks[4]['innerHTML']
        );
        $this->assertSame( 9, $blocks[4]['attrs']['id'] );
    }

    /**
     * The add_link op uses the local URL for a known site post and refuses unknown ones.
     *
     * @return void
     */
    public function test_gutenberg_add_link_uses_local_url_only(): void {
        list( $blocks, $counts ) = $this->apply_gutenberg(
            array(
                array(
                    'op'      => 'add_link',
                    'index'   => 0,
                    'phrase'  => 'Divorce Mediation',
                    'post_id' => 7,
                    'url'     => 'https://evil.test/',
                ),
                array(
                    'op'      => 'add_link',
                    'index'   => 3,
                    'phrase'  => 'items',
                    'post_id' => 99,
                ),
            )
        );

        $this->assertSame(
            "\n<p>First <strong>para</strong> about <a href=\"https://example.test/divorce-mediation/\">divorce mediation</a>.</p>\n",
            $blocks[0]['innerHTML']
        );
        $this->assertStringNotContainsString( 'evil', BlockFixtures::serialize( $blocks ) );
        $this->assertSame(
            array(
                'applied' => 1,
                'skipped' => 1,
            ),
            $counts
        );
    }

    /**
     * The add_link op on a list searches its list items.
     *
     * @return void
     */
    public function test_gutenberg_add_link_in_list_item(): void {
        list( $blocks ) = $this->apply_gutenberg(
            array(
                array(
                    'op'      => 'add_link',
                    'index'   => 3,
                    'phrase'  => 'items',
                    'post_id' => 7,
                ),
            )
        );

        $this->assertSame(
            '<li>Two <em><a href="https://example.test/divorce-mediation/">items</a></em></li>',
            $blocks[6]['innerBlocks'][1]['innerHTML']
        );
    }

    /**
     * Inserts land after their anchor in received order, with block-editor markup.
     *
     * @return void
     */
    public function test_gutenberg_insert_after_keeps_order(): void {
        list( $blocks ) = $this->apply_gutenberg(
            array(
                array(
                    'op'    => 'insert_after',
                    'index' => 0,
                    'block' => array(
                        'type'  => 'heading',
                        'level' => 3,
                        'text'  => 'Sub',
                    ),
                ),
                array(
                    'op'    => 'insert_after',
                    'index' => 0,
                    'block' => array(
                        'type' => 'paragraph',
                        'text' => 'Extra',
                    ),
                ),
                array(
                    'op'    => 'insert_after',
                    'index' => 4,
                    'block' => array(
                        'type'  => 'heading',
                        'level' => 2,
                        'text'  => 'End',
                    ),
                ),
            )
        );

        $serialized = BlockFixtures::serialize( $blocks );
        $this->assertStringContainsString(
            "about divorce mediation.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Sub</h3>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Extra</p>\n<!-- /wp:paragraph -->",
            $serialized
        );
        $this->assertStringContainsString(
            "<h3 class=\"wp-block-heading\">Third</h3>\n<!-- /wp:heading -->\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">End</h2>\n<!-- /wp:heading -->",
            $serialized
        );
    }

    /**
     * Edits apply in descending index order, so indexes keep pointing at the original blocks.
     *
     * @return void
     */
    public function test_descending_order_targets_original_blocks(): void {
        list( $blocks ) = $this->apply_gutenberg(
            array(
                array(
                    'op'    => 'insert_after',
                    'index' => 0,
                    'block' => array(
                        'type' => 'paragraph',
                        'text' => 'Inserted',
                    ),
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'text'  => 'Original heading one',
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 4,
                    'text'  => 'Original heading four',
                ),
            )
        );

        $real = $this->real_blocks( $blocks );
        $this->assertSame( 'core/paragraph', $real[1]['blockName'] );
        $this->assertStringContainsString( 'Inserted', $real[1]['innerHTML'] );
        $this->assertStringContainsString( 'Original heading one', $real[2]['innerHTML'] );
        $this->assertStringContainsString( '<h3 class="wp-block-heading">Original heading four</h3>', $real[5]['innerHTML'] );
    }

    /**
     * Malformed edits and edits at missing or wrong-type blocks are skipped.
     *
     * @return void
     */
    public function test_skip_rules(): void {
        $original = BlockFixtures::gutenberg_post();

        list( $blocks, $counts ) = $this->apply_gutenberg(
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 2,
                    'text'  => 'Image is not text',
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 99,
                    'text'  => 'Missing',
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 5,
                    'text'  => 'Other block',
                ),
                array(
                    'op'    => 'set_alt',
                    'index' => 0,
                    'alt'   => 'Not an image',
                ),
                array(
                    'op'      => 'add_link',
                    'index'   => 1,
                    'phrase'  => 'Default',
                    'post_id' => 7,
                ),
                array(
                    'op'      => 'add_link',
                    'index'   => 0,
                    'phrase'  => 'absent phrase',
                    'post_id' => 7,
                ),
                array(
                    'op'    => 'insert_after',
                    'index' => 0,
                    'block' => array(
                        'type'  => 'heading',
                        'level' => 5,
                        'text'  => 'Too deep',
                    ),
                ),
                array(
                    'op'    => 'insert_after',
                    'index' => 0,
                    'block' => array(
                        'type' => 'image',
                        'text' => 'x',
                    ),
                ),
                array(
                    'op'    => 'insert_after',
                    'index' => 42,
                    'block' => array(
                        'type' => 'paragraph',
                        'text' => 'Nowhere',
                    ),
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'text'  => '   ',
                ),
                array( 'op' => 'replace_text' ),
                'not-an-array',
                array(
                    'op'    => 'delete_block',
                    'index' => 0,
                ),
            )
        );

        $this->assertSame( $original, $blocks );
        $this->assertSame(
            array(
                'applied' => 0,
                'skipped' => 13,
            ),
            $counts
        );
    }

    /**
     * Classic content supports every operation via top-level DOM nodes.
     *
     * @return void
     */
    public function test_classic_document_edits(): void {
        $html = "<p>Intro about divorce mediation and <a href=\"/x\">divorce mediation</a>.</p>\n"
            . "<h2>Old</h2>\n<p><img src=\"a.jpg\" alt=\"\"></p>\n<ul><li>One</li></ul>\n<div>Keep</div>";

        $document = new ClassicDocument( $html );
        $counts   = ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'text'  => 'New heading',
                ),
                array(
                    'op'    => 'set_alt',
                    'index' => 2,
                    'alt'   => 'Family lawyer',
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 3,
                    'text'  => "Two\nThree",
                ),
                array(
                    'op'      => 'add_link',
                    'index'   => 0,
                    'phrase'  => 'divorce mediation',
                    'post_id' => 7,
                ),
                array(
                    'op'    => 'insert_after',
                    'index' => 1,
                    'block' => array(
                        'type' => 'paragraph',
                        'text' => 'Added',
                    ),
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 4,
                    'text'  => 'Other is not editable',
                ),
            ),
            $this->resolver()
        );

        $this->assertSame(
            "<p>Intro about <a href=\"https://example.test/divorce-mediation/\">divorce mediation</a> and <a href=\"/x\">divorce mediation</a>.</p>\n"
            . "<h2>New heading</h2>\n\n<p>Added</p>\n<p><img src=\"a.jpg\" alt=\"Family lawyer\"></p>\n<ul><li>Two</li><li>Three</li></ul>\n<div>Keep</div>",
            $document->to_content()
        );
        $this->assertSame(
            array(
                'applied' => 5,
                'skipped' => 1,
            ),
            $counts
        );
    }

    /**
     * A phrase that only appears inside an existing link is not linked again.
     *
     * @return void
     */
    public function test_classic_add_link_skips_existing_links(): void {
        $document = new ClassicDocument( '<p>See <a href="/y">divorce mediation</a> now.</p>' );
        $counts   = ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'      => 'add_link',
                    'index'   => 0,
                    'phrase'  => 'divorce mediation',
                    'post_id' => 7,
                ),
            ),
            $this->resolver()
        );

        $this->assertSame( '<p>See <a href="/y">divorce mediation</a> now.</p>', $document->to_content() );
        $this->assertSame( 1, $counts['skipped'] );
    }

    /**
     * The replace_text op can re-level a heading in Gutenberg (tag and attribute).
     *
     * @return void
     */
    public function test_gutenberg_replace_text_sets_heading_level(): void {
        $document = new GutenbergDocument(
            array(
                BlockFixtures::block( 'core/heading', "\n<h1 class=\"wp-block-heading\" id=\"top\">Main</h1>\n", array( 'level' => 1 ) ),
                BlockFixtures::gap(),
                BlockFixtures::block( 'core/heading', "\n<h2 class=\"wp-block-heading\">Skip</h2>\n" ),
            )
        );
        $counts   = ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'text'  => 'Main topic',
                    'level' => 2,
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'level' => 4,
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'text'  => 'Bad level',
                    'level' => 7,
                ),
            ),
            $this->resolver()
        );

        $blocks = $document->to_blocks();
        $this->assertSame( "\n<h2 class=\"wp-block-heading\" id=\"top\">Main topic</h2>\n", $blocks[0]['innerHTML'] );
        $this->assertArrayNotHasKey( 'level', $blocks[0]['attrs'] );
        $this->assertSame( "\n<h4 class=\"wp-block-heading\">Skip</h4>\n", $blocks[2]['innerHTML'] );
        $this->assertSame( 4, $blocks[2]['attrs']['level'] );
        $this->assertSame(
            array(
                'applied' => 2,
                'skipped' => 1,
            ),
            $counts
        );
    }

    /**
     * Classic headings can be re-levelled, and a level on a paragraph is skipped.
     *
     * @return void
     */
    public function test_classic_replace_text_sets_heading_level(): void {
        $document = new ClassicDocument( "<h1 class=\"x\">Old <em>title</em></h1>\n<p>Body</p>" );
        $counts   = ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'level' => 2,
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'text'  => 'New body',
                    'level' => 3,
                ),
            ),
            $this->resolver()
        );

        $this->assertSame( "<h2 class=\"x\">Old <em>title</em></h2>\n<p>Body</p>", $document->to_content() );
        $this->assertSame( 1, $counts['skipped'] );
    }

    /**
     * On one block, text is replaced before a link is added, whatever order the edits arrive in.
     *
     * @return void
     */
    public function test_add_link_before_replace_text_keeps_the_link(): void {
        $document = new ClassicDocument( '<p>Old text.</p>' );
        $counts   = ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'      => 'add_link',
                    'index'   => 0,
                    'phrase'  => 'divorce mediation',
                    'post_id' => 7,
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'text'  => 'All about divorce mediation.',
                ),
            ),
            $this->resolver()
        );

        $this->assertSame( '<p>All about <a href="https://example.test/divorce-mediation/">divorce mediation</a>.</p>', $document->to_content() );
        $this->assertSame( 2, $counts['applied'] );
    }

    /**
     * New text is refused for a block holding a link or image; a heading level change still applies.
     *
     * @return void
     */
    public function test_replace_text_keeps_existing_links_and_images(): void {
        $html     = "<p>See <a href=\"/x\">this</a>.</p>\n<h1>Big <img src=\"i.png\"></h1>\n<p><code>divorce mediation</code> divorce mediation</p>";
        $document = new ClassicDocument( $html );
        $counts   = ( new EditApplier() )->apply(
            $document,
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 0,
                    'text'  => 'Linkless rewrite',
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'text'  => 'Would drop the image',
                    'level' => 2,
                ),
                array(
                    'op'      => 'add_link',
                    'index'   => 2,
                    'phrase'  => 'divorce mediation',
                    'post_id' => 7,
                ),
            ),
            $this->resolver()
        );

        $this->assertSame(
            "<p>See <a href=\"/x\">this</a>.</p>\n<h2>Big <img src=\"i.png\"></h2>\n<p><code>divorce mediation</code> <a href=\"https://example.test/divorce-mediation/\">divorce mediation</a></p>",
            $document->to_content()
        );
        $this->assertSame(
            array(
                'applied' => 2,
                'skipped' => 1,
            ),
            $counts
        );
    }

    /**
     * Blocks holding inline formatting or line breaks keep their markup.
     *
     * @return array<string, array{0: string}> Paragraph HTML per case.
     */
    public static function inline_markup_paragraphs(): array {
        return array(
            'strong' => array( '<p><strong>Warning:</strong> never mix bleach and ammonia.</p>' ),
            'b'      => array( '<p><b>Note</b> this.</p>' ),
            'em'     => array( '<p>Read <em>carefully</em>.</p>' ),
            'i'      => array( '<p>The <i>de facto</i> rule.</p>' ),
            'code'   => array( '<p>Run <code>wp cache flush</code>.</p>' ),
            'br'     => array( '<p>Line one.<br>Line two.</p>' ),
            'sup'    => array( '<p>E = mc<sup>2</sup>.</p>' ),
            'sub'    => array( '<p>H<sub>2</sub>O.</p>' ),
            'mark'   => array( '<p>A <mark>key</mark> point.</p>' ),
            'span'   => array( '<p>A <span class="has-red-color">red</span> word.</p>' ),
            'u'      => array( '<p>An <u>underlined</u> word.</p>' ),
            's'      => array( '<p>Was <s>10</s> now 8.</p>' ),
            'del'    => array( '<p>Was <del>10</del> now 8.</p>' ),
            'ins'    => array( '<p>Now <ins>8</ins>.</p>' ),
            'kbd'    => array( '<p>Press <kbd>Ctrl</kbd>.</p>' ),
            'abbr'   => array( '<p>The <abbr title="Search engine optimization">SEO</abbr> plan.</p>' ),
            'small'  => array( '<p>Terms <small>apply</small>.</p>' ),
            'q'      => array( '<p>She said <q>yes</q>.</p>' ),
        );
    }

    /**
     * The replace_text op leaves a block-editor paragraph with inline markup untouched.
     *
     * @dataProvider inline_markup_paragraphs
     *
     * @param string $html Paragraph HTML.
     *
     * @return void
     */
    public function test_gutenberg_replace_text_refuses_inline_markup( string $html ): void {
        $document = new GutenbergDocument( array( BlockFixtures::block( 'core/paragraph', "\n" . $html . "\n" ) ) );
        $counts   = ( new EditApplier() )->apply( $document, array( $this->rewrite( 0 ) ), $this->resolver() );

        $this->assertSame( "\n" . $html . "\n", $document->to_blocks()[0]['innerHTML'] );
        $this->assertSame( 1, $counts['skipped'] );
    }

    /**
     * The replace_text op leaves a classic paragraph with inline markup untouched.
     *
     * @dataProvider inline_markup_paragraphs
     *
     * @param string $html Paragraph HTML.
     *
     * @return void
     */
    public function test_classic_replace_text_refuses_inline_markup( string $html ): void {
        $document = new ClassicDocument( $html );
        $counts   = ( new EditApplier() )->apply( $document, array( $this->rewrite( 0 ) ), $this->resolver() );

        $this->assertSame( $html, $document->to_content() );
        $this->assertSame( 1, $counts['skipped'] );
    }

    /**
     * Plain paragraphs and flat lists are still rewritten; formatted list items and nested lists are not.
     *
     * @return void
     */
    public function test_replace_text_on_plain_formatted_and_nested_blocks(): void {
        $gutenberg = new GutenbergDocument(
            array(
                BlockFixtures::block( 'core/paragraph', '<p>Plain text.</p>' ),
                BlockFixtures::list_block( array( 'One', 'Two' ) ),
                BlockFixtures::list_block( array( 'One', 'Two <em>items</em>' ) ),
                BlockFixtures::nested_list_block(),
            )
        );
        $original  = $gutenberg->to_blocks();
        $edits     = array( $this->rewrite( 0 ), $this->rewrite( 1 ), $this->rewrite( 2 ), $this->rewrite( 3 ) );
        $counts    = ( new EditApplier() )->apply( $gutenberg, $edits, $this->resolver() );
        $blocks    = $gutenberg->to_blocks();

        $this->assertSame( '<p>Rewritten text</p>', $blocks[0]['innerHTML'] );
        $this->assertSame( '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Rewritten text</li><!-- /wp:list-item --></ul><!-- /wp:list -->', BlockFixtures::serialize( array( $blocks[1] ) ) );
        $this->assertSame( array_slice( $original, 2 ), array_slice( $blocks, 2 ) );
        $this->assertSame(
            array(
                'applied' => 2,
                'skipped' => 2,
            ),
            $counts
        );

        $classic = new ClassicDocument( "<p>Plain text.</p>\n<ul><li>One</li><li>Two</li></ul>\n<ul><li>Fruit<ul><li>Apple</li></ul></li><li>Veg</li></ul>" );
        $counts  = ( new EditApplier() )->apply( $classic, array( $this->rewrite( 0 ), $this->rewrite( 1 ), $this->rewrite( 2 ) ), $this->resolver() );

        $this->assertSame( "<p>Rewritten text</p>\n<ul><li>Rewritten text</li></ul>\n<ul><li>Fruit<ul><li>Apple</li></ul></li><li>Veg</li></ul>", $classic->to_content() );
        $this->assertSame(
            array(
                'applied' => 2,
                'skipped' => 1,
            ),
            $counts
        );
    }

    /**
     * A replace_text edit with plain text.
     *
     * @param int $index Block index.
     *
     * @return array<string, mixed> Edit.
     */
    private function rewrite( int $index ): array {
        return array(
            'op'    => 'replace_text',
            'index' => $index,
            'text'  => 'Rewritten text',
        );
    }
}
