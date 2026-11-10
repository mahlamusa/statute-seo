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
                    'index' => 0,
                    'type'  => 'paragraph',
                    'text'  => 'First para about divorce mediation.',
                ),
                array(
                    'index' => 1,
                    'type'  => 'heading',
                    'level' => 2,
                    'text'  => 'Default level',
                ),
                array(
                    'index' => 2,
                    'type'  => 'image',
                    'src'   => 'https://example.test/a.jpg',
                    'alt'   => '',
                ),
                array(
                    'index' => 3,
                    'type'  => 'list',
                    'text'  => "One\nTwo items",
                ),
                array(
                    'index' => 4,
                    'type'  => 'heading',
                    'level' => 3,
                    'text'  => 'Third',
                ),
                array(
                    'index' => 5,
                    'type'  => 'other',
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
                    'index' => 0,
                    'type'  => 'paragraph',
                    'text'  => 'Héllo & world',
                ),
                array(
                    'index' => 1,
                    'type'  => 'heading',
                    'level' => 1,
                    'text'  => 'Title',
                ),
                array(
                    'index' => 2,
                    'type'  => 'image',
                    'src'   => 'b.jpg',
                    'alt'   => 'Old',
                ),
                array(
                    'index' => 3,
                    'type'  => 'image',
                    'src'   => 'c.jpg',
                    'alt'   => '',
                ),
                array(
                    'index' => 4,
                    'type'  => 'image',
                    'src'   => 'd.jpg',
                    'alt'   => 'D',
                ),
                array(
                    'index' => 5,
                    'type'  => 'other',
                ),
                array(
                    'index' => 6,
                    'type'  => 'list',
                    'text'  => "X\nY",
                ),
                array(
                    'index' => 7,
                    'type'  => 'other',
                ),
            ),
            ( new ClassicBlockReader() )->read( $html )
        );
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
