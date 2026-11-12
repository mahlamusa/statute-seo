<?php
/**
 * Tests for the Gutenberg and classic block readers.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\Blocks\ClassicBlockReader;
use StatuteSeo\Optimize\Blocks\GutenbergBlockReader;

/**
 * Covers block serialization for the optimize request.
 *
 * @covers \StatuteSeo\Optimize\Blocks\GutenbergBlockReader
 * @covers \StatuteSeo\Optimize\Blocks\ClassicBlockReader
 * @covers \StatuteSeo\Optimize\Blocks\HtmlFragment
 */
class BlockReadersTest extends TestCase {

    /**
     * Gutenberg blocks are indexed without whitespace gaps and typed per contract.
     *
     * @return void
     */
    public function test_gutenberg_blocks_are_described(): void {
        $result = ( new GutenbergBlockReader() )->read( BlockFixtures::gutenberg_post() );

        $this->assertSame(
            array(
                array(
                    'index'      => 0,
                    'type'       => 'paragraph',
                    'text'       => 'First para about divorce mediation.',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 1,
                    'type'       => 'heading',
                    'level'      => 2,
                    'text'       => 'Default level',
                    'rewritable' => true,
                ),
                array(
                    'index'      => 2,
                    'type'       => 'image',
                    'src'        => 'https://example.test/a.jpg',
                    'alt'        => '',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 3,
                    'type'       => 'list',
                    'text'       => "One\nTwo items",
                    'rewritable' => false,
                ),
                array(
                    'index'      => 4,
                    'type'       => 'heading',
                    'level'      => 3,
                    'text'       => 'Third',
                    'rewritable' => true,
                ),
                array(
                    'index'      => 5,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
            ),
            $result['blocks']
        );
        $this->assertSame( array( 0, 2, 4, 6, 8, 10 ), $result['positions'] );
    }

    /**
     * A legacy list without inner blocks still yields its items.
     *
     * @return void
     */
    public function test_gutenberg_legacy_list(): void {
        $parsed = array( BlockFixtures::block( 'core/list', '<ol><li>A</li><li>B</li></ol>' ) );
        $blocks = ( new GutenbergBlockReader() )->read( $parsed )['blocks'];
        $this->assertSame( "A\nB", $blocks[0]['text'] );
    }

    /**
     * Classic content top-level elements map to contract types.
     *
     * @return void
     */
    public function test_classic_blocks_are_described(): void {
        $html = "<p>Héllo &amp; <b>world</b></p>\n<h1>Title</h1>\n<p><img src=\"b.jpg\" alt=\"Old\"></p>\n"
            . "<figure><img src=\"c.jpg\"><figcaption>Cap</figcaption></figure>\n<img src=\"d.jpg\" alt=\"D\">\n"
            . "<!--more-->\n<ol><li>X</li><li>Y</li></ol>\n<table><tr><td>T</td></tr></table>";

        $this->assertSame(
            array(
                array(
                    'index'      => 0,
                    'type'       => 'paragraph',
                    'text'       => 'Héllo & world',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 1,
                    'type'       => 'heading',
                    'level'      => 1,
                    'text'       => 'Title',
                    'rewritable' => true,
                ),
                array(
                    'index'      => 2,
                    'type'       => 'image',
                    'src'        => 'b.jpg',
                    'alt'        => 'Old',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 3,
                    'type'       => 'image',
                    'src'        => 'c.jpg',
                    'alt'        => '',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 4,
                    'type'       => 'image',
                    'src'        => 'd.jpg',
                    'alt'        => 'D',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 5,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 6,
                    'type'       => 'list',
                    'text'       => "X\nY",
                    'rewritable' => true,
                ),
                array(
                    'index'      => 7,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
            ),
            ( new ClassicBlockReader() )->read( $html )
        );
    }

    /**
     * Gutenberg paragraphs, headings and lists that hold a shortcode are `other`; the rest keep their type.
     *
     * @return void
     */
    public function test_gutenberg_blocks_with_a_shortcode_are_other(): void {
        $parsed = array(
            BlockFixtures::block( 'core/paragraph', '<p>Book a call: [contact-form-7 id="42" title="Pricing guide form"]</p>' ),
            BlockFixtures::block( 'core/heading', '<h2 class="wp-block-heading">Prices [year]</h2>', array( 'level' => 2 ) ),
            BlockFixtures::list_block( array( 'One', 'Two [gallery ids="1,2"]' ) ),
            BlockFixtures::block( 'core/paragraph', '<p>Plain text.</p>' ),
        );

        $this->assertSame(
            array(
                array(
                    'index'      => 0,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 1,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 2,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 3,
                    'type'       => 'paragraph',
                    'text'       => 'Plain text.',
                    'rewritable' => true,
                ),
            ),
            ( new GutenbergBlockReader() )->read( $parsed )['blocks']
        );
    }

    /**
     * Square brackets that cannot be a shortcode tag do not change the block type.
     *
     * @return void
     */
    public function test_gutenberg_brackets_without_a_shortcode_keep_their_type(): void {
        $parsed = array( BlockFixtures::block( 'core/paragraph', '<p>See note [1] and [ citation ].</p>' ) );

        $this->assertSame(
            array(
                array(
                    'index'      => 0,
                    'type'       => 'paragraph',
                    'text'       => 'See note [1] and [ citation ].',
                    'rewritable' => true,
                ),
            ),
            ( new GutenbergBlockReader() )->read( $parsed )['blocks']
        );
    }

    /**
     * Classic headings, paragraphs and lists that hold a shortcode are `other`.
     *
     * @return void
     */
    public function test_classic_blocks_with_a_shortcode_are_other(): void {
        $html = "<h2>Prices [year]</h2>\n<p>Book a call: [contact-form-7 id=\"42\"]</p>\n<ul><li>[gallery]</li></ul>\n<h3>Plain</h3>";

        $this->assertSame(
            array(
                array(
                    'index'      => 0,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 1,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 2,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 3,
                    'type'       => 'heading',
                    'level'      => 3,
                    'text'       => 'Plain',
                    'rewritable' => true,
                ),
            ),
            ( new ClassicBlockReader() )->read( $html )
        );
    }

    /**
     * Nested lists are `other` in the block editor (nested core/list or legacy markup); a flat list stays a list.
     *
     * @return void
     */
    public function test_gutenberg_nested_lists_are_other(): void {
        $parsed = array(
            BlockFixtures::nested_list_block(),
            BlockFixtures::block( 'core/list', '<ul><li>Fruit<ol><li>Apple</li></ol></li><li>Veg</li></ul>' ),
            BlockFixtures::list_block( array( 'Fruit', 'Veg' ) ),
        );

        $this->assertSame(
            array(
                array(
                    'index'      => 0,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 1,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 2,
                    'type'       => 'list',
                    'text'       => "Fruit\nVeg",
                    'rewritable' => true,
                ),
            ),
            ( new GutenbergBlockReader() )->read( $parsed )['blocks']
        );
    }

    /**
     * A classic list holding a nested list is `other`; a flat list stays a list.
     *
     * @return void
     */
    public function test_classic_nested_list_is_other(): void {
        $html = "<ul><li>Fruit<ul><li>Apple</li><li>Banana</li></ul></li><li>Veg</li></ul>\n<ol><li>One</li><li>Two</li></ol>";

        $this->assertSame(
            array(
                array(
                    'index'      => 0,
                    'type'       => 'other',
                    'rewritable' => false,
                ),
                array(
                    'index'      => 1,
                    'type'       => 'list',
                    'text'       => "One\nTwo",
                    'rewritable' => true,
                ),
            ),
            ( new ClassicBlockReader() )->read( $html )
        );
    }

    /**
     * Words either side of a line break stay separated in the text sent to the AI.
     *
     * @return void
     */
    public function test_line_breaks_keep_words_apart(): void {
        $paragraph = '<p><strong>Warning:</strong> never mix <code>bleach</code> and ammonia.<br>Call 555 0100.</p>';
        $gutenberg = ( new GutenbergBlockReader() )->read(
            array(
                BlockFixtures::block( 'core/paragraph', "\n" . $paragraph . "\n" ),
                BlockFixtures::list_block( array( 'First line<br/>second line' ) ),
            )
        )['blocks'];
        $classic   = ( new ClassicBlockReader() )->read( $paragraph );

        $this->assertSame( 'Warning: never mix bleach and ammonia. Call 555 0100.', $gutenberg[0]['text'] );
        $this->assertSame( 'First line second line', $gutenberg[1]['text'] );
        $this->assertSame( 'Warning: never mix bleach and ammonia. Call 555 0100.', $classic[0]['text'] );
    }

    /**
     * The rewritable flag matches what replace_text will accept, in both editors.
     *
     * @return void
     */
    public function test_rewritable_flag_follows_inline_markup(): void {
        $gutenberg = ( new GutenbergBlockReader() )->read(
            array(
                BlockFixtures::block( 'core/paragraph', '<p>Plain text.</p>' ),
                BlockFixtures::block( 'core/paragraph', '<p>Press <kbd>Ctrl</kbd> now.</p>' ),
                BlockFixtures::block( 'core/heading', '<h2 class="wp-block-heading">Old <em>title</em></h2>' ),
                BlockFixtures::list_block( array( 'One', 'Two' ) ),
                BlockFixtures::list_block( array( 'One', 'Line<br>two' ) ),
            )
        )['blocks'];
        $classic   = ( new ClassicBlockReader() )->read( "<p>Plain text.</p>\n<p>Was <del>10</del> now 8.</p>\n<ul><li>One</li></ul>\n<figure><img src=\"a.jpg\"></figure>" );

        $this->assertSame( array( true, false, false, true, false ), array_column( $gutenberg, 'rewritable' ) );
        $this->assertSame( array( true, false, true, false ), array_column( $classic, 'rewritable' ) );
    }

    /**
     * Empty classic content has no blocks.
     *
     * @return void
     */
    public function test_classic_empty_content(): void {
        $this->assertSame( array(), ( new ClassicBlockReader() )->read( "  \n " ) );
    }
}
