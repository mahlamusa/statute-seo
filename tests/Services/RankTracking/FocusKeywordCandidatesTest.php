<?php
/**
 * Tests for FocusKeywordCandidates.
 *
 * @package StatuteSeo\Tests\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\RankTracking;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RankTracking\FocusKeywordCandidates;
use WP_Post;

/**
 * Covers listing focus keywords that are not tracked yet.
 *
 * @covers \StatuteSeo\Services\RankTracking\FocusKeywordCandidates
 */
class FocusKeywordCandidatesTest extends TestCase {

    /**
     * Set up Brain\Monkey and post stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_posts' )->justReturn( array( 11, 12 ) );
        // Close enough to WordPress: strip tags, collapse whitespace and trim.
        Functions\when( 'sanitize_text_field' )->alias(
            static function ( $text ) {
                return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Stub of sanitize_text_field(), no WordPress loaded.
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id ) {
                return 11 === $post_id ? array( 'Running Shoes', 'boots' ) : array( 'running shoes', 'hats', 'socks' );
            }
        );
        Functions\when( 'get_the_title' )->alias(
            static function ( $post_id ) {
                return 'Post ' . $post_id;
            }
        );
        // Every post is published and readable unless a test says otherwise.
        Functions\when( 'get_post' )->alias(
            static function ( $post_id ) {
                $post              = new WP_Post();
                $post->ID          = (int) $post_id;
                $post->post_status = 'publish';
                return $post;
            }
        );
        Functions\when( 'is_post_type_viewable' )->justReturn( true );
        Functions\when( 'current_user_can' )->justReturn( true );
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
     * Tracked and repeated keywords are left out; each keyword names its first post.
     *
     * @return void
     */
    public function test_lists_untracked_keywords_once(): void {
        $candidates = ( new FocusKeywordCandidates() )->find( array( 'boots' ), 10 );

        $this->assertSame( array( 'running shoes', 'hats', 'socks' ), array_column( $candidates, 'keyword' ) );
        $this->assertSame( 11, $candidates[0]['post_id'] );
        $this->assertSame( 'Post 12', $candidates[1]['post_title'] );
    }

    /**
     * The list stops at the limit.
     *
     * @return void
     */
    public function test_stops_at_the_limit(): void {
        $this->assertCount( 2, ( new FocusKeywordCandidates() )->find( array(), 2 ) );
    }

    /**
     * Posts the user may not read, such as another user's password protected post, are skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_posts_the_user_may_not_read(): void {
        Functions\when( 'get_post' )->alias(
            static function ( $post_id ) {
                $post                = new WP_Post();
                $post->ID            = (int) $post_id;
                $post->post_status   = 'publish';
                $post->post_password = 11 === (int) $post_id ? 'secret' : '';
                return $post;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( string $cap ): bool {
                return 'read_post' === $cap;
            }
        );

        $candidates = ( new FocusKeywordCandidates() )->find( array(), 10 );

        $this->assertSame( array( 12 ), array_values( array_unique( array_column( $candidates, 'post_id' ) ) ) );
        $this->assertSame( array( 'running shoes', 'hats', 'socks' ), array_column( $candidates, 'keyword' ) );
    }
}
