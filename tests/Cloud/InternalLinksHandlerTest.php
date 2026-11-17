<?php
/**
 * Tests for InternalLinksHandler.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * Covers storing, reading and dropping internal link suggestions, and that the webhook never edits the post.
 *
 * @covers \StatuteSeo\Cloud\Jobs\InternalLinksHandler
 * @since 1.0.0
 */
class InternalLinksHandlerTest extends TestCase {

    use MetaSlashing;

    /**
     * Post meta, keyed by meta key.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and meta stubs.
     *
     * The update stub unslashes like WordPress, so a writer that forgets
     * wp_slash() loses its backslashes here too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array( InternalLinksHandler::REQUESTED_META_KEY => 'hash1' );
        $this->stub_wp_slash();

        Functions\when( 'get_post' )->justReturn( (object) array( 'ID' => 5 ) );
        Functions\when( 'current_time' )->justReturn( '2026-11-10 10:00:00' );
        Functions\when( 'sanitize_text_field' )->alias(
            static function ( $value ) {
                return trim( (string) preg_replace( '/<[^>]*>/', '', (string) $value ) );
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->meta[ $key ] = self::meta_unslash( $value );
                return true;
            }
        );
        Functions\when( '__' )->returnArg();
        Functions\expect( 'wp_update_post' )->never();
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
     * The webhook stores sanitized suggestions, one per target, and leaves the post alone.
     *
     * @return void
     */
    public function test_stores_sanitized_suggestions_without_editing_the_post(): void {
        InternalLinksHandler::handle(
            5,
            array(
                'suggestions'    => array(
                    array(
                        'target_post_id'  => 7,
                        'anchor_text'     => '<b>divorce mediation</b>',
                        'context_excerpt' => 'We offer divorce mediation.',
                        'impact'          => 'HIGH',
                        'confidence'      => 1.7,
                    ),
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'duplicate target',
                    ),
                    array(
                        'target_post_id' => 0,
                        'anchor_text'    => 'no target',
                    ),
                    array(
                        'target_post_id' => 9,
                        'anchor_text'    => '',
                    ),
                    array(
                        'target_post_id' => 10,
                        'anchor_text'    => 'custody',
                        'impact'         => 'huge',
                    ),
                ),
                'orphaned_posts' => array(),
            ),
            'hash1'
        );

