<?php
/**
 * Tests for LazyEvaluationEngine.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\LazyEvaluationEngine;

/**
 * LazyEvaluationEngine test suite.
 *
 * Focuses on the pure derive_counts() classifier; the persistence path
 * (which writes post meta and calls into AuditEngine) is covered by the
 * integration suite that runs against a real WordPress install.
 *
 * @covers \StatuteSeo\Services\LazyEvaluationEngine
 */
class LazyEvaluationEngineTest extends TestCase {

    /**
     * Initialize Brain\Monkey and stub the few WP helpers used by ScoreBands::classify().
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey between tests.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * An empty audit array yields zero counts in every bucket.
     *
     * @return void
     */
    public function test_derive_counts_returns_zero_for_empty_audit(): void {
        $engine = new LazyEvaluationEngine();
        $counts = $engine->derive_counts( array() );

        $this->assertSame(
            array(
                'goodChecks' => 0,
                'fairChecks' => 0,
                'badChecks'  => 0,
            ),
            $counts
        );
    }

    /**
     * Pass/warning/fail criteria classify into good/fair/bad, info/na are ignored.
     *
     * @return void
     */
    public function test_derive_counts_classifies_statuses_into_buckets(): void {
        $audit = array(
            'criteria' => array(
                'basic_seo' => array(
                    array( 'status' => 'pass' ),
                    array( 'status' => 'pass' ),
                    array( 'status' => 'warning' ),
                    array( 'status' => 'fail' ),
                    array( 'status' => 'info' ),
                    array( 'status' => 'na' ),
                ),
                'technical' => array(
                    array( 'status' => 'pass' ),
                    array( 'status' => 'fail' ),
                    array( 'status' => 'fail' ),
                ),
            ),
        );

        $engine = new LazyEvaluationEngine();
        $counts = $engine->derive_counts( $audit );

        $this->assertSame(
            array(
                'goodChecks' => 3,
                'fairChecks' => 1,
                'badChecks'  => 3,
            ),
            $counts
        );
    }

    /**
     * Malformed criterion entries (missing status, non-array sections) are skipped.
     *
     * @return void
     */
    public function test_derive_counts_skips_malformed_entries(): void {
        $audit = array(
            'criteria' => array(
                'broken' => 'not-an-array',
                'mixed'  => array(
                    array( 'status' => 'pass' ),
                    'string-instead-of-array',
                    array( 'no_status_key' => true ),
                    array( 'status' => 'fail' ),
                ),
            ),
        );

        $engine = new LazyEvaluationEngine();
        $counts = $engine->derive_counts( $audit );

        $this->assertSame(
            array(
                'goodChecks' => 1,
                'fairChecks' => 0,
                'badChecks'  => 1,
            ),
            $counts
        );
    }

    /**
     * The summarize_many() method caps the batch size and deduplicates input IDs.
     *
     * @return void
     */
    public function test_summarize_many_dedupes_and_caps_batch(): void {
        // get_post() returning null short-circuits into empty_summary so we
        // don't have to stub AuditEngine. We just want to verify the dedupe +
        // cap behavior over the iteration loop.
        Functions\when( 'get_post' )->justReturn( null );
        Functions\when( 'current_user_can' )->justReturn( false );

        $engine = new LazyEvaluationEngine();
        $input  = array( 1, 1, 2, 3, 4, 4, 5, 6, 7, 8, 9, 10 );
        $out    = $engine->summarize_many( $input, 5 );

        $this->assertCount( 5, $out, 'Cap of 5 must be enforced.' );
        $this->assertSame( array( 1, 2, 3, 4, 5 ), array_keys( $out ), 'Dedupe should preserve first-seen order.' );
        foreach ( $out as $summary ) {
            $this->assertNull( $summary['score'] );
            $this->assertSame( 'no-data', $summary['band'] );
            $this->assertSame( 0, $summary['goodChecks'] );
        }
    }
}
