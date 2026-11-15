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
use StatuteSeo\Cloud\OgImage\OgImageBackground;
use StatuteSeo\Cloud\OgImage\OgImageDefaults;
use StatuteSeo\Cloud\OgImage\OgImageFields;
use StatuteSeo\Cloud\OgImage\OgImageMediaImporter;
use StatuteSeo\Cloud\OgImage\OgImageRequestBuilder;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Cloud\OgImage\OgImageStatus;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use WP_Error;
use WP_Post;

/**
 * Asking for a social image: cached and queued renders, the webhook and the status poll.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageService
 * @covers \StatuteSeo\Cloud\OgImage\OgImageStatus
 * @covers \StatuteSeo\Cloud\OgImage\OgImageErrors
 * @covers \StatuteSeo\Cloud\OgImage\OgImageFields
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
     * The test post.
     *
     * @var WP_Post|null
     */
    private ?WP_Post $post = null;

    /**
     * Set up Brain\Monkey, the mocks, an in-memory meta and transient store and the lock table.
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
        Functions\when( 'get_bloginfo' )->justReturn( 'Site' );
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'get_theme_mod' )->justReturn( 0 );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'apply_filters' )->returnArg( 2 );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return null !== $this->post && 5 === (int) $id ? $this->post : null;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][ $key ] = $value;
                return true;
            }
        );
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
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        $this->api       = Mockery::mock( ApiClient::class );
        $this->importer  = Mockery::mock( OgImageMediaImporter::class );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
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
        return new OgImageService( $this->api, new OgImageRequestBuilder(), new OgImageDefaults(), $this->importer, new OgImageBackground(), new OgImageFields() );
    }

    /**
     * Make post 5 exist with the given title.
     *
     * @since 1.0.0
     *
     * @param string $title Title.
     *
     * @return WP_Post The post.
     */
    private function given_post( string $title ): WP_Post {
        $this->post = new WP_Post(
            (object) array(
                'ID'           => 5,
                'post_title'   => $title,
                'post_excerpt' => '',
                'post_content' => '',
            )
        );
        return $this->post;
    }

    /**
     * Make the importer return attachment 77 for a cloud URL.
     *
     * @since 1.0.0
     *
     * @param string $url Cloud URL.
     *
     * @return void
     */
    private function expect_import( string $url ): void {
        $this->importer->shouldReceive( 'import' )
            ->once()
            ->with( $url, $this->post )
            ->andReturn(
                array(
                    'attachment_id' => 77,
                    'url'           => 'https://site.example/uploads/social-image-5.jpg',
                    'width'         => 1200,
                    'height'        => 630,
                )
            );
    }

    /**
     * Make the Facebook image of post 5 the generated attachment 70 and the Twitter image an upload.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function given_generated_facebook_image(): void {
        $this->meta[5]['_statute_seo_facebook_image']        = 'https://site.example/old.jpg';
        $this->meta[5]['_statute_seo_facebook_image_id']     = '70';
        $this->meta[70][ OgImageMediaImporter::SOURCE_META ] = 'https://cloud.example/old.jpg';
        $this->meta[5]['_statute_seo_twitter_image']         = 'https://site.example/upload.jpg';
        $this->meta[5]['_statute_seo_twitter_image_id']      = '71';
    }

    /**
     * Queue a render of post 5 as job j-1.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function queue_render(): void {
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn(
            array(
                'job_id'      => 'j-1',
                'status'      => 'queued',
                'eta_seconds' => 5,
                'cached'      => false,
            )
        );
        $this->service()->generate( 5 );
    }

    /**
     * A missing post is a 404 and the cloud is not called.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_post_is_not_found(): void {
        $this->api->shouldNotReceive( 'og_image_generate' );

        $result = $this->service()->generate( 5 );

        $this->assertSame( 404, $result->get_error_data()['status'] );
    }

    /**
     * A post without a title is refused before calling the cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_without_title_is_refused(): void {
        $this->given_post( '' );
        $this->api->shouldNotReceive( 'og_image_generate' );

        $this->assertSame( 'og_image_no_title', $this->service()->generate( 5 )->get_error_code() );
    }

    /**
     * A cached render is imported at once, recorded, and replaces only a generated Facebook image.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cached_render_is_imported_and_replaces_only_generated_image(): void {
        $this->given_post( 'Hello' );
        $this->given_generated_facebook_image();
        $this->api->shouldReceive( 'og_image_generate' )
            ->once()
            ->with(
                array(
                    'title'     => 'Hello',
                    'template'  => 'gradient',
                    'post_id'   => 5,
                    'site_name' => 'Site',
                )
            )
            ->andReturn(
                array(
                    'url'    => 'https://cloud.example/abc.jpg',
                    'width'  => 1200,
                    'height' => 630,
                    'cached' => true,
                )
            );
        $this->expect_import( 'https://cloud.example/abc.jpg' );

        $result = $this->service()->generate( 5 );

        $this->assertSame( 'ready', $result['status'] );
        $this->assertSame( array( 'facebook' ), $result['applied'] );
        $this->assertSame( 'https://site.example/uploads/social-image-5.jpg', $this->meta[5]['_statute_seo_facebook_image'] );
        $this->assertSame( '77', $this->meta[5]['_statute_seo_facebook_image_id'] );
        $this->assertSame( '71', $this->meta[5]['_statute_seo_twitter_image_id'] );
        $this->assertSame( OgImageStatus::COMPLETED, OgImageStatus::get( 5 )['status'] );
        $this->assertFalse( $this->service()->changed( 5 ) );
    }

    /**
     * A queued render is recorded as a pending og_image job and as the post's queued render.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queued_render_is_recorded(): void {
        $this->given_post( 'Hello' );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn(
            array(
                'job_id'      => 'j-1',
                'status'      => 'queued',
                'eta_seconds' => 5,
                'cached'      => false,
            )
        );

        $result = $this->service()->generate( 5 );

        $this->assertSame(
            array(
                'status'      => 'queued',
                'job_id'      => 'j-1',
                'eta_seconds' => 5,
            ),
            $result
        );
        $this->assertSame( 'og_image', PendingJobs::get( 'j-1' )['type'] );
        $this->assertSame( 5, PendingJobs::get( 'j-1' )['post_id'] );
        $this->assertSame( 'j-1', OgImageStatus::get( 5 )['job_id'] );
        $this->assertFalse( $this->service()->changed( 5 ), 'A queued request is not sent again.' );
    }

    /**
     * The webhook result of the queued job is imported; a result of another job changes nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_webhook_result_of_queued_job_is_imported(): void {
        $this->given_post( 'Hello' );
        $this->queue_render();
        $this->expect_import( 'https://cloud.example/abc.jpg' );

        $this->assertTrue( $this->service()->complete_job( 'other', 5, 'https://cloud.example/x.jpg' ) );
        $this->assertTrue( $this->service()->complete_job( 'j-1', 5, 'https://cloud.example/abc.jpg' ) );

        $this->assertSame( OgImageStatus::COMPLETED, OgImageStatus::get( 5 )['status'] );
        $this->assertNull( PendingJobs::get( 'j-1' ) );
        $this->assertFalse( $this->service()->changed( 5 ) );
    }

    /**
     * A failure webhook marks the render failed with the message of its code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_job_records_message_of_code(): void {
        $this->given_post( 'Hello' );
        $this->queue_render();

        $this->service()->fail_job( 'j-1', 5, 'image_fetch_failed' );

        $status = OgImageStatus::get( 5 );
        $this->assertSame( OgImageStatus::FAILED, $status['status'] );
        $this->assertStringContainsString( 'publicly reachable', $status['message'] );
    }

    /**
     * A request refused for good keeps its hash, so it is not sent again until something changes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_permanent_refusal_is_recorded_with_the_hash(): void {
        $this->given_post( 'Hello' );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn(
            new WP_Error(
                'api_error',
                'Cloud message.',
                array(
                    'status' => 422,
                    'code'   => 'unsupported_script',
                )
            )
        );

        $this->service()->generate( 5 );

        $status = OgImageStatus::get( 5 );
        $this->assertSame( OgImageStatus::FAILED, $status['status'] );
        $this->assertStringContainsString( 'right-to-left', $status['message'] );
        $this->assertNotSame( '', $status['hash'] );
        $this->assertFalse( $this->service()->changed( 5 ) );

        $this->given_post( 'Hello again' );
        $this->assertTrue( $this->service()->changed( 5 ) );
    }

    /**
     * A refusal worth retrying records no hash, so the next save sends the request again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_retryable_failure_leaves_the_image_changed(): void {
        $this->given_post( 'Hello' );
        $this->queue_render();

        $this->service()->fail_job( 'j-1', 5, 'render_failed' );

        $this->assertSame( OgImageStatus::FAILED, OgImageStatus::get( 5 )['status'] );
        $this->assertSame( '', OgImageStatus::get( 5 )['hash'] );
        $this->assertTrue( $this->service()->changed( 5 ) );
    }

    /**
     * A queued render whose result can no longer arrive reads as failed without its hash.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_outlived_queued_render_clears_the_hash(): void {
        $this->given_post( 'Hello' );
        $this->queue_render();
        $this->assertNotSame( '', OgImageStatus::get( 5 )['hash'] );
        $this->meta[5]['_statute_seo_social_image_status']['at'] = 1;

        $status = OgImageStatus::get( 5 );

        $this->assertSame( OgImageStatus::FAILED, $status['status'] );
        $this->assertSame( '', $status['hash'] );
        $this->assertTrue( $this->service()->changed( 5 ) );
    }

    /**
     * A failed render keeps the last image of the post in its record.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_render_keeps_the_last_image(): void {
        $this->meta[5]['_statute_seo_social_image_status'] = array(
            'status'        => 'completed',
            'attachment_id' => 77,
            'url'           => 'https://site.example/og.jpg',
            'connection'    => '',
        );

        OgImageStatus::failed( 5, 'Nope', 'h' );

        $status = OgImageStatus::get( 5 );
        $this->assertSame( 77, $status['attachment_id'] );
        $this->assertSame( 'https://site.example/og.jpg', $status['url'] );
        $this->assertSame( 'h', $status['hash'] );
    }

    /**
     * A status poll imports the image of a completed job.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_imports_completed_job(): void {
        $this->given_post( 'Hello' );
        $this->queue_render();
        $this->api->shouldReceive( 'og_image_job' )->once()->with( 'j-1' )->andReturn(
            array(
                'job_id' => 'j-1',
                'status' => 'completed',
                'result' => array( 'url' => 'https://cloud.example/abc.jpg' ),
            )
        );
        $this->expect_import( 'https://cloud.example/abc.jpg' );

        $status = $this->service()->check( 5 );

        $this->assertSame( OgImageStatus::COMPLETED, $status['status'] );
        $this->assertSame( 77, $status['attachment_id'] );
    }

    /**
     * A status poll records a failed job with the message of its error code, and leaves a running job queued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_records_failed_job_and_keeps_running_job(): void {
        $this->given_post( 'Hello' );
        $this->queue_render();
        $this->api->shouldReceive( 'og_image_job' )->twice()->andReturn(
            array( 'status' => 'running' ),
            array(
                'status'     => 'failed',
                'error_code' => 'background_too_large',
            )
        );

        $this->assertSame( OgImageStatus::QUEUED, $this->service()->check( 5 )['status'] );
        $status = $this->service()->check( 5 );

        $this->assertSame( OgImageStatus::FAILED, $status['status'] );
        $this->assertStringContainsString( '2560 pixels', $status['message'] );
    }

    /**
     * A status poll does not ask the cloud while a webhook delivery of the job holds its claim.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_skips_job_claimed_by_webhook(): void {
        $this->given_post( 'Hello' );
        $this->queue_render();
        $GLOBALS['wpdb']->rows[ 'statute_seo_job_claim_' . md5( 'j-1' ) ] = time() . '-held';
        $this->api->shouldNotReceive( 'og_image_job' );

        $this->assertSame( OgImageStatus::QUEUED, $this->service()->check( 5 )['status'] );
    }

    /**
     * Statute Cloud refusals get a message that says what to do, keeping their code and data.
     *
     * @since 1.0.0
     *
     * @dataProvider refusals
     *
     * @param int    $status   HTTP status.
     * @param string $code     Cloud error code.
     * @param string $expected Text the message contains.
     *
     * @return void
     */
    public function test_refusal_is_explained( int $status, string $code, string $expected ): void {
        $this->given_post( 'Hello' );
        $data = array(
            'status' => $status,
            'code'   => $code,
        );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn( new WP_Error( 'api_error', 'Cloud message.', $data ) );

        $result = $this->service()->generate( 5 );

        $this->assertSame( 'api_error', $result->get_error_code() );
        $this->assertStringContainsString( $expected, $result->get_error_message() );
        $this->assertSame( $data, $result->get_error_data() );
    }

    /**
     * Refusals of a render request, with the text of their message.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: int, 1: string, 2: string}> Status, cloud code and expected text.
     */
    public static function refusals(): array {
        return array(
            'unsafe url'         => array( 400, 'unsafe_image_url', 'publicly reachable' ),
            'unsupported script' => array( 422, 'unsupported_script', 'right-to-left' ),
            'empty title'        => array( 422, 'empty_title', 'emoji' ),
            'too many pending'   => array( 429, 'too_many_pending', 'Try again in a minute' ),
            'daily limit'        => array( 429, 'render_limit_reached', 'tomorrow' ),
        );
    }

    /**
     * Other cloud errors keep their code and message for CloudErrorMapper.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_error_passes_through(): void {
        $this->given_post( 'Hello' );
        $error = new WP_Error( 'not_connected', 'Connect.' );
        $this->api->shouldReceive( 'og_image_generate' )->once()->andReturn( $error );

        $this->assertSame( $error, $this->service()->generate( 5 ) );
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
