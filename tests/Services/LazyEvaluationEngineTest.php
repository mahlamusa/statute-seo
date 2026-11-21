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
use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Services\LazyEvaluationEngine;

/**
 * LazyEvaluationEngine test suite.
 *
 * Covers the pure derive_counts() classifier and the per-post edit check
 * of summarize_many(), with cached audits only; the persistence path
 * (which writes post meta and calls into AuditEngine) is covered by the
 * integration suite that runs against a real WordPress install.
 *
 * @covers \StatuteSeo\Services\LazyEvaluationEngine
 */
class LazyEvaluationEngineTest extends TestCase {

    /**
     * Post types of the stubbed posts, by ID; any other ID is a post.
     *
     * @since 1.0.0
     *
     * @var array<int, string|false>
     */
    private array $post_types = array();

    /**
     * Initialize Brain\Monkey and stub the WP helpers used by ScoreBands::classify()
     * and the tracked post types, which are posts, pages and KB articles.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->post_types = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_kses_post' )->returnArg();
        Functions\when( 'post_type_exists' )->justReturn( true );
        Functions\when( 'get_option' )->justReturn(
            array( 'optimization' => array( 'post_types' => array( 'post', 'page', 'licensio_article' ) ) )
        );
        Functions\when( 'get_post_type' )->alias(
            function ( $post_id ) {
                return array_key_exists( (int) $post_id, $this->post_types ) ? $this->post_types[ (int) $post_id ] : 'post';
            }
        );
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
        Functions\when( 'current_user_can' )->justReturn( true );
        $this->stub_cached_audits( array() );

        $engine = new LazyEvaluationEngine();
        $input  = array( 1, 1, 2, 3, 4, 4, 5, 6, 7, 8, 9, 10 );
        $out    = $engine->summarize_many( $input, 5 );

        $this->assertCount( 5, $out, 'Cap of 5 must be enforced.' );
        $this->assertSame( array( 1, 2, 3, 4, 5 ), array_keys( $out ), 'Dedupe should preserve first-seen order.' );
        foreach ( $out as $summary ) {
            $this->assertSame( 72, $summary['score'] );
            $this->assertSame( 1, $summary['goodChecks'] );
            $this->assertTrue( $summary['can_edit'] );
        }
    }

    /**
     * A contributor asking for another author's draft gets no entry, and the
     * draft is never read, audited or written.
     *
     * @return void
     */
    public function test_summarize_many_leaves_out_posts_the_user_cannot_edit(): void {
        $this->stub_capabilities(
            array(
                'edit_posts' => true,
                'edit_post'  => array( 11 ),
            )
        );
        $this->stub_cached_audits( array( 12 ) );
        Functions\expect( 'get_post' )->never();
        Functions\expect( 'set_transient' )->never();
        Functions\expect( 'update_post_meta' )->never();

        $out = ( new LazyEvaluationEngine() )->summarize_many( array( 11, 12 ) );

        $this->assertSame( array( 11 ), array_keys( $out ) );
        $this->assertSame( 72, $out[11]['score'] );
    }

    /**
     * A batch with no editable post gives an empty result.
     *
     * @return void
     */
    public function test_summarize_many_returns_empty_when_no_post_is_editable(): void {
        Functions\when( 'current_user_can' )->justReturn( false );
        Functions\expect( 'get_post_meta' )->never();
        Functions\expect( 'update_post_meta' )->never();

        $this->assertSame( array(), ( new LazyEvaluationEngine() )->summarize_many( array( 5, 6 ) ) );
    }

    /**
     * A role with only the KB article capabilities, and no edit_posts, gets
     * the summary of its own article. Without the Content Optimizer
     * capability the chip it builds stays read-only.
     *
     * @return void
     */
    public function test_summarize_many_includes_kb_article_for_kb_only_role(): void {
        $this->stub_capabilities(
            array(
                'edit_posts'             => false,
                'edit_licensio_articles' => true,
                'edit_post'              => array( 30 ),
            )
        );
        $this->stub_cached_audits( array() );

        $out = ( new LazyEvaluationEngine() )->summarize_many( array( 30, 31 ) );

        $this->assertSame( array( 30 ), array_keys( $out ) );
        $this->assertSame( 72, $out[30]['score'] );
        $this->assertFalse( $out[30]['can_edit'] );
    }

    /**
     * The summary opens the drawer only for a user who may edit the post and
     * has the Content Optimizer capability.
     *
     * @return void
     */
    public function test_summary_opens_the_drawer_with_the_optimizer_capability(): void {
        $this->stub_capabilities(
            array(
                'edit_posts'            => true,
                'statute_seo_optimizer' => true,
                'edit_post'             => array( 30 ),
            )
        );
        $this->stub_cached_audits( array() );

        $out = ( new LazyEvaluationEngine() )->summarize_many( array( 30 ) );

        $this->assertTrue( $out[30]['can_edit'] );
    }

    /**
     * An editor, who may edit every post, gets every summary.
     *
     * @return void
     */
    public function test_summarize_many_includes_every_post_for_an_editor(): void {
        $this->stub_capabilities(
            array(
                'edit_posts' => true,
                'edit_post'  => array( 11, 12 ),
            )
        );
        $this->stub_cached_audits( array() );

        $out = ( new LazyEvaluationEngine() )->summarize_many( array( 11, 12 ) );

        $this->assertSame( array( 11, 12 ), array_keys( $out ) );
    }

    /**
     * Stub current_user_can() from a map of capabilities.
     *
     * @param array<string, bool|int[]> $caps Capability => whether the user has it, or
     *                                        for edit_post the IDs the user may edit.
     *
     * @return void
     */
    private function stub_capabilities( array $caps ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = null ) use ( $caps ) {
                if ( 'edit_post' === $cap ) {
                    return in_array( (int) $id, $caps['edit_post'] ?? array(), true );
                }
                return ! empty( $caps[ $cap ] );
            }
        );
    }

    /**
     * Stub get_post_meta() so every post has a current cached audit with score 72.
     *
     * @param int[] $forbidden Post IDs whose meta must never be read.
     *
     * @return void
     */
    private function stub_cached_audits( array $forbidden ): void {
        $audit = '{"score":72,"criteria":{"basic":[{"status":"pass"}]},"engine_version":"' . AuditEngine::ENGINE_VERSION . '"}';
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) use ( $forbidden, $audit ) {
                $this->assertNotContains( (int) $post_id, $forbidden, 'Meta of a post the user cannot edit must not be read.' );
                return '_statute_seo_audit_data' === $key ? $audit : '';
            }
        );
    }

    /**
     * A revision, a reusable block, an untracked type and a missing post are
     * left out, and their meta is never read. A revision's audit would be
     * saved on its parent, over the parent's live audit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_summarize_many_leaves_out_posts_of_untracked_types(): void {
        $this->post_types = array(
            21 => 'revision',
            22 => 'wp_block',
            23 => 'product',
            24 => false,
        );
        Functions\when( 'current_user_can' )->justReturn( true );
        $this->stub_cached_audits( array( 21, 22, 23, 24 ) );
        Functions\expect( 'update_post_meta' )->never();

        $out = ( new LazyEvaluationEngine() )->summarize_many( array( 21, 22, 23, 24, 25 ) );

        $this->assertSame( array( 25 ), array_keys( $out ) );
    }
}
