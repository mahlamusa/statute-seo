<?php
/**
 * Tests for ContentEditor.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\Blocks\ContentEditor;

/**
 * Covers the guard against block content that would not round-trip.
 *
 * @covers \StatuteSeo\Optimize\Blocks\ContentEditor
 */
class ContentEditorTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'has_blocks' )->justReturn( true );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'parse_blocks' )->justReturn( array( BlockFixtures::block( 'core/paragraph', '<p>Old</p>' ) ) );
        Functions\when( 'serialize_blocks' )->alias( array( BlockFixtures::class, 'serialize' ) );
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
     * Edits.
     *
     * @return array<int, array<string, mixed>> One replace_text edit.
     */
    private function edits(): array {
        return array(
            array(
                'op'    => 'replace_text',
                'index' => 0,
                'text'  => 'New',
            ),
        );
    }

    /**
     * Content that round-trips is edited.
     *
     * @return void
     */
    public function test_edits_round_tripping_content(): void {
        $result = ( new ContentEditor() )->apply( '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->', $this->edits(), '__return_null' );
        $this->assertSame( '<!-- wp:paragraph --><p>New</p><!-- /wp:paragraph -->', $result['content'] );
        $this->assertSame( 1, $result['applied'] );
    }

    /**
     * Content that serialize_blocks() would rewrite is left alone.
     *
     * @return void
     */
    public function test_skips_content_that_does_not_round_trip(): void {
        $original = "<!-- wp:paragraph {\"a\":\"<b>\"} -->\n<p>Old</p>\n<!-- /wp:paragraph -->";
        $result   = ( new ContentEditor() )->apply( $original, $this->edits(), '__return_null' );
        $this->assertSame( $original, $result['content'] );
        $this->assertSame(
            array( 0, 1 ),
            array( $result['applied'], $result['skipped'] )
        );
    }
}
