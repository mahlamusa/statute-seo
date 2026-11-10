<?php
/**
 * Byte-preservation tests for classic content optimize edits.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\Blocks\ClassicBlockReader;
use StatuteSeo\Optimize\Blocks\ClassicDocument;
use StatuteSeo\Optimize\Blocks\ClassicSegmenter;
use StatuteSeo\Optimize\EditApplier;

/**
 * Covers that classic posts keep every byte the edits do not touch.
 *
 * @covers \StatuteSeo\Optimize\Blocks\ClassicSegmenter
 * @covers \StatuteSeo\Optimize\Blocks\ClassicDocument
 * @covers \StatuteSeo\Optimize\Blocks\ClassicBlockReader
 * @covers \StatuteSeo\Optimize\Blocks\HtmlEditor
 */
class ClassicPreservationTest extends TestCase {

    /**
     * Classic post with shortcode-in-href, unicode URL, inline SVG and no p tags.
     *
     * @var string
     */
    private const POST = "Intro about divorce mediation with a <a href=\"[site_url]/fees\">fee list</a>.\n\n"
        . "<h1 class=\"big\">Old title</h1>\n"
        . "<p>See <a href=\"https://example.test/café/über\">the café page</a> for more.</p>\n\n"
        . "<svg viewBox=\"0 0 10 10\"><path d=\"M0 0h10\"/></svg>\n\n"
        . "<img class=\"alignnone wp-image-12\" src=\"https://example.test/a.jpg\" alt=\"\" width=\"300\" height=\"200\" />\n\n"
        . "Second paragraph line one\nline two.\n\n"
        . "[gallery ids=\"1,2\"]\n\n"
        . "<ul>\n<li>One</li>\n<li>Two</li>\n</ul>";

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
     * Apply edits to the sample post.
     *
     * @param array<int, mixed> $edits Edits.
     *
     * @return array{0: string, 1: array{applied: int, skipped: int}} Content and counts.
     */
    private function apply( array $edits ): array {
        $document = new ClassicDocument( self::POST );
        $counts   = ( new EditApplier() )->apply(
            $document,
            $edits,
            static function ( int $id ): ?string {
                return 7 === $id ? 'https://example.test/divorce-mediation/' : null;
            }
        );
        return array( $document->to_content(), $counts );
    }

    /**
     * Segments are typed from the content as stored.
     *
     * @return void
     */
    public function test_reads_stored_content(): void {
        $types = array_column( ( new ClassicBlockReader() )->read( self::POST ), 'type' );
        $this->assertSame( array( 'paragraph', 'heading', 'paragraph', 'other', 'image', 'paragraph', 'other', 'list' ), $types );
    }

    /**
     * A document with no edits writes the post back byte for byte.
     *
     * @return void
     */
    public function test_no_edits_round_trip(): void {
        list( $content ) = $this->apply( array() );
        $this->assertSame( self::POST, $content );
        $this->assertSame( self::POST, ( new ClassicDocument( self::POST ) )->to_content() );
    }

    /**
     * Editing some blocks leaves shortcodes in href, unicode URLs, SVG and line breaks untouched.
     *
     * @return void
     */
    public function test_edits_only_change_their_own_bytes(): void {
        list( $content, $counts ) = $this->apply(
            array(
                array(
                    'op'    => 'replace_text',
                    'index' => 1,
                    'text'  => 'New & better',
                    'level' => 2,
                ),
                array(
                    'op'    => 'set_alt',
                    'index' => 4,
                    'alt'   => 'Family lawyer',
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 5,
                    'text'  => 'Rewritten <b>second</b> paragraph.',
                ),
                array(
                    'op'    => 'insert_after',
                    'index' => 5,
                    'block' => array(
                        'type' => 'paragraph',
                        'text' => 'Added',
                    ),
                ),
                array(
                    'op'    => 'replace_text',
                    'index' => 6,
                    'text'  => 'Shortcodes are not text',
                ),
            )
        );

        $expected = str_replace(
            array(
                '<h1 class="big">Old title</h1>',
                '<img class="alignnone wp-image-12" src="https://example.test/a.jpg" alt="" width="300" height="200" />',
                "Second paragraph line one\nline two.",
            ),
            array(
                '<h2 class="big">New &amp; better</h2>',
                '<img class="alignnone wp-image-12" src="https://example.test/a.jpg" alt="Family lawyer" width="300" height="200" />',
                "Rewritten second paragraph.\n\n<p>Added</p>",
            ),
            self::POST
        );
        $this->assertSame( $expected, $content );
        $this->assertSame( 1, $counts['skipped'] );
    }

    /**
     * Links are added in place without touching the rest of the paragraph.
     *
     * @return void
     */
    public function test_add_link_keeps_shortcode_href(): void {
        list( $content ) = $this->apply(
            array(
                array(
                    'op'      => 'add_link',
                    'index'   => 0,
                    'phrase'  => 'Divorce Mediation',
                    'post_id' => 7,
                ),
            )
        );

        $this->assertStringStartsWith(
            'Intro about <a href="https://example.test/divorce-mediation/">divorce mediation</a> with a <a href="[site_url]/fees">fee list</a>.',
            $content
        );
    }

    /**
     * Unclosed and nested block elements still segment sensibly.
     *
     * @return void
     */
    public function test_segmenter_nesting(): void {
        $content  = "<div><div>a</div>b</div>\n\ntext\n\n<p>open";
        $segments = ( new ClassicSegmenter() )->segments( $content );
        $this->assertSame( array( 'element', 'text', 'element' ), array_column( $segments, 'kind' ) );
        $this->assertSame( '<div><div>a</div>b</div>', substr( $content, $segments[0]['start'], $segments[0]['length'] ) );
        $this->assertSame( '<p>open', substr( $content, $segments[2]['start'], $segments[2]['length'] ) );
    }
}
