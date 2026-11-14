<?php
/**
 * Tests for the draft meta values the audit preview endpoint feeds the audit.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ContentController;
use WP_REST_Request;

/**
 * WordPress reads a single meta value as the first element of what the
 * get_post_metadata filter returns. The preview returned an array override,
 * such as an empty list, unwrapped for single reads, so WordPress read index 0
 * of it and warned. The override must always come back wrapped in an array.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\ContentController
 */
class AuditPreviewMetaOverrideTest extends TestCase {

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
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Single and multiple reads of an overridden key both get the override wrapped in an array.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_overrides_are_wrapped_for_single_and_multiple_reads(): void {
        $filter = null;
        Filters\expectAdded( 'get_post_metadata' )->once()->with(
            Mockery::on(
                static function ( $callback ) use ( &$filter ) {
                    $filter = $callback;
                    return is_callable( $callback );
                }
            ),
            10,
            3
        );

        $results = array();
        $engine  = Mockery::mock( 'overload:StatuteSeo\Audit\AuditEngine' );
        $engine->shouldReceive( 'run_quick_audit' )->andReturnUsing(
            static function () use ( &$results, &$filter ) {
                $results['single_array'] = $filter( null, 5, '_statute_seo_focus_keywords', true );
                $results['single_text']  = $filter( null, 5, '_statute_seo_title', true );
                $results['multiple']     = $filter( null, 5, '_statute_seo_title', false );
                $results['other_key']    = $filter( null, 5, '_other', true );
                $results['other_post']   = $filter( null, 6, '_statute_seo_title', true );

                return array( 'score' => 50 );
            }
        );

        Functions\when( 'get_post' )->justReturn( (object) array( 'ID' => 5 ) );

        $request = Mockery::mock( WP_REST_Request::class );
        $request->shouldReceive( 'get_param' )->with( 'id' )->andReturn( 5 );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'overrides' => array(
                    '_statute_seo_focus_keywords' => array(),
                    '_statute_seo_title'          => 'Draft title',
                ),
            )
        );

        ( new ContentController() )->audit_preview( $request );

        $this->assertSame( array( array() ), $results['single_array'] );
        $this->assertSame( array( 'Draft title' ), $results['single_text'] );
        $this->assertSame( array( 'Draft title' ), $results['multiple'] );
        $this->assertNull( $results['other_key'] );
        $this->assertNull( $results['other_post'] );
    }
}
