<?php
/**
 * Tests for InternalLinkInserter.
 *
 * @package StatuteSeo\Tests\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\InternalLinks;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\InternalLinks\InsertedLinkStore;
use StatuteSeo\InternalLinks\InternalLinkInserter;
use StatuteSeo\Optimize\OptimizationSnapshot;
use StatuteSeo\Tests\Optimize\BlockFixtures;
use WP_Error;

/**
 * Covers that an approved suggestion is linked block-aware and that nothing is written otherwise.
 *
 * @covers \StatuteSeo\InternalLinks\InternalLinkInserter
 */
class InternalLinkInserterTest extends TestCase {

    /**
     * Post content as stored, updated by the wp_update_post stub.
     *
     * @var string
     */
    private string $content = '';

    /**
     * Post meta written during the test, keyed by meta key.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Number of wp_update_post calls.
     *
     * @var int
     */
    private int $writes = 0;

    /**
     * Transients written during the test, keyed by name.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Status of the target post.
     *
     * @var string
     */
    private string $target_status = 'publish';

    /**
     * Set up Brain\Monkey and WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $blocks              = array(
            BlockFixtures::block( 'core/heading', '<h2>About divorce mediation</h2>' ),
            BlockFixtures::gap(),
            BlockFixtures::block( 'core/paragraph', '<p>Learn how <a href="https://example.test/x">divorce mediation</a> works.</p>' ),
            BlockFixtures::gap(),
            BlockFixtures::block( 'core/paragraph', '<p>We offer Divorce Mediation in town.</p>' ),
        );
        $this->content       = BlockFixtures::serialize( $blocks );
        $this->meta          = array(
            InternalLinksHandler::META_KEY => array(
                'hash' => 'abc',
                'data' => array(
                    'suggestions' => array(
                        array(
                            'target_post_id' => 7,
                            'anchor_text'    => 'divorce mediation',
                        ),
                        array(
                            'target_post_id' => 8,
                            'anchor_text'    => 'not in the post',
                        ),
                    ),
                ),
            ),
        );
        $this->writes        = 0;
        $this->target_status = 'publish';

        Functions\when( 'has_blocks' )->justReturn( true );
        Functions\when( 'parse_blocks' )->alias(
            function () use ( $blocks ) {
                return $blocks;
            }
        );
        Functions\when( 'serialize_blocks' )->alias( array( BlockFixtures::class, 'serialize' ) );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'get_post_status' )->alias(
            function () {
                return $this->target_status;
            }
        );
        Functions\when( 'get_permalink' )->alias(
            static function ( $id ) {
                return 'https://example.test/?p=' . $id;
            }
        );
        Functions\when( 'get_post_field' )->alias(
            function () {
                return $this->content;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'wp_update_post' )->alias(
            function ( $postarr ) {
                ++$this->writes;
                $this->content = $postarr['post_content'];
                return (int) $postarr['ID'];
            }
        );
        Functions\when( 'wp_slash' )->returnArg();
        Functions\when( 'has_filter' )->justReturn( false );
        Functions\when( 'wp_save_post_revision' )->justReturn( 1 );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        $this->transients = array();
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                return $this->transients[ $key ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value ) {
                $this->transients[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_the_title' )->justReturn( 'Mediation &amp; you' );
        Functions\when( 'get_post' )->justReturn( null );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '' );
        Functions\when( '__' )->returnArg();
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
     * Targets still stored as suggestions.
     *
     * @return int[] Target post IDs.
     */
    private function stored_targets(): array {
        return array_map(
            static function ( $suggestion ) {
                return $suggestion['target_post_id'];
            },
            $this->meta[ InternalLinksHandler::META_KEY ]['data']['suggestions']
        );
    }

    /**
     * The anchor is linked in the first paragraph that holds it as plain text, never in a heading or an existing link.
     *
     * @return void
     */
    public function test_links_first_plain_text_occurrence_with_local_permalink(): void {
        $result = ( new InternalLinkInserter() )->insert( 5, 7 );

        $this->assertIsArray( $result );
        $this->assertSame( 'https://example.test/?p=7', $result['url'] );
        $this->assertSame( 1, $this->writes );
        $this->assertStringContainsString( '<p>We offer <a href="https://example.test/?p=7">Divorce Mediation</a> in town.</p>', $this->content );
        $this->assertStringContainsString( '<h2>About divorce mediation</h2>', $this->content );
        $this->assertStringContainsString( '<p>Learn how <a href="https://example.test/x">divorce mediation</a> works.</p>', $this->content );
        $this->assertSame( array( 8 ), $this->stored_targets() );
    }

