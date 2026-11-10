<?php
/**
 * Tests for OgImageService.
 *
 * @package StatuteSeo\Tests\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\OgImage;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\OgImage\OgImageDefaults;
use StatuteSeo\Cloud\OgImage\OgImageMediaImporter;
use StatuteSeo\Cloud\OgImage\OgImageRequestBuilder;
use StatuteSeo\Cloud\OgImage\OgImageService;
use WP_Error;
use WP_Post;

/**
 * Generating a social image: cloud call, still-rendering answer and Media Library import.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageService
 * @since 1.0.0
 */
class OgImageServiceTest extends TestCase {

    /**
     * API client mock.
     *
     * @var ApiClient|Mockery\MockInterface
     */
    private $api;

    /**
     * Importer mock.
     *
     * @var OgImageMediaImporter|Mockery\MockInterface
     */
    private $importer;

    /**
     * Set up Brain\Monkey, the mocks and a post titled "Hello".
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
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'get_theme_mod' )->justReturn( 0 );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        $this->api      = Mockery::mock( ApiClient::class );
        $this->importer = Mockery::mock( OgImageMediaImporter::class );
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
     * The service under test.
     *
     * @since 1.0.0
     *
     * @return OgImageService Service.
     */
    private function service(): OgImageService {
        return new OgImageService( $this->api, new OgImageRequestBuilder(), new OgImageDefaults(), $this->importer );
    }

    /**
     * Make get_post() return a post with the given title.
     *
     * @since 1.0.0
     *
     * @param string $title Title.
     *
     * @return WP_Post The post.
     */
    private function given_post( string $title ): WP_Post {
        $post = new WP_Post(
            (object) array(
                'ID'           => 5,
                'post_title'   => $title,
                'post_excerpt' => 'Excerpt',
                'post_content' => '',
            )
        );
        Functions\when( 'get_post' )->justReturn( $post );
        return $post;
    }

    /**
     * A missing post is a 404 and the cloud is not called.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_post_is_not_found(): void {
        Functions\when( 'get_post' )->justReturn( null );
        $this->api->shouldNotReceive( 'og_image_generate' );

        $result = $this->service()->generate( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 404, $result->get_error_data()['status'] );
    }

    /**
     * A post without a title is refused before spending credits.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_without_title_is_refused(): void {
        $this->given_post( '' );
        $this->api->shouldNotReceive( 'og_image_generate' );

        $result = $this->service()->generate( 5 );

        $this->assertSame( 'og_image_no_title', $result->get_error_code() );
    }

    /**
     * A finished render is imported and returned as ready.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ready_render_is_imported(): void {
        $post = $this->given_post( 'Hello' );
        $this->api->shouldReceive( 'og_image_generate' )
            ->once()
            ->with(
                array(
                    'title'    => 'Hello',
                    'excerpt'  => 'Excerpt',
                    'template' => 'gradient',
                )
            )
            ->andReturn(
                array(
                    'url'    => 'https://cdn.example/og/abc.png',
                    'width'  => 1200,
                    'height' => 630,
                    'cached' => false,
                )
            );
        $this->importer->shouldReceive( 'import' )
            ->once()
            ->with( 'https://cdn.example/og/abc.png', $post )
            ->andReturn(
                array(
                    'attachment_id' => 77,
                    'url'           => 'https://site.example/uploads/social-image-5.png',
                    'width'         => 1200,
                    'height'        => 630,
                )
            );

        $this->assertSame(
            array(
                'status'        => 'ready',
                'attachment_id' => 77,
                'url'           => 'https://site.example/uploads/social-image-5.png',
                'width'         => 1200,
                'height'        => 630,
            ),
            $this->service()->generate( 5 )
        );
    }

    /**
     * A render still running asks the caller to retry and imports nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rendering_answer_asks_to_retry(): void {
        $this->given_post( 'Hello' );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn(
            array(
                'url'    => '',
                'status' => 'rendering',
            )
        );
        $this->importer->shouldNotReceive( 'import' );

        $this->assertSame(
            array(
                'status'      => 'rendering',
                'retry_after' => OgImageService::RETRY_AFTER,
            ),
            $this->service()->generate( 5 )
        );
    }

    /**
     * Cloud errors keep their code and data for CloudErrorMapper.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_error_passes_through(): void {
        $this->given_post( 'Hello' );
        $error = new WP_Error(
            'upgrade_required',
            'Upgrade',
            array(
                'status' => 426,
                'code'   => 'plan_upgrade_required',
            )
        );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn( $error );

        $this->assertSame( $error, $this->service()->generate( 5 ) );
    }

    /**
     * An image the cloud could not fetch gets a message that says what to do.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unsafe_image_error_is_explained(): void {
        $this->given_post( 'Hello' );
        $data = array(
            'status' => 400,
            'code'   => 'unsafe_image_url',
        );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn( new WP_Error( 'api_error', 'A supplied image URL was rejected as unsafe.', $data ) );

        $result = $this->service()->generate( 5 );

        $this->assertSame( 'api_error', $result->get_error_code() );
        $this->assertStringContainsString( 'publicly reachable', $result->get_error_message() );
        $this->assertSame( $data, $result->get_error_data() );
    }

    /**
     * A coded 502 keeps its cloud code as the error code and gets a message that says what to do.
     *
     * @since 1.0.0
     *
     * @dataProvider coded_bad_gateway_errors
     *
     * @param string $code     Cloud error code.
     * @param string $expected Text the clearer message contains.
     *
     * @return void
     */
    public function test_coded_bad_gateway_error_is_explained( string $code, string $expected ): void {
        $this->given_post( 'Hello' );
        $data = array(
            'status' => 502,
            'code'   => $code,
        );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn( new WP_Error( $code, 'Cloud message.', $data ) );

        $result = $this->service()->generate( 5 );

        $this->assertSame( $code, $result->get_error_code() );
        $this->assertStringContainsString( $expected, $result->get_error_message() );
        $this->assertSame( $data, $result->get_error_data() );
    }

    /**
     * Coded 502 errors Statute Cloud answers for a social image, with the text of their clearer message.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}> Cloud code and expected text.
     */
    public static function coded_bad_gateway_errors(): array {
        return array(
            'image fetch failed'   => array( 'image_fetch_failed', 'publicly reachable' ),
            'render failed'        => array( 'render_failed', 'could not render the social image' ),
            'other render failure' => array( 'og_image_failed', 'could not render the social image' ),
        );
    }

    /**
     * A cloud without the social image endpoint reports the tool as not available yet.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_endpoint_is_not_available(): void {
        $this->given_post( 'Hello' );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn( new WP_Error( 'api_error', 'Not Found', array( 'status' => 404 ) ) );

        $result = $this->service()->generate( 5 );

        $this->assertSame( 'not_available', $result->get_error_code() );
        $this->assertSame( 501, $result->get_error_data()['status'] );
    }
}