        $latest = InternalLinksHandler::latest( 5 );
        $this->assertSame( 'hash1', $latest['hash'] );
        $this->assertCount( 2, $latest['suggestions'] );
        $this->assertSame(
            array(
                'target_post_id'  => 7,
                'anchor_text'     => 'divorce mediation',
                'context_excerpt' => 'We offer divorce mediation.',
                'impact'          => 'high',
                'confidence'      => 1.0,
            ),
            $latest['suggestions'][0]
        );
        $this->assertSame( 'medium', $latest['suggestions'][1]['impact'] );
        $this->assertSame( 0.5, $latest['suggestions'][1]['confidence'] );
        $this->assertNotNull( InternalLinksHandler::get_cached( 5, 'hash1' ) );
        $this->assertNull( InternalLinksHandler::get_cached( 5, 'other' ) );
    }

    /**
     * A result with no usable suggestion is stored as an empty list, so polling completes.
     *
     * @return void
     */
    public function test_stores_empty_list_when_no_suggestion_is_usable(): void {
        InternalLinksHandler::handle( 5, array( 'suggestions' => array( array( 'target_post_id' => 'x' ) ) ), 'hash1' );

        $this->assertSame( array( 'suggestions' => array() ), InternalLinksHandler::get_cached( 5, 'hash1' ) );
    }

    /**
     * A result without a suggestions list stores nothing.
     *
     * @return void
     */
    public function test_ignores_result_without_suggestions_list(): void {
        InternalLinksHandler::handle( 5, array( 'orphaned_posts' => array() ), 'hash1' );

        $this->assertNull( InternalLinksHandler::latest( 5 ) );
    }

    /**
     * A late result of an earlier request never replaces the suggestions of the latest one.
     *
     * @return void
     */
    public function test_ignores_result_of_an_earlier_request(): void {
        $payload = array(
            'suggestions' => array(
                array(
                    'target_post_id' => 7,
                    'anchor_text'    => 'one',
                ),
            ),
        );
        InternalLinksHandler::handle( 5, $payload, 'hash1' );
        InternalLinksHandler::handle( 5, $payload, 'old-hash' );
        InternalLinksHandler::handle( 5, $payload, '' );

        $this->assertSame( 'hash1', InternalLinksHandler::latest( 5 )['hash'] );
    }

    /**
     * Forgetting a suggestion keeps the others.
     *
     * @return void
     */
    public function test_forget_drops_one_suggestion(): void {
        InternalLinksHandler::handle(
            5,
            array(
                'suggestions' => array(
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'one',
                    ),
                    array(
                        'target_post_id' => 8,
                        'anchor_text'    => 'two',
                    ),
                ),
            ),
            'hash1'
        );

        InternalLinksHandler::forget( 5, 7 );

        $latest = InternalLinksHandler::latest( 5 );
        $this->assertCount( 1, $latest['suggestions'] );
        $this->assertSame( 8, $latest['suggestions'][0]['target_post_id'] );
    }

    /**
     * A failed internal-links job is remembered for its hash; other job types are ignored.
     *
     * @return void
     */
    public function test_failed_job_is_remembered_for_its_hash(): void {
        InternalLinksHandler::failed(
            'job-1',
            array(
                'type'         => 'optimize',
                'post_id'      => 5,
                'content_hash' => 'hash1',
            ),
            array()
        );
        $this->assertNull( InternalLinksHandler::failure( 5, 'hash1' ) );

        InternalLinksHandler::failed(
            'job-2',
            array(
                'type'         => InternalLinksHandler::TYPE,
                'post_id'      => 5,
                'content_hash' => 'hash1',
            ),
            array( 'error' => array( 'message' => 'Provider failed.' ) )
        );

        $this->assertSame( 'Provider failed.', InternalLinksHandler::failure( 5, 'hash1' ) );
        $this->assertNull( InternalLinksHandler::failure( 5, 'hash2' ) );
    }

    /**
     * A failure of an earlier request is ignored.
     *
     * @return void
     */
    public function test_failure_of_an_earlier_request_is_ignored(): void {
        InternalLinksHandler::failed(
            'job-1',
            array(
                'type'         => InternalLinksHandler::TYPE,
                'post_id'      => 5,
                'content_hash' => 'old-hash',
            ),
            array( 'error' => array( 'message' => 'Provider failed.' ) )
        );

        $this->assertNull( InternalLinksHandler::failure( 5, 'old-hash' ) );
    }

    /**
     * Expecting a job records its hash so its result is stored.
     *
     * @return void
     */
    public function test_expect_records_the_requested_hash(): void {
        InternalLinksHandler::expect( 5, 'hash2' );
        InternalLinksHandler::handle(
            5,
            array(
                'suggestions' => array(
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'one',
                    ),
                ),
            ),
            'hash2'
        );

        $this->assertSame( 'hash2', InternalLinksHandler::latest( 5 )['hash'] );
    }

    /**
     * Suggestion text keeps its backslashes, quotes and accents when stored and after another suggestion is forgotten.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_suggestion_text_round_trips_with_backslashes(): void {
        $anchor  = 'C:\\path\\to "quoted" café';
        $excerpt = 'Say \\"quoted\\" in C:\\Temp';
        InternalLinksHandler::handle(
            5,
            array(
                'suggestions' => array(
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'one',
                    ),
                    array(
                        'target_post_id'  => 8,
                        'anchor_text'     => $anchor,
                        'context_excerpt' => $excerpt,
                    ),
                ),
            ),
            'hash1'
        );

        $stored = InternalLinksHandler::latest( 5 )['suggestions'][1];
        $this->assertSame( $anchor, $stored['anchor_text'] );
        $this->assertSame( $excerpt, $stored['context_excerpt'] );

        InternalLinksHandler::forget( 5, 7 );
        InternalLinksHandler::forget( 5, 9 );

        $kept = InternalLinksHandler::latest( 5 )['suggestions'][0];
        $this->assertSame( $anchor, $kept['anchor_text'] );
        $this->assertSame( $excerpt, $kept['context_excerpt'] );
    }

    /**
     * A failure message keeps its backslashes, quotes and accents.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failure_message_round_trips_with_backslashes(): void {
        $message = 'Could not read C:\\path\\to "quoted" café';
        InternalLinksHandler::failed(
            'job-1',
            array(
                'type'         => InternalLinksHandler::TYPE,
                'post_id'      => 5,
                'content_hash' => 'hash1',
            ),
            array( 'error' => array( 'message' => $message ) )
        );

        $this->assertSame( $message, InternalLinksHandler::failure( 5, 'hash1' ) );
    }
}
