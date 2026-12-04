<?php
namespace StatuteSeo\Tests\REST;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\REST\ImportExportController;
use StatuteSeo\Settings;

/**
 * Tests for ImportExportController.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\ImportExportController
 */
class ImportExportControllerTest extends TestCase {

    /**
     * Set up Brain Monkey and the WordPress function stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
        Functions\when( 'post_type_exists' )->justReturn( true );
        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }
    }

    /**
     * Build a request mock that carries a valid REST nonce header.
     *
     * @since 1.0.0
     *
     * @return \Mockery\MockInterface
     */
    private function make_request_with_nonce(): \Mockery\MockInterface {
        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_header' )->with( 'x_wp_nonce' )->andReturn( 'valid-nonce' );
        return $request;
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Register routes registers export and import.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_routes_registers_export_and_import(): void {
        $controller = new ImportExportController();

        $registered = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $namespace, $route, $args ) use ( &$registered ) {
                $registered[] = array(
                    'namespace' => $namespace,
                    'route'     => $route,
                    'methods'   => $args['methods'] ?? '',
                );
            }
        );

        $controller->register_routes();

        $routes = array_column( $registered, 'route' );
        $this->assertContains( '/settings/export', $routes );
        $this->assertContains( '/settings/import', $routes );
    }

    /**
     * Check permission allows statute seo settings cap.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_allows_statute_seo_settings_cap(): void {
        Functions\expect( 'current_user_can' )
            ->once()
            ->with( 'statute_seo_settings' )
            ->andReturn( true );

        $controller = new ImportExportController();
        $request    = $this->make_request_with_nonce();

        $this->assertTrue( $controller->check_permission( $request ) );
    }

    /**
     * Check permission denies when no caps.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_denies_when_no_caps(): void {
        Functions\when( 'current_user_can' )->justReturn( false );

        $controller = new ImportExportController();
        $request    = $this->make_request_with_nonce();

        $this->assertFalse( $controller->check_permission( $request ) );
    }

    /**
     * Check permission denies when nonce missing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_denies_when_nonce_missing(): void {
        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_header' )->with( 'x_wp_nonce' )->andReturn( null );

        $controller = new ImportExportController();

        $this->assertFalse( $controller->check_permission( $request ) );
    }

    /**
     * Check permission denies when nonce invalid.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_denies_when_nonce_invalid(): void {
        Functions\when( 'wp_verify_nonce' )->justReturn( false );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_header' )->with( 'x_wp_nonce' )->andReturn( 'bad-nonce' );

        $controller = new ImportExportController();

        $this->assertFalse( $controller->check_permission( $request ) );
    }

    /**
     * Export returns envelope with marker and metadata.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_export_returns_envelope_with_marker_and_metadata(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn( array() );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'groups' )->andReturn( '' );

        $controller = new ImportExportController();
        $response   = $controller->export( $request );

        $data = $response->get_data();
        $this->assertTrue( $data['statute_seo_export'] );
        $this->assertSame( '1.0.0', $data['version'] );
        $this->assertArrayNotHasKey( 'wp_version', $data );
        $this->assertArrayHasKey( 'exported_at', $data );
        $this->assertIsArray( $data['settings'] );
        $this->assertArrayHasKey( 'optimization', $data['settings'] );
    }

    /**
     * Export filters by groups param.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_export_filters_by_groups_param(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn( array() );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'groups' )->andReturn( 'optimization, titles' );

        $controller = new ImportExportController();
        $response   = $controller->export( $request );

        $data = $response->get_data();
        $this->assertSame(
            array( 'optimization', 'titles' ),
            array_keys( $data['settings'] )
        );
    }

    /**
     * Export omits password fields.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_export_omits_password_fields(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn(
            array(
                'instant_indexing' => array(
                    'enabled' => true,
                    'api_key' => 'secret-value',
                ),
            )
        );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'groups' )->andReturn( 'instant_indexing' );

        $controller = new ImportExportController();
        $response   = $controller->export( $request );

        $settings = $response->get_data()['settings'];
        $this->assertArrayHasKey( 'instant_indexing', $settings );
        $this->assertArrayNotHasKey( 'api_key', $settings['instant_indexing'] );
        $this->assertArrayHasKey( 'enabled', $settings['instant_indexing'] );
    }

    /**
     * Import rejects missing marker.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_rejects_missing_marker(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn( array( 'settings' => array() ) );
        $request->shouldReceive( 'get_body_params' )->andReturn( array() );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $this->assertSame( 400, $response->get_status() );
        $this->assertFalse( $response->get_data()['success'] );
    }

    /**
     * A file with no settings but data another feature imports through the import filter is accepted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_accepts_data_imported_through_the_filter(): void {
        $body    = array(
            'statute_seo_export' => true,
            'settings'           => array(),
            'ai_templates'       => array( array( 'name' => 'x' ) ),
        );
        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn( $body );
        $request->shouldReceive( 'get_body_params' )->andReturn( array() );
        Functions\when( 'apply_filters' )->alias(
            static function ( $hook, $value, $file = null ) use ( $body ) {
                if ( 'statute_seo_settings_import' === $hook && $file === $body ) {
                    return array(
                        'imported_groups' => array( 'ai_templates' ),
                        'warnings'        => array( 'one skipped' ),
                    );
                }
                return $value;
            }
        );

        $response = ( new ImportExportController() )->import( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'ai_templates' ), $response->get_data()['imported_groups'] );
        $this->assertSame( array( 'one skipped' ), $response->get_data()['warnings'] );
    }

    /**
     * Import rejects non array body.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_rejects_non_array_body(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn( null );
        $request->shouldReceive( 'get_body_params' )->andReturn( null );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $this->assertSame( 400, $response->get_status() );
    }

    /**
     * Import rejects missing settings object.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_rejects_missing_settings_object(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array( 'statute_seo_export' => true )
        );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $this->assertSame( 400, $response->get_status() );
    }

    /**
     * Import skips unknown groups with warning.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_skips_unknown_groups_with_warning(): void {
        // An admin, who may import every settings group.
        Functions\when( 'current_user_can' )->justReturn( true );

        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'statute_seo_export' => true,
                'settings'           => array(
                    'optimization'    => array( 'post_types' => array( 'post' ) ),
                    'totally_made_up' => array( 'foo' => 'bar' ),
                ),
            )
        );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $data = $response->get_data();
        $this->assertTrue( $data['success'] );
        $this->assertSame( array( 'optimization' ), $data['imported_groups'] );
        $this->assertNotEmpty( $data['warnings'] );
    }

    /**
     * Build an import request for the redirections, modules, optimization and AI settings groups.
     *
     * @since 1.0.0
     *
     * @return \Mockery\MockInterface
     */
    private function make_site_wide_import_request(): \Mockery\MockInterface {
        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'statute_seo_export' => true,
                'settings'           => array(
                    'redirections' => array( 'enabled' => false ),
                    'modules'      => array( 'enabled' => array( 'sitemap' ) ),
                    'optimization' => array( 'post_types' => array( 'post' ) ),
                    'content_ai'   => array( 'creativity' => 'conservative' ),
                ),
            )
        );
        return $request;
    }

    /**
     * Users without manage_options import only the AI page groups and get a warning for every other group.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_skips_site_wide_groups_without_manage_options(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) {
                return 'statute_seo_settings' === $cap;
            }
        );

        $data = ( new ImportExportController() )->import( $this->make_site_wide_import_request() )->get_data();

        $this->assertTrue( $data['success'] );
        $this->assertSame( array( 'content_ai' ), $data['imported_groups'] );
        $this->assertContains( 'Skipped redirections: only administrators can change it.', $data['warnings'] );
        $this->assertContains( 'Skipped modules: only administrators can change it.', $data['warnings'] );
        $this->assertContains( 'Skipped optimization: only administrators can change it.', $data['warnings'] );
    }

    /**
     * Users without manage_options import the AI settings without the fields that have site-wide effects.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_skips_admin_only_ai_fields_without_manage_options(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        $stored = null;
        Functions\when( 'update_option' )->alias(
            static function ( $option, $value ) use ( &$stored ) {
                $stored = $value;
                return true;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) {
                return 'statute_seo_settings' === $cap;
            }
        );
        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'statute_seo_export' => true,
                'settings'           => array(
                    'content_ai' => array(
                        'creativity'               => 'conservative',
                        'generate_meta_on_publish' => true,
                        'history_retention'        => '7',
                        'suggestion_count'         => 10,
                    ),
                ),
            )
        );

        $data = ( new ImportExportController() )->import( $request )->get_data();

        $this->assertTrue( $data['success'] );
        $this->assertSame( array( 'content_ai' ), $data['imported_groups'] );
        $this->assertContains( 'Skipped content_ai.generate_meta_on_publish: only administrators can change it.', $data['warnings'] );
        $this->assertContains( 'Skipped content_ai.history_retention: only administrators can change it.', $data['warnings'] );
        $this->assertContains( 'Skipped content_ai.suggestion_count: only administrators can change it.', $data['warnings'] );
        $this->assertSame( 'conservative', $stored['content_ai']['creativity'] );
        $this->assertArrayNotHasKey( 'generate_meta_on_publish', $stored['content_ai'] );
        $this->assertArrayNotHasKey( 'history_retention', $stored['content_ai'] );
        $this->assertArrayNotHasKey( 'suggestion_count', $stored['content_ai'] );
    }

    /**
     * Users with manage_options import every group.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_writes_site_wide_groups_with_manage_options(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_user_can' )->justReturn( true );

        $data = ( new ImportExportController() )->import( $this->make_site_wide_import_request() )->get_data();

        $this->assertTrue( $data['success'] );
        $this->assertEqualsCanonicalizing( array( 'redirections', 'modules', 'optimization', 'content_ai' ), $data['imported_groups'] );
    }

    /**
     * Import rejects scientific notation for integer field.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_rejects_scientific_notation_for_integer_field(): void {
        // An admin, who may import every settings group.
        Functions\when( 'current_user_can' )->justReturn( true );

        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'statute_seo_export' => true,
                'settings'           => array(
                    'sitemap' => array(
                        'items_per_page' => '1e5',
                    ),
                ),
            )
        );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $data = $response->get_data();
        $this->assertSame( 400, $response->get_status() );
        $this->assertNotEmpty( $data['warnings'] );
    }

    /**
     * Import skips fields with wrong type.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_skips_fields_with_wrong_type(): void {
        // An admin, who may import every settings group.
        Functions\when( 'current_user_can' )->justReturn( true );

        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'statute_seo_export' => true,
                'settings'           => array(
                    'broken_links' => array(
                        'check_external'  => true,
                        'posts_per_batch' => 'not-an-integer',
                    ),
                ),
            )
        );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $data = $response->get_data();
        $this->assertTrue( $data['success'] );
        $this->assertContains( 'broken_links', $data['imported_groups'] );
        $this->assertNotEmpty( $data['warnings'] );
    }

    /**
     * Import passes through dynamic non schema fields.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_passes_through_dynamic_non_schema_fields(): void {
        // An admin, who may import every settings group.
        Functions\when( 'current_user_can' )->justReturn( true );

        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $captured = null;
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\expect( 'update_option' )->andReturnUsing(
            function ( $key, $value ) use ( &$captured ) {
                // Other options, such as the rewrite flush flag, may be written after the settings.
                if ( Settings::OPTION_KEY === $key ) {
                    $captured = $value;
                }
                return true;
            }
        );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'statute_seo_export' => true,
                'settings'           => array(
                    'titles' => array(
                        'title_separator' => '|',
                        'pt_post_title'   => '%title% | %sitename%',
                    ),
                ),
            )
        );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $data = $response->get_data();
        $this->assertTrue( $data['success'] );
        $this->assertContains( 'titles', $data['imported_groups'] );
        $this->assertNotNull( $captured );
        $this->assertSame( '%title% | %sitename%', $captured['titles']['pt_post_title'] );
    }

    /**
     * Import rejects body exceeding max size.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_rejects_body_exceeding_max_size(): void {
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $oversized = str_repeat( 'a', ImportExportController::MAX_IMPORT_BYTES + 1 );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( $oversized );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $this->assertSame( 400, $response->get_status() );
        $this->assertFalse( $response->get_data()['success'] );
    }

    /**
     * Import returns 400 when no compatible groups.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_returns_400_when_no_compatible_groups(): void {
        // An admin, who may import every settings group.
        Functions\when( 'current_user_can' )->justReturn( true );

        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_body' )->andReturn( '' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'statute_seo_export' => true,
                'settings'           => array(
                    'unknown_group_a' => array( 'foo' => 'bar' ),
                    'unknown_group_b' => array( 'baz' => 'qux' ),
                ),
            )
        );

        $controller = new ImportExportController();
        $response   = $controller->import( $request );

        $this->assertSame( 400, $response->get_status() );
        $this->assertFalse( $response->get_data()['success'] );
    }
}
