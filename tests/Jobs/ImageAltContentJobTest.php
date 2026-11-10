<?php
/**
 * Tests for the job that fills image alt text into posts.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Jobs\ImageAltContentJob;

/**
 * ImageAltContentJob test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Jobs\ImageAltContentJob
 */
class ImageAltContentJobTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey and the database stand-in.
     *
     * @since 1.0.0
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
     * The job is queued with the attachment and the user who started the run.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_args_are_attachment_and_user(): void {
        $this->assertSame( array( 12, 5 ), ( new ImageAltContentJob( 12, 5 ) )->get_args() );
    }

    /**
     * Nothing is looked up for a missing attachment, user or alt text.
     *
     * No database stand-in exists, so a lookup here would fail.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_does_nothing_without_attachment_user_or_alt(): void {
        Functions\when( 'get_post_meta' )->justReturn( '  ' );

        $job = new ImageAltContentJob();
        $job->handle( 0, 5 );
        $job->handle( 12, 0 );
        $job->handle( 12, 5 );

        $this->addToAssertionCount( 1 );
    }

    /**
     * The image's stored alt text is filled into the posts the user may edit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fills_stored_alt_into_posts_the_user_may_edit(): void {
        $wpdb        = Mockery::mock();
        $wpdb->posts = 'wp_posts';
        $wpdb->shouldReceive( 'esc_like' )->andReturnArg( 0 );
        $wpdb->shouldReceive( 'prepare' )->andReturn( 'SQL' );
        $wpdb->shouldReceive( 'get_col' )->andReturn( array( '30', '31' ) );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        Functions\when( 'get_post_meta' )->justReturn( 'Dog' );
        Functions\when( 'user_can' )->alias(
            function ( $user_id, $capability, $post_id ) {
                return 5 === $user_id && 'edit_post' === $capability && 31 === $post_id;
            }
        );
        Functions\when( 'get_post_field' )->justReturn( '<img alt="" class="wp-image-7"/>' );
        Functions\when( 'has_filter' )->justReturn( false );
        Functions\when( 'wp_slash' )->returnArg();
        $written = array();
        Functions\when( 'wp_update_post' )->alias(
            function ( $post ) use ( &$written ) {
                $written[ $post['ID'] ] = $post['post_content'];
                return $post['ID'];
            }
        );

        ( new ImageAltContentJob() )->handle( 7, 5 );

        $this->assertSame( array( 31 => '<img alt="Dog" class="wp-image-7"/>' ), $written );
    }
}
