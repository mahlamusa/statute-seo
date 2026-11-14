<?php
/**
 * Tests for LinkableText.
 *
 * @package StatuteSeo\Tests\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\InternalLinks;

use PHPUnit\Framework\TestCase;
use StatuteSeo\InternalLinks\LinkableText;

/**
 * Covers the quote shown with a link suggestion.
 *
 * @covers \StatuteSeo\InternalLinks\LinkableText
 */
class LinkableTextTest extends TestCase {

    /**
     * The quote is the sentence or list line holding the anchor, in any casing.
     *
     * @return void
     */
    public function test_quotes_the_sentence_holding_the_anchor(): void {
        $texts = array( 'First point. We offer Divorce Mediation here! Last one.', "One line\nMediation steps line" );
        $text  = new LinkableText();

        $this->assertSame( 'We offer Divorce Mediation here!', $text->quote( $texts, 'divorce mediation' ) );
        $this->assertSame( 'Mediation steps line', $text->quote( array( $texts[1] ), 'steps' ) );
        $this->assertNull( $text->quote( $texts, 'custody' ) );
    }

    /**
     * A long sentence is cut around the anchor, so the anchor stays in the quote.
     *
     * @return void
     */
    public function test_long_sentence_keeps_the_anchor(): void {
        $sentence = str_repeat( 'word ', 100 ) . 'divorce mediation ' . str_repeat( 'more ', 20 ) . 'end.';

        $quote = ( new LinkableText() )->quote( array( $sentence ), 'divorce mediation' );

        $this->assertStringStartsWith( '…', $quote );
        $this->assertStringContainsString( 'divorce mediation', $quote );
        $this->assertLessThanOrEqual( 301, mb_strlen( $quote ) );
    }
}