    /**
     * An anchor that is no longer in the post changes nothing.
     *
     * @return void
     */
    public function test_missing_anchor_writes_nothing(): void {
        $before = $this->content;
        $result = ( new InternalLinkInserter() )->insert( 5, 8 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'anchor_not_found', $result->get_error_code() );
        $this->assertSame( 0, $this->writes );
        $this->assertSame( $before, $this->content );
    }

    /**
     * A target that is no longer published is never linked and is dropped from the list.
     *
     * @return void
     */
    public function test_unpublished_target_writes_nothing(): void {
        $this->target_status = 'draft';
        $result              = ( new InternalLinkInserter() )->insert( 5, 7 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'target_unavailable', $result->get_error_code() );
        $this->assertSame( 0, $this->writes );
        $this->assertSame( array( 8 ), $this->stored_targets() );
    }

    /**
     * A target that was never suggested is refused.
     *
     * @return void
     */
    public function test_unknown_suggestion_writes_nothing(): void {
        $result = ( new InternalLinkInserter() )->insert( 5, 99 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'suggestion_not_found', $result->get_error_code() );
        $this->assertSame( 0, $this->writes );
    }

    /**
     * A block holding a shortcode is skipped, so the link never lands inside the shortcode.
     *
     * @return void
     */
    public function test_skips_block_with_shortcode(): void {
        $blocks        = array(
            BlockFixtures::block( 'core/paragraph', '<p>[contact-form title="divorce mediation"] Call us.</p>' ),
            BlockFixtures::gap(),
            BlockFixtures::block( 'core/paragraph', '<p>Ask about divorce mediation today.</p>' ),
        );
        $this->content = BlockFixtures::serialize( $blocks );
        Functions\when( 'parse_blocks' )->justReturn( $blocks );

        $result = ( new InternalLinkInserter() )->insert( 5, 7 );

        $this->assertIsArray( $result );
        $this->assertStringContainsString( '<p>[contact-form title="divorce mediation"] Call us.</p>', $this->content );
        $this->assertStringContainsString( '<p>Ask about <a href="https://example.test/?p=7">divorce mediation</a> today.</p>', $this->content );
    }

    /**
     * An anchor found only in a block holding a shortcode changes nothing.
     *
     * @return void
     */
    public function test_anchor_only_in_shortcode_block_writes_nothing(): void {
        $blocks        = array(
            BlockFixtures::block( 'core/paragraph', '<p>Read on. [caption]divorce mediation[/caption]</p>' ),
        );
        $this->content = BlockFixtures::serialize( $blocks );
        Functions\when( 'parse_blocks' )->justReturn( $blocks );

        $result = ( new InternalLinkInserter() )->insert( 5, 7 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'anchor_not_found', $result->get_error_code() );
        $this->assertSame( 0, $this->writes );
    }

    /**
     * Inserting the same suggestion twice, as a double click would, adds one link only.
     *
     * @return void
     */
    public function test_second_insert_of_same_suggestion_writes_nothing(): void {
        $inserter = new InternalLinkInserter();
        $inserter->insert( 5, 7 );
        $result = $inserter->insert( 5, 7 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'suggestion_not_found', $result->get_error_code() );
        $this->assertSame( 1, $this->writes );
    }

    /**
     * The insert is remembered for Undo and leaves an optimize snapshot that can no longer be reverted alone.
     *
     * @return void
     */
    public function test_remembers_link_and_keeps_stale_snapshot(): void {
        $stale = array(
            'content'     => '<p>Before optimize</p>',
            'result_hash' => md5( 'something else' ),
        );
        $this->transients['statute_seo_pre_optimize_5'] = $stale;

        ( new InternalLinkInserter() )->insert( 5, 7 );

        $this->assertSame( $stale, $this->transients['statute_seo_pre_optimize_5'] );
        $this->assertSame(
            array(
                'target_post_id' => 7,
                'url'            => 'https://example.test/?p=7',
                'anchor_text'    => 'divorce mediation',
                'target_title'   => 'Mediation & you',
            ),
            ( new InsertedLinkStore() )->get( 5, 7 )
        );
    }

    /**
     * Optimize, then insert a link: the optimize snapshot is kept and Revert stays available.
     *
     * @return void
     */
    public function test_insert_after_optimize_keeps_revert(): void {
        $this->transients['statute_seo_pre_optimize_5'] = array(
            'content'     => '<p>Before optimize</p>',
            'result_hash' => md5( $this->content ),
        );

        ( new InternalLinkInserter() )->insert( 5, 7 );

        $this->assertSame( '<p>Before optimize</p>', $this->transients['statute_seo_pre_optimize_5']['content'] );
        $this->assertTrue( ( new OptimizationSnapshot() )->can_revert( 5 ) );
    }
}
