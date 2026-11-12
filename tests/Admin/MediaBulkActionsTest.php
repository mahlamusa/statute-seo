<?php
/**
 * Tests for the Media Library AI alt text bulk action.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\MediaBulkActions;

/**
 * MediaBulkActions test suite.
 *
 * @covers \StatuteSeo\Admin\MediaBulkActions
 */
class MediaBulkActionsTest extends TestCase {

    /**
     * Stored notice.
     *
     * @var mixed
     */
    private $notice = false;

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
        $this->notice = false;

        Functions\when( '__' )->returnArg();
        Functions\when( '_n' )->alias(
            function ( $single, $plural, $count ) {
                return 1 === $count ? $single : $plural;
            }
        );
        Functions\when( '_n_noop' )->alias(
            function ( $single, $plural ) {
                return array(
                    'singular' => $single,
                    'plural'   => $plural,
                );
            }
        );
        Functions\when( 'translate_nooped_plural' )->alias(
            function ( $noop, $count ) {
                return 1 === $count ? $noop['singular'] : $noop['plural'];
            }
        );
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value ) {
                $this->notice = $value;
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
     * The action shows only for users who can edit media.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_action_for_media_editors(): void {
        Functions\when( 'current_user_can' )->justReturn( true );
        $this->assertArrayHasKey( MediaBulkActions::ACTION, ( new MediaBulkActions() )->add_bulk_action( array() ) );

        Functions\when( 'current_user_can' )->justReturn( false );
        $this->assertSame( array(), ( new MediaBulkActions() )->add_bulk_action( array() ) );
    }

    /**
     * Other bulk actions pass through; a user without media rights gets an error notice.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_handle_checks_action_and_capability(): void {
        Functions\when( 'current_user_can' )->justReturn( false );
        $actions = new MediaBulkActions();

        $this->assertSame( 'url', $actions->handle_bulk_action( 'url', 'delete', array( 1 ) ) );
        $this->assertFalse( $this->notice );

        $this->assertSame( 'url', $actions->handle_bulk_action( 'url', MediaBulkActions::ACTION, array( 1 ) ) );
        $this->assertSame( 'error', $this->notice['type'] );
    }

    /**
     * The summary lists each outcome that happened.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_summary(): void {
        $summary = MediaBulkActions::summary(
            array(
                'queued'      => 2,
                'has_alt'     => 1,
                'in_progress' => 2,
                'unsupported' => 0,
                'over_limit'  => 3,
                'failed'      => 0,
                'out_of_time' => 4,
            )
        );

        $this->assertStringContainsString( '2 images queued for AI alt text.', $summary );
        $this->assertStringContainsString( '1 image already had alt text and was skipped.', $summary );
        $this->assertStringContainsString( '2 images skipped: their AI alt text is already being written.', $summary );
        $this->assertStringContainsString( '3 images not sent: one run handles up to 50 images.', $summary );
        $this->assertStringContainsString( '4 images not sent: the run ran out of time. Select them again to send them.', $summary );
        $this->assertStringNotContainsString( 'supported', $summary );
        $this->assertSame( '', MediaBulkActions::summary( array() ) );
    }
}
