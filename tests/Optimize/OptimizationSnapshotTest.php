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
use StatuteSeo\Tests\Support\MetaSlashing;
use WP_Error;

/**
 * Covers the revision + SEO snapshot taken before optimize and restored on revert.
 *
 * @covers \StatuteSeo\Optimize\OptimizationSnapshot
 * @covers \StatuteSeo\Optimize\PostContentWriter
 */
class OptimizationSnapshotTest extends TestCase {

    use MetaSlashing;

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
        $this->stub_wp_slash();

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
                    '_statute_seo_title'            => 'Before "C:\\Temp" title',
                    '_statute_seo_meta_description' => '',
                    '_statute_seo_focus_keywords'   => array( 'family lawyer' ),
                );
                return $values[ $key ];
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $key ] = self::meta_unslash( $value );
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
        Functions\when( 'get_post_thumbnail_id' )->alias(
            function () {
                return $this->thumbnail;
            }
        );
        Functions\when( 'set_post_thumbnail' )->alias(
            function ( $post, $id ) {
                $this->thumbnail = $id;
                return true;
            }
        );
        Functions\when( 'delete_post_thumbnail' )->alias(
            function () {
                $this->thumbnail = 0;
                return true;
            }
        );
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
     * Current featured image attachment ID.
     *
     * @var int
     */
    private int $thumbnail = 0;

    /**
     * Current post content returned by get_post_field().
     *
     * @var string
     */
    private string $content = '<p>Before</p>';

    /**
     * Stub content reads and writes against $this->content.
     *
     * @return void
     */
    private function stub_content(): void {
        Functions\when( 'get_post_field' )->alias(
            function () {
                return $this->content;
            }
        );
        Functions\when( 'wp_update_post' )->alias(
            function ( $data ) {
                $this->content = stripslashes( $data['post_content'] );
                return $data['ID'];
            }
        );
    }

    /**
     * The snapshot holds the content and SEO fields, and revert writes them back.
     *
     * @return void
     */
    public function test_capture_and_restore(): void {
        $this->stub_content();
        Functions\expect( 'wp_save_post_revision' )->once()->with( 5 );
        Functions\expect( 'wp_restore_post_revision' )->never();

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( 5 );

        $this->assertSame( '<p>Before</p>', $this->transients['statute_seo_pre_optimize_5']['content'] );
        $this->assertSame( 'Before "C:\\Temp" title', $this->transients['statute_seo_pre_optimize_5']['title'] );

        $this->content = '<p>After \\ AI</p>';
        $snapshot->record_result( 5, $this->content );

        $this->assertTrue( $snapshot->restore( 5 ) );
        $this->assertSame( '<p>Before</p>', $this->content );
        $this->assertSame( 'Before "C:\\Temp" title', $this->meta['_statute_seo_title'] );
        $this->assertNull( $this->meta['_statute_seo_meta_description'] );
        $this->assertSame( array( 'family lawyer' ), $this->meta['_statute_seo_focus_keywords'] );
        $this->assertArrayNotHasKey( 'statute_seo_pre_optimize_5', $this->transients );
    }

    /**
     * Revert is refused when the post was edited after the optimize, and nothing is written.
     *
     * @return void
     */
    public function test_restore_refuses_changed_post(): void {
        $this->stub_content();
        Functions\when( 'wp_save_post_revision' )->justReturn( 0 );
        Functions\when( '__' )->returnArg();

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( 5 );
        $snapshot->record_result( 5, '<p>After AI</p>' );
        $this->content = '<p>Edited by a person later</p>';

        $result = $snapshot->restore( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( OptimizationSnapshot::POST_CHANGED, $result->get_error_code() );
        $this->assertSame( '<p>Edited by a person later</p>', $this->content );
        $this->assertArrayHasKey( 'statute_seo_pre_optimize_5', $this->transients );
    }

    /**
     * Revert is offered only while the post still holds the optimize result.
     *
     * @return void
     */
    public function test_can_revert(): void {
        $this->stub_content();
        Functions\when( 'wp_save_post_revision' )->justReturn( 0 );

        $snapshot = new OptimizationSnapshot();
        $this->assertFalse( $snapshot->can_revert( 5 ), 'Never optimized.' );

        $snapshot->capture( 5 );
        $this->assertFalse( $snapshot->can_revert( 5 ), 'Optimize result not applied yet.' );

        $this->content = '<p>After AI</p>';
        $snapshot->record_result( 5, $this->content );
        $this->assertTrue( $snapshot->can_revert( 5 ) );

        $this->content = '<p>Edited by a person later</p>';
        $this->assertFalse( $snapshot->can_revert( 5 ), 'Edited since.' );

        $this->content = '<p>After AI</p>';
        $snapshot->restore( 5 );
        $this->assertFalse( $snapshot->can_revert( 5 ), 'Already reverted.' );
    }

    /**
     * A link insert after the optimize keeps Revert, which then restores the post as it was before the optimize.
     *
     * @return void
     */
    public function test_carry_keeps_revert_across_plugin_edit(): void {
        $this->stub_content();
        Functions\when( 'wp_save_post_revision' )->justReturn( 0 );

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( 5 );
        $this->content = '<p>After AI</p>';
        $snapshot->record_result( 5, $this->content );

        $this->content = '<p>After <a href="https://example.test/?p=7">AI</a></p>';
        $snapshot->carry( 5, '<p>After AI</p>', $this->content );

        $this->assertTrue( $snapshot->restore( 5 ) );
        $this->assertSame( '<p>Before</p>', $this->content );
    }

    /**
     * A plugin edit never makes an optimize revertable when it was not revertable just before.
     *
     * @return void
     */
    public function test_carry_ignores_stale_snapshot(): void {
        $this->stub_content();
        Functions\when( 'wp_save_post_revision' )->justReturn( 0 );

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( 5 );
        $snapshot->record_result( 5, '<p>After AI</p>' );

        $this->content = '<p>Edited, then <a href="https://example.test/?p=7">linked</a></p>';
        $snapshot->carry( 5, '<p>Edited, then linked</p>', $this->content );

        $this->assertFalse( $snapshot->can_revert( 5 ) );
    }

    /**
     * Revert without a snapshot reports an error.
     *
     * @return void
     */
    public function test_restore_without_snapshot(): void {
        Functions\when( '__' )->returnArg();
        $this->assertSame( 'no_snapshot', ( new OptimizationSnapshot() )->restore( 9 )->get_error_code() );
    }

    /**
     * Revert removes a featured image the optimize set, and puts back one it replaced.
     *
     * @return void
     */
    public function test_restore_featured_image(): void {
        $this->stub_content();
        Functions\when( 'wp_save_post_revision' )->justReturn( 0 );

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( 5 );
        $this->thumbnail = 30;
        $snapshot->record_result( 5, $this->content );

        $this->assertTrue( $snapshot->restore( 5 ) );
        $this->assertSame( 0, $this->thumbnail );

        $this->thumbnail = 12;
        $snapshot->capture( 5 );
        $this->thumbnail = 30;
        $snapshot->record_result( 5, $this->content );

        $this->assertTrue( $snapshot->restore( 5 ) );
        $this->assertSame( 12, $this->thumbnail );
    }
}
