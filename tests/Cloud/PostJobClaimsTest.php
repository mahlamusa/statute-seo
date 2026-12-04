<?php
/**
 * Tests for PostJobClaims.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\PostJobClaims;

/**
 * PostJobClaims test suite.
 *
 * @covers \StatuteSeo\Cloud\PostJobClaims
 */
class PostJobClaimsTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Options table stand-in.
     *
     * @var FakeClaimDb
     */
    private FakeClaimDb $db;

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Install the options table stand-in and in-memory post meta.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->db        = new FakeClaimDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the locks.
        $this->meta      = array();
        $this->stub_pending_jobs();
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ (int) $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ (int) $id ][ $key ] ?? '';
            }
        );
    }

    /**
     * Remove the stand-ins.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A post claimed by one request is refused to another until released; other posts and job types stay free.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_claimed_post_is_refused_until_released(): void {
        $first = new PostJobClaims( 'optimize' );
        $this->assertTrue( $first->claim( 5 ) );

        $second = new PostJobClaims( 'optimize' );
        $this->assertFalse( $second->claim( 5 ), 'An overlapping request must not send the same post.' );
        $this->assertTrue( $second->claim( 6 ) );
        $this->assertTrue( ( new PostJobClaims( 'bulk_meta' ) )->claim( 5 ), 'Another job type of the same post is a separate claim.' );

        $first->release();

        $this->assertTrue( ( new PostJobClaims( 'optimize' ) )->claim( 5 ) );
    }

    /**
     * Release frees every claim the request holds, and only those.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_release_frees_only_this_requests_claims(): void {
        $mine = new PostJobClaims( 'optimize' );
        $mine->claim( 5 );
        $mine->claim( 6 );
        $theirs = new PostJobClaims( 'optimize' );
        $theirs->claim( 7 );

        $mine->release();

        $this->assertSame( array( PostJobClaims::PREFIX . 'optimize_7' ), array_keys( $this->db->rows ) );
    }

    /**
     * A post whose job still runs is refused, and the claim taken for the check is given back.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_running_job_refuses_the_claim_and_frees_the_lock(): void {
        PendingJobs::add(
            'job-1',
            array(
                'post_id' => 5,
                'type'    => 'optimize',
            )
        );
        LatestPostJob::remember( 5, 'optimize', 'job-1', 'hash' );

        $this->assertFalse( ( new PostJobClaims( 'optimize' ) )->claim( 5 ) );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A job another request remembered after this request cached the post's meta is still seen once the claim is held.
     *
     * The alt text run reads the image's meta (its alt text) before claiming
     * it, which caches all of the image's meta for the request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_job_remembered_after_the_meta_was_cached_refuses_the_claim(): void {
        $cached = array();
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) use ( &$cached ) {
                if ( ! isset( $cached[ (int) $id ] ) ) {
                    $cached[ (int) $id ] = $this->meta[ (int) $id ] ?? array();
                }
                return $cached[ (int) $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'wp_cache_delete' )->alias(
            static function ( $id, $group ) use ( &$cached ) {
                if ( 'post_meta' === $group ) {
                    unset( $cached[ (int) $id ] );
                }
                return true;
            }
        );
        // This request reads the post's meta first, while no job runs yet.
        $this->assertNull( LatestPostJob::in_flight( 5, 'image_alt' ) );
        // Another request submits the job and releases its claim.
        PendingJobs::add(
            'job-1',
            array(
                'post_id' => 5,
                'type'    => 'image_alt',
            )
        );
        $this->meta[5]['_statute_seo_ai_job_image_alt'] = array(
            'job_id' => 'job-1',
            'hash'   => 'hash',
        );

        $this->assertFalse( ( new PostJobClaims( 'image_alt' ) )->claim( 5 ), 'The image must not be sent and charged again.' );
    }

    /**
     * A claim left by a request that died is taken over once stale.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_stale_claim_is_taken_over(): void {
        $name                    = PostJobClaims::PREFIX . 'optimize_5';
        $this->db->rows[ $name ] = ( time() - PostJobClaims::STALE_AFTER - 1 ) . '-dead';

        $claims = new PostJobClaims( 'optimize' );
        $this->assertTrue( $claims->claim( 5 ) );

        $this->db->rows[ $name ] = time() . '-live';
        $this->assertFalse( ( new PostJobClaims( 'optimize' ) )->claim( 5 ), 'A fresh claim is never taken over.' );
    }

    /**
     * Holding takes only the lock: a running job does not refuse it, an overlapping holder does.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_hold_takes_the_lock_whatever_job_runs(): void {
        PendingJobs::add(
            'job-1',
            array(
                'post_id' => 5,
                'type'    => 'faq',
            )
        );
        LatestPostJob::remember( 5, 'faq', 'job-1', 'hash' );

        $first = new PostJobClaims( 'faq' );
        $this->assertTrue( $first->hold( 5 ), 'The caller compares the running job itself.' );
        $this->assertFalse( ( new PostJobClaims( 'faq' ) )->hold( 5 ), 'An overlapping request waits for the lock.' );

        $first->release();

        $this->assertSame( array(), $this->db->rows );
    }
}
