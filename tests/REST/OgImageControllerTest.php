<?php
/**
 * Tests for OgImageController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\OgImage\OgImageAiBackground;
use StatuteSeo\Cloud\OgImage\OgImageBackground;
use StatuteSeo\Cloud\OgImage\OgImagePreviewService;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Multilingual\ProviderInterface;
use StatuteSeo\Multilingual\ProviderRegistry;
use StatuteSeo\REST\OgImageController;
use StatuteSeo\Writing\ImageContextBuilder;
use StatuteSeo\Writing\ImageHouseStyle;
use StatuteSeo\Writing\ImageSideloader;
use StatuteSeo\Writing\ProductContext;
use WP_Error;
use WP_Post;
use WP_REST_Request;

/**
 * Social image routes: status codes, cloud error mapping and permissions.
 *
 * @covers \StatuteSeo\REST\OgImageController
 * @since 1.0.0
 */
class OgImageControllerTest extends TestCase {

    /**
     * Post meta by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Transients by key.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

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
        Functions\when( '__' )->returnArg();
        $this->meta       = array();
        $this->transients = array();
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                unset( $this->meta[ $id ][ $key ] );
                return true;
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
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        ProviderRegistry::reset();
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A controller whose service returns the given result for a plain gradient preview of post 5.
     *
     * @since 1.0.0
     *
     * @param mixed $result Service result.
     *
     * @return OgImageController Controller.
     */
    private function controller_returning( $result ): OgImageController {
        $previews = Mockery::mock( OgImagePreviewService::class );
        $previews->shouldReceive( 'preview' )->once()->with( 5, 'plain', 'gradient' )->andReturn( $result );

        return $this->controller_with( null, null, $previews );
    }

