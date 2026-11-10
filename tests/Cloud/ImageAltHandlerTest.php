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
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Cloud\Jobs\ImageAltHandler
 */
class ImageAltHandlerTest extends TestCase {

    /**
     * Stored alt text.
     *
     * @since 1.0.0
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
        Functions\when( 'wp_attachment_is_image' )->justReturn( true );
        Functions\when( 'wp_slash' )->alias( 'addslashes' );
        Functions\when( 'user_can' )->alias(
            function ( $user_id ) {
                return 5 === $user_id;
            }
        );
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
                array( 'user_id' => 5 )
            )
        );
        $this->assertSame( 125, mb_strlen( $this->alt ) );
        $this->assertStringStartsWith( 'Red a', $this->alt );
    }

    /**
     * Filling the alt text into posts is queued as a background job, not done inside the webhook.
     *
     * No database or post functions are stubbed, so scanning posts here would fail.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queues_content_update_instead_of_scanning_posts(): void {
        $queued = array();
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            function ( $hook, $args, $group ) use ( &$queued ) {
                $queued[] = array( $hook, $args, $group );
                return 1;
            }
        );

        $this->assertTrue(
            ImageAltHandler::handle(
                12,
                array(
                    'attachment_id' => 12,
                    'alt_text'      => 'Red shoes',
                ),
                array(
                    'user_id'        => 5,
                    'update_content' => true,
                )
            )
        );
        $this->assertSame( 'Red shoes', $this->alt );
        $this->assertSame( array( array( 'statute_seo_image_alt_fill_content', array( 12, 5 ), 'statute-seo-ai' ) ), $queued );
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
                array( 'user_id' => 5 )
            )
        );
        $this->assertSame( 'Written by hand', $this->alt );
    }

    /**
     * Alt text is not saved when the user who started the run may no longer edit the image.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refuses_user_who_may_not_edit(): void {
        $this->assertFalse(
            ImageAltHandler::handle(
                12,
                array(
                    'attachment_id' => 12,
                    'alt_text'      => 'AI text',
                ),
                array( 'user_id' => 6 )
            )
        );
        $this->assertSame( '', $this->alt );
    }

    /**
     * A backslash in the alt text survives the meta API unslashing it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_slashes_alt_for_the_meta_api(): void {
        ImageAltHandler::handle(
            12,
            array(
                'attachment_id' => 12,
                'alt_text'      => 'Path C:\\photos',
            ),
            array( 'user_id' => 5 )
        );
        $this->assertSame( 'Path C:\\\\photos', $this->alt );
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
                array( 'user_id' => 5 )
            )
        );
        $this->assertFalse(
            ImageAltHandler::handle(
                12,
                array(
                    'attachment_id' => 12,
                    'alt_text'      => '  ',
                ),
                array( 'user_id' => 5 )
            )
        );
        $this->assertSame( '', $this->alt );
    }
}
