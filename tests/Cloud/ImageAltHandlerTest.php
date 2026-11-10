<?php
/**
 * Tests for the image alt text webhook handler.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\ImageAltHandler;

/**
 * ImageAltHandler test suite.
 *
 * @covers \StatuteSeo\Cloud\Jobs\ImageAltHandler
 */
class ImageAltHandlerTest extends TestCase {

    /**
     * Stored alt text.
     *
     * @var string
     */
    private string $alt = '';

    /**
     * Set up Brain\Monkey and the WordPress stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->alt = '';

        Functions\when( 'sanitize_text_field' )->alias(
            function ( $value ) {
                return trim( strip_tags( (string) $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stand-in for sanitize_text_field().
            }
        );
        Functions\when( 'get_post_type' )->justReturn( 'attachment' );
        Functions\when( 'get_post_meta' )->alias(
            function () {
                return $this->alt;
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->alt = $value;
                return true;
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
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
     * Alt text is saved, plain and at most 125 characters, when the image has none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saves_alt_when_missing(): void {
        $alt = '<b>Red</b> ' . str_repeat( 'a', 200 );

        $this->assertTrue(
            ImageAltHandler::handle(
                12,
                array(
                    'attachment_id' => 12,
                    'alt_text'      => $alt,
                ),
                array()
            )
        );
        $this->assertSame( 125, mb_strlen( $this->alt ) );
        $this->assertStringStartsWith( 'Red a', $this->alt );
    }

    /**
     * Alt text someone added while the job ran is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keeps_alt_written_meanwhile(): void {
        $this->alt = 'Written by hand';

        $this->assertTrue(
            ImageAltHandler::handle(
                12,
                array(
                    'attachment_id' => 12,
                    'alt_text'      => 'AI text',
                ),
                array()
            )
        );
        $this->assertSame( 'Written by hand', $this->alt );
    }

    /**
     * A result for another image, or with no text, is refused.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refuses_mismatched_or_empty_results(): void {
        $this->assertFalse(
            ImageAltHandler::handle(
                12,
                array(
                    'attachment_id' => 13,
                    'alt_text'      => 'AI text',
                ),
                array()
            )
        );
        $this->assertFalse(
            ImageAltHandler::handle(
                12,
                array(
                    'attachment_id' => 12,
                    'alt_text'      => '  ',
                ),
                array()
            )
        );
        $this->assertSame( '', $this->alt );
    }
}