    /**
     * A request for post 5.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Request Request.
     */
    private function request(): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'post_id', 5 );
        $request->set_param( 'background', 'plain' );
        $request->set_param( 'template', 'gradient' );
        return $request;
    }

    /**
     * A ready preview answers 200 with the image.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ready_image_is_200(): void {
        $ready = array(
            'status'     => 'ready',
            'url'        => 'https://cloud.example/a.jpg',
            'background' => 'plain',
            'template'   => 'gradient',
        );

        $response = $this->controller_returning( $ready )->preview( $this->request() );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $ready, $response->get_data() );
    }

    /**
     * A plan gate becomes `plan_required` with the upgrade call to action.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_plan_gate_maps_to_upgrade(): void {
        $error = new WP_Error(
            'upgrade_required',
            'Upgrade',
            array(
                'status'        => 426,
                'code'          => 'plan_upgrade_required',
                'current_plan'  => 'free',
                'required_plan' => 'starter',
            )
        );

        $response = $this->controller_returning( $error )->preview( $this->request() );
        $data     = $response->get_data();

        $this->assertSame( 426, $response->get_status() );
        $this->assertSame( 'plan_required', $data['code'] );
        $this->assertSame( 'upgrade', $data['cta'] );
        $this->assertSame( 'starter', $data['required_plan'] );
    }

    /**
     * Credits exhausted becomes `insufficient_credits`.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_credits_exhausted_maps_to_top_up(): void {
        $error = new WP_Error(
            'api_error',
            'Insufficient credits',
            array(
                'status'         => 429,
                'code'           => 'credits_exhausted',
                'credit_balance' => 0,
            )
        );

        $response = $this->controller_returning( $error )->preview( $this->request() );

        $this->assertSame( 402, $response->get_status() );
        $this->assertSame( 'insufficient_credits', $response->get_data()['code'] );
    }

    /**
     * Generating needs both editing the post and uploading files; anyone else is told who can.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_generate_needs_edit_post_and_upload_files(): void {
        $caps = array( 'edit_post' => true );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ) use ( &$caps ) {
                return ! empty( $caps[ $cap ] );
            }
        );
        Functions\when( 'rest_authorization_required_code' )->justReturn( 403 );
        $controller = new OgImageController();

        $denied = $controller->can_generate( $this->request() );
        $this->assertInstanceOf( WP_Error::class, $denied );
        $this->assertSame( 'rest_forbidden', $denied->get_error_code() );
        $this->assertSame( 'Only users who can edit this post and upload files can generate its social image. Ask an editor or a site administrator to generate it.', $denied->get_error_message() );
        $this->assertSame( array( 'status' => 403 ), $denied->get_error_data() );

        $caps['upload_files'] = true;
        $this->assertTrue( $controller->can_generate( $this->request() ) );

        $no_post = new WP_REST_Request();
        $no_post->set_param( 'post_id', 0 );
        $this->assertInstanceOf( WP_Error::class, $controller->can_generate( $no_post ) );
    }

    /**
     * Changing the site defaults needs the same permission as the other AI settings.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_defaults_needs_the_settings_capability_or_manage_options(): void {
        $caps = array( 'edit_posts' => true );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ) use ( &$caps ) {
                return ! empty( $caps[ $cap ] );
            }
        );
        $controller = new OgImageController();

        $this->assertFalse( $controller->can_save_defaults() );

        $caps['statute_seo_settings'] = true;
        $this->assertTrue( $controller->can_save_defaults() );

        $caps = array( 'manage_options' => true );
        $this->assertTrue( $controller->can_save_defaults() );
    }

    /**
     * Saving defaults returns the saved values and whether the user may edit them.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_defaults_returns_saved_values_and_can_edit(): void {
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ) {
                return 'statute_seo_settings' === $cap;
            }
        );
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\expect( 'update_option' )->once();
        $request = new WP_REST_Request();
        $request->set_json_params(
            array(
                'template'      => 'minimal',
                'primary_color' => '#ABCDEF',
            )
        );

        $data = ( new OgImageController() )->save_defaults( $request )->get_data();

        $this->assertSame( 'minimal', $data['template'] );
        $this->assertSame( '#abcdef', $data['primary_color'] );
        $this->assertTrue( $data['can_edit'] );
        $this->assertSame( array( 'gradient', 'minimal' ), $data['templates'] );
    }

    /**
     * A controller whose seams return the given service, background and AI background.
     *
     * @since 1.0.0
     *
     * @param OgImageService|null        $service  Service, or null when it must not be used.
     * @param OgImageAiBackground|null   $ai       AI background maker, or null when it must not be used.
     * @param OgImagePreviewService|null $previews Preview service, or null when it must not be used.
     *
     * @return OgImageController Controller.
     */
    private function controller_with( ?OgImageService $service, ?OgImageAiBackground $ai = null, ?OgImagePreviewService $previews = null ): OgImageController {
        return new class( $service, $ai, $previews ) extends OgImageController {

            /**
             * Service.
             *
             * @var OgImageService|null
             */
            private $service_double;

            /**
             * AI background maker.
             *
             * @var OgImageAiBackground|null
             */
            private $ai_double;

            /**
             * Preview service.
             *
             * @var OgImagePreviewService|null
             */
            private $previews_double;

            /**
             * Constructor.
             *
             * @param OgImageService|null        $service  Service.
             * @param OgImageAiBackground|null   $ai       AI background maker.
             * @param OgImagePreviewService|null $previews Preview service.
             */
            public function __construct( $service, $ai, $previews ) {
                $this->service_double  = $service;
                $this->ai_double       = $ai;
                $this->previews_double = $previews;
            }

            /**
             * The preview service.
             *
             * @return OgImagePreviewService Preview service.
             */
            protected function previews(): OgImagePreviewService {
                return $this->previews_double;
            }

            /**
             * The service.
             *
             * @return OgImageService Service.
             */
            protected function service(): OgImageService {
                return $this->service_double;
            }

            /**
             * The background choice.
             *
             * @return OgImageBackground Background choice.
             */
            protected function background(): OgImageBackground {
                return new OgImageBackground();
            }

            /**
             * The AI background maker.
             *
             * @return OgImageAiBackground AI background maker.
             */
            protected function ai_background(): OgImageAiBackground {
                return $this->ai_double;
            }
        };
    }

    /**
     * A preview saves no background or template for the post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_preview_saves_no_choice(): void {
        $this->controller_returning( array( 'status' => 'ready' ) )->preview( $this->request() );

        $this->assertSame( array(), $this->meta );
    }

    /**
     * Use answers with the image in the Media Library; Discard drops the preview.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_use_and_discard_go_to_the_service(): void {
        $used     = array(
            'status'        => 'ready',
            'attachment_id' => 7,
            'url'           => 'https://site.example/a.jpg',
            'width'         => 1200,
            'height'        => 630,
            'applied'       => array( 'facebook', 'twitter' ),
        );
        $previews = Mockery::mock( OgImagePreviewService::class );
        $previews->shouldReceive( 'use_preview' )->once()->with( 5 )->andReturn( $used );
        $previews->shouldReceive( 'discard' )->once()->with( 5 );
        $controller = $this->controller_with( null, null, $previews );

        $this->assertSame( $used, $controller->use_preview( $this->request() )->get_data() );
        $this->assertSame( array( 'discarded' => true ), $controller->discard_preview( $this->request() )->get_data() );
    }

    /**
     * Using without a ready preview is a 409.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_use_without_a_ready_preview_is_409(): void {
        $previews = Mockery::mock( OgImagePreviewService::class );
        $previews->shouldReceive( 'use_preview' )->once()->andReturn( new WP_Error( 'og_image_no_preview', 'Create one first.', array( 'status' => 409 ) ) );

        $this->assertSame( 409, $this->controller_with( null, null, $previews )->use_preview( $this->request() )->get_status() );
    }

    /**
     * A queued render answers 200 with its status.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queued_render_is_200(): void {
        $queued = array(
            'status'      => 'queued',
            'job_id'      => 'j1',
            'eta_seconds' => 5,
        );

        $response = $this->controller_returning( $queued )->preview( $this->request() );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'queued', $response->get_data()['status'] );
        $this->assertSame( $queued, $response->get_data() );
    }

    /**
     * The state holds the preview and the latest render without internals, the design, the images and the fields.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_state_returns_render_background_images_and_fields(): void {
        $this->meta[5] = array(
            OgImageBackground::CHOICE_META => 'ai',
            OgImageBackground::AI_META     => '33',
            '_statute_seo_facebook_image'  => 'https://site.example/fb.png',
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'get_post_type' )->justReturn( 'attachment' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 12 );
        Functions\when( 'get_option' )->justReturn( array( 'template' => 'minimal' ) );
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'get_the_post_thumbnail_url' )->justReturn( 'https://site.example/featured-300.jpg' );
        Functions\when( 'wp_get_attachment_image_url' )->justReturn( 'https://site.example/bg-300.jpg' );
        $service  = Mockery::mock( OgImageService::class );
        $previews = Mockery::mock( OgImagePreviewService::class );
        $previews->shouldReceive( 'check' )->once()->with( 5 )->andReturn(
            array(
                'status'     => 'ready',
                'job_id'     => 'p1',
                'hash'       => 'def',
                'url'        => 'https://cloud.example/p.jpg',
                'background' => 'plain',
                'template'   => 'minimal',
                'message'    => '',
            )
        );
        $service->shouldReceive( 'check' )->once()->with( 5 )->andReturn(
            array(
                'status'        => 'completed',
                'job_id'        => 'j1',
                'hash'          => 'abc',
                'message'       => '',
                'attachment_id' => 40,
                'url'           => 'https://site.example/og.png',
                'at'            => 123,
            )
        );
        $request = new WP_REST_Request();
        $request->set_param( 'post_id', 5 );

        $response = $this->controller_with( $service, null, $previews )->get_state( $request );
        $data     = $response->get_data();

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'preview', 'render', 'background', 'template', 'site_template', 'featured_url', 'ai_background', 'fields', 'chosen' ), array_keys( $data ) );
        $this->assertSame(
            array(
                'status'     => 'ready',
                'url'        => 'https://cloud.example/p.jpg',
                'background' => 'plain',
                'template'   => 'minimal',
                'message'    => '',
            ),
            $data['preview']
        );
        $this->assertSame( 'overlay', $data['template'] );
        $this->assertSame( 'minimal', $data['site_template'] );
        $this->assertSame( array( 'facebook' ), $data['chosen'], 'A Facebook image URL without a generated attachment was set by the owner.' );
        $this->assertSame(
            array(
                'status'        => 'completed',
                'message'       => '',
                'attachment_id' => 40,
                'url'           => 'https://site.example/og.png',
            ),
            $data['render']
        );
        $this->assertSame( 'ai', $data['background'] );
        $this->assertSame( 'https://site.example/featured-300.jpg', $data['featured_url'] );
        $this->assertSame(
            array(
                'attachment_id' => 33,
                'url'           => 'https://site.example/bg-300.jpg',
            ),
            $data['ai_background']
        );
        $this->assertSame(
            array(
                '_statute_seo_facebook_image'    => 'https://site.example/fb.png',
                '_statute_seo_facebook_image_id' => '',
                '_statute_seo_twitter_image'     => '',
                '_statute_seo_twitter_image_id'  => '',
            ),
            $data['fields']
        );
    }

    /**
     * Without a render or an AI background the state says so.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_state_without_render_or_ai_background(): void {
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'get_the_post_thumbnail_url' )->justReturn( false );
        $service  = Mockery::mock( OgImageService::class );
        $previews = Mockery::mock( OgImagePreviewService::class );
        $previews->shouldReceive( 'check' )->once()->with( 5 )->andReturn( null );
        $service->shouldReceive( 'check' )->once()->with( 5 )->andReturn( null );
        $request = new WP_REST_Request();
        $request->set_param( 'post_id', 5 );

        $data = $this->controller_with( $service, null, $previews )->get_state( $request )->get_data();

        $this->assertNull( $data['preview'] );
        $this->assertNull( $data['render'] );
        $this->assertSame( 'plain', $data['background'] );
        $this->assertSame( 'gradient', $data['template'] );
        $this->assertSame( array(), $data['chosen'] );
        $this->assertSame( '', $data['featured_url'] );
        $this->assertNull( $data['ai_background'] );
    }

    /**
     * An AI background is answered with its attachment and URL.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_make_background_returns_the_new_background(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'get_base_url' )->andReturn( 'https://api.statuteseo.com' );
        $api->shouldReceive( 'generate_images' )->once()->andReturn(
            array(
                'images' => array(
                    array( 'url' => 'https://api.statuteseo.com/v1/images/2026111512/123e4567-e89b-12d3-a456-426614174000.jpg?expires=1900000000&signature=abc' ),
                ),
            )
        );
        $sideloader = Mockery::mock( ImageSideloader::class );
        $sideloader->shouldReceive( 'sideload' )->once()->andReturn( 77 );
        $this->stub_post_for_background();
        Functions\when( 'wp_get_attachment_image_url' )->justReturn( 'https://site.example/bg-300.jpg' );
        $controller = $this->controller_with( null, new OgImageAiBackground( $api, $sideloader, new OgImageBackground(), new ImageContextBuilder( new ProductContext() ), new ImageHouseStyle() ) );

        $response = $controller->make_background( $this->request() );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame(
            array(
                'attachment_id' => 77,
                'url'           => 'https://site.example/bg-300.jpg',
            ),
            $response->get_data()
        );
    }

    /**
     * A cloud error of the background request goes through the error mapper.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_make_background_maps_a_cloud_error(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'generate_images' )->once()->andReturn( new WP_Error( 'api_error', 'No credits', array( 'status' => 402 ) ) );
        $sideloader = Mockery::mock( ImageSideloader::class );
        $sideloader->shouldNotReceive( 'sideload' );
        $this->stub_post_for_background();
        $controller = $this->controller_with( null, new OgImageAiBackground( $api, $sideloader, new OgImageBackground(), new ImageContextBuilder( new ProductContext() ), new ImageHouseStyle() ) );

        $response = $controller->make_background( $this->request() );

        $this->assertSame( 402, $response->get_status() );
        $this->assertSame( 'insufficient_credits', $response->get_data()['code'] );
        $this->assertSame( 'top_up', $response->get_data()['cta'] );
    }

    /**
     * Making a background also needs the AI images capability: the optimizer role or an administrator.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_make_background_needs_the_optimizer_capability_or_manage_options(): void {
        $caps = array(
            'edit_post'    => true,
            'upload_files' => true,
        );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ) use ( &$caps ) {
                return ! empty( $caps[ $cap ] );
            }
        );
        Functions\when( 'rest_authorization_required_code' )->justReturn( 403 );
        $controller = new OgImageController();

        $denied = $controller->can_make_background( $this->request() );
        $this->assertInstanceOf( WP_Error::class, $denied );
        $this->assertSame( 'rest_forbidden', $denied->get_error_code() );
        $this->assertSame( array( 'status' => 403 ), $denied->get_error_data() );

        $caps['statute_seo_optimizer'] = true;
        $this->assertTrue( $controller->can_make_background( $this->request() ) );

        $caps = array(
            'edit_post'      => true,
            'upload_files'   => true,
            'manage_options' => true,
        );
        $this->assertTrue( $controller->can_make_background( $this->request() ) );
    }

    /**
     * A user who cannot edit the post is denied even with the optimizer capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_make_background_denies_a_user_who_cannot_edit_the_post(): void {
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ) {
                return 'statute_seo_optimizer' === $cap || 'upload_files' === $cap;
            }
        );
        Functions\when( 'rest_authorization_required_code' )->justReturn( 403 );

        $this->assertInstanceOf( WP_Error::class, ( new OgImageController() )->can_make_background( $this->request() ) );
    }

    /**
     * A background already being made answers 409 og_background_busy and does not call Statute Cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_make_background_busy_is_409(): void {
        $this->transients['statute_seo_og_background_5'] = 1;
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'generate_images' );
        $sideloader = Mockery::mock( ImageSideloader::class );
        $this->stub_post_for_background();
        $controller = $this->controller_with( null, new OgImageAiBackground( $api, $sideloader, new OgImageBackground(), new ImageContextBuilder( new ProductContext() ), new ImageHouseStyle() ) );

        $response = $controller->make_background( $this->request() );

        $this->assertSame( 409, $response->get_status() );
        $this->assertSame( 'og_background_busy', $response->get_data()['code'] );
    }

    /**
     * Stub what the AI background maker reads: post 5, its meta and the post language.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function stub_post_for_background(): void {
        $post = new WP_Post(
            (object) array(
                'ID'           => 5,
                'post_title'   => 'Coffee',
                'post_excerpt' => 'Beans.',
                'post_content' => '',
                'post_type'    => 'post',
            )
        );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return $fallback;
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        $provider = Mockery::mock( ProviderInterface::class );
        $provider->shouldReceive( 'get_slug' )->andReturn( 'stub' );
        $provider->shouldReceive( 'get_translations' )->andReturn( array() );
        ProviderRegistry::reset();
        Functions\when( 'apply_filters' )->alias(
            function ( $hook, $value ) use ( $provider ) {
                return 'statute_seo_multilingual_active_provider' === $hook ? $provider : $value;
            }
        );
    }
}
