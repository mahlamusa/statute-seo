<?php
/**
 * Tests for OptimizationSnapshot.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\OptimizationSnapshot;

/**
 * Covers the revision + SEO snapshot taken before optimize and restored on revert.
 *
 * @covers \StatuteSeo\Optimize\OptimizationSnapshot
 * @covers \StatuteSeo\Optimize\PostContentWriter
 */
class OptimizationSnapshotTest extends TestCase {

    /**
     * Transients written during the test.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Meta writes recorded during the test.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and storage stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->transients = array();
        $this->meta       = array();

        Functions\when( 'set_transient' )->alias(
            function ( $key, $value ) {
                $this->transients[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                return $this->transients[ $key ] ?? false;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                unset( $this->transients[ $key ] );
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key ) {
                $values = array(
                    '_statute_seo_title'            => 'Before title',
                    '_statute_seo_meta_description' => '',
                    '_statute_seo_focus_keywords'   => array( 'family lawyer' ),
                );
                return $values[ $key ];
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                $this->meta[ $key ] = null;
                return true;
            }
        );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'has_filter' )->justReturn( 10 );
        Functions\when( 'kses_remove_filters' )->justReturn( null );
        Functions\when( 'kses_init_filters' )->justReturn( null );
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
     * A fresh revision is stored with the SEO fields and restored on revert.
     *
     * @return void
     */
    public function test_capture_revision_and_restore(): void {
        Functions\expect( 'wp_save_post_revision' )->once()->with( 5 )->andReturn( 77 );
        Functions\expect( 'wp_restore_post_revision' )->once()->with( 77 )->andReturn( 5 );

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( 5 );

        $this->assertSame(
            array(
                'revision_id'      => 77,
                'title'            => 'Before title',
                'meta_description' => '',
                'focus_keywords'   => array( 'family lawyer' ),
            ),
            $this->transients['statute_seo_pre_optimize_5']
        );

        $this->assertTrue( $snapshot->restore( 5 ) );
        $this->assertSame( 'Before title', $this->meta['_statute_seo_title'] );
        $this->assertNull( $this->meta['_statute_seo_meta_description'] );
        $this->assertSame( array( 'family lawyer' ), $this->meta['_statute_seo_focus_keywords'] );
        $this->assertArrayNotHasKey( 'statute_seo_pre_optimize_5', $this->transients );
    }

    /**
     * When no new revision is made the newest existing one is used.
     *
     * @return void
     */
    public function test_capture_falls_back_to_latest_revision(): void {
        Functions\when( 'wp_save_post_revision' )->justReturn( null );
        Functions\when( 'wp_get_post_revisions' )->justReturn( array( 70 ) );

        ( new OptimizationSnapshot() )->capture( 5 );

        $this->assertSame( 70, $this->transients['statute_seo_pre_optimize_5']['revision_id'] );
    }

    /**
     * Without revisions the content itself is stored and written back on revert.
     *
     * @return void
     */
    public function test_capture_stores_content_without_revisions(): void {
        Functions\when( 'wp_save_post_revision' )->justReturn( null );
        Functions\when( 'wp_get_post_revisions' )->justReturn( array() );
        Functions\when( 'get_post_field' )->justReturn( '<p>Original \\ content</p>' );
        Functions\when( 'wp_slash' )->alias( 'addslashes' );
        Functions\expect( 'wp_update_post' )
            ->once()
            ->with(
                array(
                    'ID'           => 5,
                    'post_content' => '<p>Original \\\\ content</p>',
                ),
                true
            )
            ->andReturn( 5 );

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( 5 );

        $this->assertSame( '<p>Original \\ content</p>', $this->transients['statute_seo_pre_optimize_5']['content'] );
        $this->assertTrue( $snapshot->restore( 5 ) );
    }

    /**
     * Revert without a snapshot reports failure.
     *
     * @return void
     */
    public function test_restore_without_snapshot(): void {
        $this->assertFalse( ( new OptimizationSnapshot() )->restore( 9 ) );
    }
}
