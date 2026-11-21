<?php
/**
 * Tests for LazyChecksController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\LazyChecksController;
use StatuteSeo\Services\LazyEvaluationEngine;
use WP_Error;
use WP_REST_Response;

/**
 * LazyChecksController test suite.
 *
 * @covers \StatuteSeo\REST\LazyChecksController
 */
class LazyChecksControllerTest extends TestCase {

    /**
     * Initialize Brain\Monkey and stub the WP helpers used by the controller.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey and Mockery between tests.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * The single POST route registers under the statute-seo/v1 namespace.
     *
     * @return void
     */
    public function test_register_routes_registers_checks_page_endpoint(): void {
        $controller = new LazyChecksController( Mockery::mock( LazyEvaluationEngine::class ) );

        $registered = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $rest_namespace, $route, $args ) use ( &$registered ) {
                $registered[] = array(
                    'namespace' => $rest_namespace,
                    'route'     => $route,
                    'methods'   => $args['methods'] ?? '',
                );
            }
        );

        $controller->register_routes();

        $this->assertCount( 1, $registered );
        $this->assertSame( 'statute-seo/v1', $registered[0]['namespace'] );
        $this->assertSame( '/checks/page', $registered[0]['route'] );
        $this->assertSame( 'POST', $registered[0]['methods'] );
    }

    /**
     * Missing or empty post_ids returns a 400 WP_Error.
     *
     * @return void
     */
    public function test_evaluate_page_rejects_empty_post_ids(): void {
        $engine = Mockery::mock( LazyEvaluationEngine::class );
        $engine->shouldNotReceive( 'summarize_many' );

        $request = Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'post_ids' )->andReturn( array() );

        $controller = new LazyChecksController( $engine );
        $result     = $controller->evaluate_page( $request );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'statute_seo_invalid_post_ids', $result->get_error_code() );
        $this->assertSame( 400, $result->get_error_data()['status'] );
    }

    /**
     * Valid payload returns a 200 response keyed by post_id.
     *
     * PHP coerces numeric-string array keys to integers; json_encode then
     * serializes a non-sequential int-keyed array to a JSON object with
     * string keys, which is the wire-level contract.
     *
     * @return void
     */
    public function test_evaluate_page_returns_int_keyed_payload(): void {
        $engine = Mockery::mock( LazyEvaluationEngine::class );
        $engine->shouldReceive( 'summarize_many' )
            ->once()
            ->with( array( 10, 22 ) )
            ->andReturn(
                array(
                    10 => array(
                        'score'      => 78,
                        'band'       => 'good',
                        'label'      => 'Good',
                        'goodChecks' => 28,
                        'fairChecks' => 8,
                        'badChecks'  => 4,
                        'audited_at' => '2026-05-16 14:30:00',
                        'can_edit'   => true,
                    ),
                    22 => array(
                        'score'      => null,
                        'band'       => 'no-data',
                        'label'      => 'No data',
                        'goodChecks' => 0,
                        'fairChecks' => 0,
                        'badChecks'  => 0,
                        'audited_at' => null,
                        'can_edit'   => false,
                    ),
                )
            );

        $request = Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'post_ids' )->andReturn( array( 10, 22 ) );

        $controller = new LazyChecksController( $engine );
        $result     = $controller->evaluate_page( $request );

        $this->assertInstanceOf( WP_REST_Response::class, $result );
        $this->assertSame( 200, $result->get_status() );
        $data = $result->get_data();
        $this->assertSame( array( 10, 22 ), array_keys( $data ) );
        $this->assertSame( 78, $data[10]['score'] );
        $this->assertNull( $data[22]['score'] );
    }

    /**
     * A role that can edit only KB articles passes, through the KB article type's own edit capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_allows_kb_only_role(): void {
        $this->stub_tracked_types( array( 'edit_licensio_articles' ) );

        $controller = new LazyChecksController( Mockery::mock( LazyEvaluationEngine::class ) );
        $this->assertTrue( $controller->check_permission( Mockery::mock( 'WP_REST_Request' ) ) );
    }

    /**
     * A user who can edit posts passes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_allows_user_with_edit_posts(): void {
        $this->stub_tracked_types( array( 'edit_posts' ) );

        $controller = new LazyChecksController( Mockery::mock( LazyEvaluationEngine::class ) );
        $this->assertTrue( $controller->check_permission( Mockery::mock( 'WP_REST_Request' ) ) );
    }

    /**
     * A subscriber, or an anonymous user, who can edit no tracked post type is refused.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_denies_user_who_can_edit_no_tracked_type(): void {
        $this->stub_tracked_types( array( 'read' ) );

        $controller = new LazyChecksController( Mockery::mock( LazyEvaluationEngine::class ) );
        $this->assertFalse( $controller->check_permission( Mockery::mock( 'WP_REST_Request' ) ) );
    }

    /**
     * Track posts, pages and KB articles, each with its own edit capability, and grant the given capabilities.
     *
     * @since 1.0.0
     *
     * @param string[] $caps Capabilities the current user has.
     *
     * @return void
     */
    private function stub_tracked_types( array $caps ): void {
        $edit_caps = array(
            'post'             => 'edit_posts',
            'page'             => 'edit_pages',
            'licensio_article' => 'edit_licensio_articles',
        );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_kses_post' )->returnArg();
        Functions\when( 'post_type_exists' )->justReturn( true );
        Functions\when( 'get_option' )->justReturn(
            array( 'optimization' => array( 'post_types' => array_keys( $edit_caps ) ) )
        );
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $type ) use ( $edit_caps ) {
                return (object) array( 'cap' => (object) array( 'edit_posts' => $edit_caps[ $type ] ) );
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) use ( $caps ) {
                return in_array( $cap, $caps, true );
            }
        );
    }
}
