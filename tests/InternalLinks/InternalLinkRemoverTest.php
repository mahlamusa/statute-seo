<?php
/**
 * Tests for InternalLinkRemover.
 *
 * @package StatuteSeo\Tests\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\InternalLinks;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\InternalLinks\InsertedLinkStore;
use StatuteSeo\InternalLinks\InternalLinkRemover;
use StatuteSeo\Optimize\OptimizationSnapshot;
use WP_Error;

/**
 * Covers that Undo removes exactly the inserted link and nothing else, and refuses when the link changed.
 *
 * @covers \StatuteSeo\InternalLinks\InternalLinkRemover
 * @covers \StatuteSeo\InternalLinks\InsertedLinkStore
 */
class InternalLinkRemoverTest extends TestCase {

    /**
     * Post content as stored, updated by the wp_update_post stub.
     *
     * @var string
     */
    private string $content = '';

    /**
     * Transients written during the test, keyed by name.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Number of wp_update_post calls.
     *
     * @var int
     */
    private int $writes = 0;

    /**
     * Set up Brain\Monkey, WordPress stubs and one remembered link.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->content    = '<p>We offer <a href="https://example.test/?p=7">Divorce Mediation</a> in town. See <a href="https://example.test/?p=8">fees</a>.</p>';
        $this->transients = array();
        $this->writes     = 0;

        Functions\when( 'get_post_field' )->alias(
            function () {
                return $this->content;
            }
        );
        Functions\when( 'wp_update_post' )->alias(
            function ( $postarr ) {
                ++$this->writes;
                $this->content = $postarr['post_content'];
                return (int) $postarr['ID'];
            }
        );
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
        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                unset( $this->transients[ $key ] );
                return true;
            }
        );
        Functions\when( 'wp_slash' )->returnArg();
        Functions\when( 'has_filter' )->justReturn( false );
        Functions\when( 'wp_save_post_revision' )->justReturn( 1 );
        Functions\when( 'get_post' )->justReturn( null );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '' );
        Functions\when( '__' )->returnArg();

        ( new InsertedLinkStore() )->add( 5, 7, 'https://example.test/?p=7', 'divorce mediation', 'Mediation' );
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
     * Undo unwraps only the inserted link, keeps its text and every other link, and forgets the record.
     *
     * @return void
     */
    public function test_removes_only_the_inserted_link(): void {
        $this->assertTrue( ( new InternalLinkRemover() )->remove( 5, 7 ) );

        $this->assertSame( '<p>We offer Divorce Mediation in town. See <a href="https://example.test/?p=8">fees</a>.</p>', $this->content );
        $this->assertNull( ( new InsertedLinkStore() )->get( 5, 7 ) );
    }

    /**
     * A link the user edited, removed or duplicated is never touched.
     *
     * @return void
     */
    public function test_refuses_when_the_link_changed(): void {
        $remover = new InternalLinkRemover();
        $cases   = array(
            'attribute added' => '<p>We offer <a href="https://example.test/?p=7" target="_blank">Divorce Mediation</a> in town.</p>',
            'text changed'    => '<p>We offer <a href="https://example.test/?p=7">mediation</a> in town.</p>',
            'removed'         => '<p>We offer Divorce Mediation in town.</p>',
            'twice'           => '<p><a href="https://example.test/?p=7">divorce mediation</a> and <a href="https://example.test/?p=7">Divorce Mediation</a></p>',
        );
        foreach ( $cases as $label => $content ) {
            $this->content = $content;
            $result        = $remover->remove( 5, 7 );

            $this->assertInstanceOf( WP_Error::class, $result, $label );
            $this->assertSame( 'link_changed', $result->get_error_code(), $label );
            $this->assertSame( $content, $this->content, $label );
            $this->assertSame( array(), $remover->undoable( 5 ), $label );
        }
        $this->assertSame( 0, $this->writes );
    }

    /**
     * A link that was never inserted, or already undone, cannot be undone.
     *
     * @return void
     */
    public function test_unknown_link_writes_nothing(): void {
        $result = ( new InternalLinkRemover() )->remove( 5, 8 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'link_not_found', $result->get_error_code() );
        $this->assertSame( 0, $this->writes );
    }

    /**
     * Only links the post still holds exactly as inserted are listed for Undo.
     *
     * @return void
     */
    public function test_lists_undoable_links(): void {
        $remover = new InternalLinkRemover();

        $this->assertSame( array( 7 ), array_column( $remover->undoable( 5 ), 'target_post_id' ) );
        $this->assertSame( array(), $remover->undoable( 6 ) );
    }

    /**
     * Undoing a link inserted after an optimize keeps that optimize revertable.
     *
     * @return void
     */
    public function test_undo_keeps_optimize_revert(): void {
        $this->transients['statute_seo_pre_optimize_5'] = array(
            'content'     => '<p>Before optimize</p>',
            'result_hash' => md5( $this->content ),
        );

        ( new InternalLinkRemover() )->remove( 5, 7 );

        $this->assertTrue( ( new OptimizationSnapshot() )->can_revert( 5 ) );
    }
}
