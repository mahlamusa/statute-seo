<?php
/**
 * Tests for OptimizePreview.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\OptimizePreview;
use WP_Post;

/**
 * Covers the featured image, batch limit and audit parts of the scope preview.
 *
 * @covers \StatuteSeo\Optimize\OptimizePreview
 */
class OptimizePreviewTest extends TestCase {

    /**
     * Set up Brain\Monkey: every post is editable.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                $post     = new WP_Post();
                $post->ID = (int) $id;
                return $post;
            }
        );
        Functions\when( 'current_user_can' )->justReturn( true );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Only posts whose type supports a featured image, that have none and that
     * have a media library image in their content are listed.
     *
     * @return void
     */
    public function test_missing_featured_image(): void {
        Functions\when( 'get_post_field' )->alias(
            static function ( $field, $id ) {
                return 4 === $id ? '<p>No image.</p>' : '<img class="wp-image-9" src="a.jpg" alt="">';
            }
        );
        Functions\when( 'wp_attachment_is_image' )->justReturn( true );
        Functions\when( 'has_post_thumbnail' )->alias(
            static function ( $id ) {
                return 1 === $id;
            }
        );
        Functions\when( 'get_post_type' )->alias(
            static function ( $id ) {
                return 3 === $id ? 'no-thumbs' : 'post';
            }
        );
        Functions\when( 'post_type_supports' )->alias(
            static function ( $type ) {
                return 'post' === $type;
            }
        );

        $this->assertSame( array( 2 ), ( new OptimizePreview() )->missing_featured_image( array( 1, 2, 3, 4 ) ) );
    }

    /**
     * More unique posts than one batch takes are flagged.
     *
     * @return void
     */
    public function test_is_limited(): void {
        $this->assertFalse( OptimizePreview::is_limited( range( 1, OptimizePreview::MAX_POSTS ) ) );
        $this->assertFalse( OptimizePreview::is_limited( array_merge( range( 1, OptimizePreview::MAX_POSTS ), array( 1 ) ) ) );
        $this->assertTrue( OptimizePreview::is_limited( range( 1, OptimizePreview::MAX_POSTS + 1 ) ) );
    }

    /**
     * A bulk preview of 50 posts without a stored audit makes no HTTP request
     * and no database query, counts nothing, reports every post as not
     * audited and queues a background audit for each.
     *
     * @return void
     */
    public function test_bulk_preview_never_audits_inline(): void {
        $queued = array();
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            static function ( $hook, $args ) use ( &$queued ) {
                $queued[] = array( $hook, $args );
                return 1;
            }
        );
        foreach ( array( 'wp_remote_get', 'wp_remote_head', 'wp_remote_request', 'wp_safe_remote_get', 'wp_safe_remote_head', 'get_post_field' ) as $function ) {
            Functions\expect( $function )->never();
        }
        $GLOBALS['wpdb'] = Mockery::mock( 'wpdb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Any database query fails the test.

        $counts = ( new OptimizePreview() )->counts( range( 1, 50 ), true );

        $this->assertSame( array(), $counts['posts'] );
        $this->assertSame( range( 1, 50 ), $counts['not_audited'] );
        $this->assertCount( 50, $queued );
        $this->assertSame( array( 'statute_seo_run_audit_post', array( 1 ) ), $queued[0] );
    }

    /**
     * A bulk preview counts the failing checks of posts with a stored audit.
     *
     * @return void
     */
    public function test_bulk_preview_counts_stored_audits(): void {
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_post_field' )->justReturn( '<p>Text.</p>' );
        Functions\when( 'get_post_meta' )->justReturn( $this->failing_audit() );

        $counts = ( new OptimizePreview() )->counts( array( 7 ), true );

        $this->assertSame( 1, $counts['posts'][7]['seo_title'] );
        $this->assertSame( array(), $counts['not_audited'] );
    }

    /**
     * A single-post preview still audits a post without a stored audit inline
     * and never reports it as not audited.
     *
     * @return void
     */
    public function test_single_preview_audits_inline(): void {
        $lookups = 0;
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_post_field' )->justReturn( '<p>Text.</p>' );
        Functions\expect( 'as_enqueue_async_action' )->never();
        // The second lookup is the audit engine loading the post; returning
        // nothing there ends the audit early without a real environment.
        Functions\when( 'get_post' )->alias(
            static function ( $id ) use ( &$lookups ) {
                ++$lookups;
                if ( $lookups > 1 ) {
                    return null;
                }
                $post     = new WP_Post();
                $post->ID = (int) $id;
                return $post;
            }
        );

        $counts = ( new OptimizePreview() )->counts( array( 7 ), false );

        $this->assertSame( 2, $lookups, 'The audit engine ran for the post.' );
        $this->assertArrayHasKey( 7, $counts['posts'] );
        $this->assertSame( array(), $counts['not_audited'] );
    }

    /**
     * Stored audit JSON with a failing SEO title check.
     *
     * @return string Meta value.
     */
    private function failing_audit(): string {
        return (string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test fixture outside WordPress.
            array(
                'criteria' => array(
                    'basic_seo' => array(
                        array(
                            'id'     => 'seo_title_length',
                            'status' => 'fail',
                        ),
                    ),
                ),
            )
        );
    }
}
