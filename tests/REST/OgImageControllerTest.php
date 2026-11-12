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
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\REST\OgImageController;
use WP_Error;
use WP_REST_Request;

/**
 * Social image routes: status codes, cloud error mapping and permissions.
 *
 * @covers \StatuteSeo\REST\OgImageController
 * @since 1.0.0
 */
class OgImageControllerTest extends TestCase {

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
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A controller whose service returns the given result for post 5.
     *
     * @since 1.0.0
     *
     * @param mixed $result Service result.
     *
     * @return OgImageController Controller.
     */
    private function controller_returning( $result ): OgImageController {
        $service = Mockery::mock( OgImageService::class );
        $service->shouldReceive( 'generate' )->once()->with( 5 )->andReturn( $result );

        return new class( $service ) extends OgImageController {

            /**
             * Service mock.
             *
             * @var OgImageService
             */
            private $mock;

            /**
             * Constructor.
             *
             * @param OgImageService $mock Service mock.
             */
            public function __construct( $mock ) {
                $this->mock = $mock;
            }

            /**
             * The service mock.
             *
             * @return OgImageService Service.
             */
            protected function service(): OgImageService {
                return $this->mock;
            }
        };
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
        return $request;
    }

    /**
     * A ready image answers 200 with the attachment.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ready_image_is_200(): void {
        $ready = array(
            'status'        => 'ready',
            'attachment_id' => 7,
            'url'           => 'https://site.example/a.png',
            'width'         => 1200,
            'height'        => 630,
        );

        $response = $this->controller_returning( $ready )->generate( $this->request() );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $ready, $response->get_data() );
    }

    /**
     * A render still running answers 202.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rendering_is_202(): void {
        $response = $this->controller_returning(
            array(
                'status'      => 'rendering',
                'retry_after' => 10,
            )
        )->generate( $this->request() );

        $this->assertSame( 202, $response->get_status() );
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

        $response = $this->controller_returning( $error )->generate( $this->request() );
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

        $response = $this->controller_returning( $error )->generate( $this->request() );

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
     * Saving defaults is for administrators; the answer says whether the user may edit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_defaults_returns_saved_values_and_can_edit(): void {
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ) {
                return 'manage_options' === $cap;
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
        $this->assertSame( array( 'gradient', 'overlay', 'minimal' ), $data['templates'] );
    }
}
