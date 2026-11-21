<?php
/**
 * Tests for AI images: generation, the history entry and the Media Library sideload.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\ApiUrl;
use StatuteSeo\REST\AiImagesController;
use StatuteSeo\Tests\Support\MetaSlashing;
use StatuteSeo\Writing\HistoryRepository;
use StatuteSeo\Writing\ImageContextBuilder;
use StatuteSeo\Writing\ImageHouseStyle;
use StatuteSeo\Writing\ImageGenerateRequest;
use StatuteSeo\Writing\ImageGenerator;
use StatuteSeo\Writing\ImageSideloader;
use StatuteSeo\Writing\ImageSideloadRequest;
use StatuteSeo\Writing\PostLanguage;
use StatuteSeo\Writing\ProductContext;
use StatuteSeo\Writing\RunSanitizer;
use WP_Error;
use WP_Post;
use WP_REST_Request;

/**
 * Covers the image routes, the request checks, the generator and the sideloader.
 *
 * @covers \StatuteSeo\REST\AiImagesController
 * @covers \StatuteSeo\Writing\ImageGenerateRequest
 * @covers \StatuteSeo\Writing\ImageSideloadRequest
 * @covers \StatuteSeo\Writing\ImageGenerator
 * @covers \StatuteSeo\Writing\ImageSideloader
 * @covers \StatuteSeo\Cloud\ApiUrl
 */
class AiImagesTest extends WritingTestCase {

    use MetaSlashing;

    /**
     * Statute Cloud API base URL in these tests.
     *
     * @var string
     */
    private const API = 'https://api.statute.test';

    /**
     * Mocked API client.
     *
     * @var \Mockery\MockInterface
     */
    private $api;

    /**
     * Mocked post language resolver.
     *
     * @var \Mockery\MockInterface
     */
    private $language;

    /**
     * Posts get_post() finds, by ID.
     *
     * @var array<int, object>
     */
    private array $posts = array();

    /**
     * In-memory runs table.
     *
     * @var FakeRunsDb
     */
    private FakeRunsDb $db;

    /**
     * URLs the site downloaded, in order.
     *
     * @var string[]
     */
    private array $downloads = array();

    /**
     * Arguments of each download.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $download_args = array();

    /**
     * What the image host answers: status and body.
     *
     * @var array{0: int, 1: string}
     */
    private array $answer = array( 200, '' );

    /**
     * Post meta saved, by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $post_meta = array();

    /**
     * Arguments media_handle_sideload() received.
     *
     * @var array<int, mixed>|null
     */
    private ?array $sideloaded = null;

    /**
     * Temporary files the tests made.
     *
     * @var string[]
     */
    private array $files = array();

    /**
     * Set up the fakes.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->db        = new FakeRunsDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        $this->api       = Mockery::mock( ApiClient::class );
        $this->api->shouldReceive( 'get_base_url' )->andReturn( self::API );
        $this->language = Mockery::mock( PostLanguage::class );
        $this->language->shouldReceive( 'code' )->andReturn( 'en' )->byDefault();
        $this->posts = array();
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return $this->posts[ $id ] ?? null;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->post_meta[ $post_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stub.
            }
        );
        Functions\when( 'strip_shortcodes' )->returnArg();
        $this->answer        = array( 200, $this->png() );
        $this->downloads     = array();
        $this->download_args = array();
        $this->post_meta     = array();
        $this->sideloaded    = null;

        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'sanitize_title' )->alias(
            static function ( $value ) {
                return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' );
            }
        );
        Functions\when( 'wp_tempnam' )->alias(
            function () {
                $file          = (string) tempnam( sys_get_temp_dir(), 'sst' );
                $this->files[] = $file;
                return $file;
            }
        );
        Functions\when( 'wp_delete_file' )->alias(
            static function ( $file ) {
                if ( is_file( $file ) ) {
                    unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test stub.
                }
            }
        );
        Functions\when( 'wp_remote_get' )->alias(
            function ( $url, $args ) {
                $this->downloads[]     = $url;
                $this->download_args[] = $args;
                $body                  = substr( $this->answer[1], 0, $args['limit_response_size'] );
                file_put_contents( $args['filename'], $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test stub.
                return array( 'response' => array( 'code' => $this->answer[0] ) );
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['response']['code'];
            }
        );
        Functions\when( 'wp_get_image_mime' )->alias(
            static function ( $file ) {
                $info = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Not an image.
                return $info ? $info['mime'] : false;
            }
        );
        Functions\when( 'media_handle_sideload' )->alias(
            function ( ...$args ) {
                $this->sideloaded = $args;
                return 77;
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->post_meta[ $post_id ][ $key ] = self::meta_unslash( $value );
                return true;
            }
        );
        Functions\when( 'wp_get_attachment_url' )->justReturn( 'https://example.com/wp-content/uploads/a-red-fox.png' );
    }

    /**
     * Remove the temporary files.
     *
     * @return void
     */
    protected function tearDown(): void {
        foreach ( $this->files as $file ) {
            if ( is_file( $file ) ) {
                unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test clean-up.
            }
        }
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * A one pixel PNG.
     *
     * @return string Bytes.
     */
    private function png(): string {
        return (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test image.
    }

    /**
     * The controller with real services around the mocked API client.
     *
     * @return AiImagesController Controller.
     */
    private function controller(): AiImagesController {
        return new AiImagesController(
            new ImageGenerateRequest( new ImageContextBuilder( new ProductContext() ) ),
            new ImageSideloadRequest(),
            new ImageGenerator( $this->api, new RunSanitizer(), new HistoryRepository(), new ImageHouseStyle(), $this->language ),
            new ImageSideloader( $this->api )
        );
    }

    /**
     * A REST request with a JSON body.
     *
     * @param array<string, mixed> $body Body.
     *
     * @return WP_REST_Request Request.
     */
    private function request( array $body ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_json_params( $body );

        return $request;
    }

    /**
     * A valid generation request.
     *
     * @param array<string, mixed> $overrides Fields to change.
     *
     * @return array<string, mixed> Body.
     */
    private function generate_body( array $overrides = array() ): array {
        return array_merge(
            array(
                'prompt'       => 'A red fox in the snow',
                'style'        => 'photo',
                'aspect_ratio' => '16:9',
                'count'        => 3,
                'post_id'      => 0,
            ),
            $overrides
        );
    }

    /**
     * A Statute Cloud answer with three options.
     *
     * @return array<string, mixed> Response.
     */
    private function cloud_answer(): array {
        $images = array();
        foreach ( array( 'a', 'b', 'c' ) as $id ) {
            $images[] = array(
                'id'     => $id,
                'url'    => $this->image_url( $id ),
                'mime'   => 'image/jpeg',
                'width'  => 1376,
                'height' => 768,
                'bytes'  => 1000,
                'alt'    => 'A red fox ' . $id,
            );
        }

        return array(
            'run_id'          => 'run-1',
            'images'          => $images,
            'expires_at'      => '2026-11-14T10:15:00Z',
            'requested'       => 3,
            'generated'       => 3,
            'refused'         => 0,
            'failed'          => 0,
            'credits_charged' => 6,
            'credit_balance'  => 94,
            'prompt_used'     => 'A red fox in the snow, in fresh snow under a pale winter sky.',
            'mode'            => 'scene',
            'poster_text'     => null,
        );
    }

    /**
     * The signed download URL Statute Cloud gives an option.
     *
     * @param string $id Option ID, one character.
     *
     * @return string URL.
     */
    private function image_url( string $id ): string {
        return self::API . '/v1/images/2026111410/00000000-0000-4000-8000-00000000000' . $id . '.png?expires=1763115300&signature=abc123';
    }

    /**
     * A valid sideload request.
     *
     * @param array<string, mixed> $overrides Fields to change.
     *
     * @return array<string, mixed> Body.
     */
    private function sideload_body( array $overrides = array() ): array {
        return array_merge(
            array(
                'url'     => $this->image_url( 'b' ),
                'alt'     => 'A red fox b',
                'prompt'  => 'A red fox in the snow',
                'post_id' => 0,
            ),
            $overrides
        );
    }

    /**
     * Content Optimizers and administrators who can upload may use the routes.
     *
     * @return void
     */
    public function test_permissions(): void {
        $controller = $this->controller();

        $this->assertFalse( $controller->check_permission() );
        $this->caps = array( 'statute_seo_optimizer' );
        $this->assertFalse( $controller->check_permission() );
        $this->caps = array( 'statute_seo_optimizer', 'upload_files' );
        $this->assertTrue( $controller->check_permission() );
        $this->caps = array( 'manage_options', 'upload_files' );
        $this->assertTrue( $controller->check_permission() );
    }

    /**
     * Only the Statute Cloud API scheme, host and port count as the API host.
     *
     * @return void
     */
    public function test_api_host_match(): void {
        $this->assertTrue( ApiUrl::is_on_api_host( 'https://API.statute.test/v1/images/x', self::API ) );
        $this->assertFalse( ApiUrl::is_on_api_host( 'https://evil.test/v1/images/x', self::API ) );
        $this->assertFalse( ApiUrl::is_on_api_host( 'http://api.statute.test/v1/images/x', self::API ) );
        $this->assertFalse( ApiUrl::is_on_api_host( 'https://api.statute.test:8443/v1/images/x', self::API ) );
        $this->assertFalse( ApiUrl::is_on_api_host( 'https://user:pass@api.statute.test/x', self::API ) );
        $this->assertFalse( ApiUrl::is_on_api_host( 'https://api.statute.test\\@evil.test/x', self::API ) );
        $this->assertFalse( ApiUrl::is_on_api_host( 'https://api.statute.test.evil.test/x', self::API ) );
        $this->assertFalse( ApiUrl::is_on_api_host( '//api.statute.test/x', self::API ) );
    }

    /**
     * Only a signed image download path on the API host counts as an image download.
     *
     * @return void
     */
    public function test_image_download_match(): void {
        $this->assertTrue( ApiUrl::is_image_download( $this->image_url( 'a' ), self::API ) );
        $this->assertTrue( ApiUrl::is_image_download( 'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.webp?expires=1&signature=x', self::API ) );
        $this->assertTrue( ApiUrl::is_image_download( 'https://statute.test/cloud/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?expires=1&signature=x', 'https://statute.test/cloud/' ) );
        foreach ( array(
            'https://evil.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?expires=1&signature=x',
            'https://api.statute.test/v1/images/generate',
            'https://api.statute.test/v1/write/tickets?expires=1&signature=x',
            'https://api.statute.test/v1/images/files/b?signature=x',
            'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg',
            'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?expires=1',
            'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?signature=x',
            'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?expires=soon&signature=x',
            'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?expires=1&signature=',
            'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.svg?expires=1&signature=x',
            'https://api.statute.test/v1/images/2026111410/../../account/0a1b2c3d-0000-4000-8000-00000001.jpg?expires=1&signature=x',
            'https://api.statute.test/x/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?expires=1&signature=x',
            'https://api.statute.test/v1/images/2026111410/0a1b2c3d-0000-4000-8000-000000000001.jpg?expires=1&signature=x#f',
        ) as $url ) {
            $this->assertFalse( ApiUrl::is_image_download( $url, self::API ), $url );
        }
    }

    /**
     * Invalid input is refused before any call to Statute Cloud.
     *
     * @return void
     */
    public function test_generate_validates_input(): void {
        $this->api->shouldNotReceive( 'generate_images' );
        $controller = $this->controller();

        foreach ( array(
            array( 'prompt' => 'ab' ),
            array( 'prompt' => str_repeat( 'a', 2001 ) ),
            array( 'style' => 'oil' ),
            array( 'aspect_ratio' => '2:1' ),
            array( 'count' => 0 ),
            array( 'count' => 5 ),
            array( 'mode' => 'banner' ),
            array( 'exact' => 'yes' ),
            array( 'context' => 'A title' ),
            array(
                'prompt' => '',
                'exact'  => true,
            ),
            array( 'prompt' => '' ),
            array(
                'prompt'  => '   ',
                'context' => array( 'focus_keyword' => 'fox' ),
            ),
        ) as $override ) {
            $response = $controller->generate( $this->request( $this->generate_body( $override ) ) );
            $this->assertSame( 400, $response->get_status(), (string) wp_json_encode( $override ) );
            $this->assertSame( 'invalid_image_request', $response->get_data()['code'] );
        }

        $this->assertSame( 403, $controller->generate( $this->request( $this->generate_body( array( 'post_id' => 9 ) ) ) )->get_status() );
    }

    /**
     * The request is proxied as is, nothing is downloaded, and the run is saved without URLs.
     *
     * @return void
     */
    public function test_generate_proxies_and_saves_history_without_urls(): void {
        $this->caps = array( 'edit_post' );
        $this->api->shouldReceive( 'generate_images' )
            ->once()
            ->with(
                array(
                    'prompt'       => 'A red fox in the snow',
                    'style'        => 'photo',
                    'aspect_ratio' => '16:9',
                    'count'        => 3,
                    'mode'         => 'scene',
                    'exact'        => false,
                    'language'     => 'en',
                )
            )
            ->andReturn( $this->cloud_answer() );

        $response = $this->controller()->generate( $this->request( $this->generate_body( array( 'post_id' => 12 ) ) ) );
        $data     = $response->get_data();

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'a', 'b', 'c' ), array_column( $data['images'], 'id' ) );
        $this->assertSame( 6, $data['credits_charged'] );
        $this->assertSame( 94, $data['credit_balance'] );
        $this->assertSame( array(), $this->downloads, 'No option is downloaded when generating.' );

        $this->assertCount( 1, $this->db->runs );
        $row = array_values( $this->db->runs )[0];
        $this->assertSame( 'image', $row['kind'] );
        $this->assertSame( 'image', $row['tool'] );
        $this->assertSame( 12, (int) $row['post_id'] );
        $this->assertSame( 6, (int) $row['credits'] );
        $this->assertSame( 'run-1', $row['cloud_run_id'] );
        $this->assertSame( "A red fox a\nA red fox b\nA red fox c", $row['output'] );
        $this->assertStringNotContainsString( 'signature', $row['output'] . $row['input'] );
        $this->assertSame( 'photo', json_decode( $row['input'], true )['style'] );
        $this->assertSame( 'A red fox in the snow, in fresh snow under a pale winter sky.', json_decode( $row['input'], true )['prompt_used'] );
        $this->assertSame( 'A red fox in the snow, in fresh snow under a pale winter sky.', $data['prompt_used'] );
        $this->assertSame( 'scene', $data['mode'] );
        $this->assertNull( $data['poster_text'] );
        $this->assertSame( array( null, null, null ), array_column( $data['images'], 'text_check' ) );
    }

    /**
     * With no description, the post context, the house style and the post language go to Statute Cloud,
     * and a poster answer comes back with its text and check results.
     *
     * @return void
     */
    public function test_generate_sends_post_context_house_style_and_language(): void {
        $this->caps                                     = array( 'edit_post' );
        $this->posts[21]                                = new WP_Post(
            (object) array(
                'post_status'  => 'draft',
                'post_title'   => 'Saved title',
                'post_excerpt' => '',
                'post_content' => '<!-- wp:paragraph --><p>Water   the bed <strong>deeply</strong> once a week.</p><!-- /wp:paragraph -->',
                'post_type'    => 'post',
            )
        );
        $this->post_meta[21]                            = array( '_statute_seo_focus_keywords' => array( 'raised bed watering', 'garden' ) );
        $this->options['statute_seo_settings']          = array(
            'ai_images' => array(
                'style_notes'      => 'warm natural light',
                'use_brand_colors' => true,
            ),
        );
        $this->options['statute_seo_og_image_defaults'] = array(
            'primary_color'   => '#112233',
            'secondary_color' => '',
        );
        $this->language->shouldReceive( 'code' )->with( 21 )->andReturn( 'de' );

        $answer                            = $this->cloud_answer();
        $answer['mode']                    = 'poster';
        $answer['poster_text']             = 'Hochbeet richtig giessen';
        $answer['images'][0]['text_check'] = 'match';
        $answer['images'][1]['text_check'] = 'mismatch';
        $answer['images'][2]['text_check'] = 'garbled';
        $this->api->shouldReceive( 'generate_images' )
            ->once()
            ->with(
                array(
                    'style'        => 'photo',
                    'aspect_ratio' => '16:9',
                    'count'        => 3,
                    'mode'         => 'poster',
                    'exact'        => false,
                    'context'      => array(
                        'title'         => 'Watering a Raised Vegetable Garden',
                        'focus_keyword' => 'raised bed watering',
                        'excerpt'       => 'Water the bed deeply once a week.',
                        'post_type'     => 'post',
                    ),
                    'house_style'  => array(
                        'notes'        => 'warm natural light',
                        'brand_colors' => array( '#112233' ),
                    ),
                    'language'     => 'de',
                )
            )
            ->andReturn( $answer );

        $response = $this->controller()->generate(
            $this->request(
                $this->generate_body(
                    array(
                        'prompt'  => '',
                        'mode'    => 'poster',
                        'post_id' => 21,
                        'context' => array(
                            'title'     => 'Watering a Raised Vegetable Garden',
                            'post_type' => 'product',
                        ),
                    )
                )
            )
        );
        $data     = $response->get_data();

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'poster', $data['mode'] );
        $this->assertSame( 'Hochbeet richtig giessen', $data['poster_text'] );
        $this->assertSame( array( 'match', 'mismatch', null ), array_column( $data['images'], 'text_check' ) );
        $input = json_decode( array_values( $this->db->runs )[0]['input'], true );
        $this->assertSame( '', $input['prompt'] );
        $this->assertSame( 'poster', $input['mode'] );
        $this->assertArrayNotHasKey( 'context', $input, 'The post text is not copied into the history.' );
    }

    /**
     * Use my words exactly sends the description with `exact`, and no post text.
     *
     * @return void
     */
    public function test_generate_exact_sends_the_description(): void {
        $this->api->shouldReceive( 'generate_images' )
            ->once()
            ->with(
                Mockery::on(
                    static function ( $body ) {
                        return 'a dog on a red sofa' === $body['prompt'] && true === $body['exact'] && ! isset( $body['context'] );
                    }
                )
            )
            ->andReturn( $this->cloud_answer() );

        $this->caps      = array( 'edit_post' );
        $this->posts[22] = new WP_Post(
            (object) array(
                'post_status'  => 'private',
                'post_title'   => 'Private notes',
                'post_excerpt' => 'Not for Statute Cloud.',
                'post_content' => '',
                'post_type'    => 'post',
            )
        );

        $response = $this->controller()->generate(
            $this->request(
                $this->generate_body(
                    array(
                        'prompt'  => '  a dog on a red sofa ',
                        'exact'   => true,
                        'post_id' => 22,
                        'context' => array( 'title' => 'Private notes' ),
                    )
                )
            )
        );

        $this->assertSame( 200, $response->get_status() );
    }

    /**
     * Options outside the API host are dropped; none left is an error.
     *
     * @return void
     */
    public function test_generate_drops_foreign_urls(): void {
        $answer                     = $this->cloud_answer();
        $answer['images'][0]['url'] = 'https://evil.test/a.jpg';
        $this->api->shouldReceive( 'generate_images' )->andReturn( $answer, array( 'images' => array( $answer['images'][0] ) ) );
        $controller = $this->controller();

        $this->assertSame( array( 'b', 'c' ), array_column( $controller->generate( $this->request( $this->generate_body() ) )->get_data()['images'], 'id' ) );
        $response = $controller->generate( $this->request( $this->generate_body() ) );
        $this->assertSame( 502, $response->get_status() );
        $this->assertSame( 'image_failed', $response->get_data()['code'] );
        $this->assertCount( 2, $this->db->runs, 'A charged run is saved even when no option can be shown.' );
    }

    /**
     * Image errors keep their own codes; credits and missing endpoints map for the dialogs.
     *
     * @return void
     */
    public function test_generate_errors(): void {
        $cases = array(
            array(
                new WP_Error(
                    'api_error',
                    'Refused',
                    array(
                        'status' => 422,
                        'code'   => 'image_refused',
                    )
),
                422,
                'image_refused',
            ),
            array(
                new WP_Error(
                    'image_failed',
                    'Failed',
                    array(
                        'status' => 502,
                        'code'   => 'image_failed',
                    )
),
                502,
                'image_failed',
            ),
            array(
                new WP_Error(
                    'api_error',
                    'Timed out',
                    array(
                        'status' => 504,
                        'code'   => 'image_timeout',
                    )
),
                504,
                'image_timeout',
            ),
            array(
                new WP_Error(
                    'provider_unavailable',
                    'Busy',
                    array(
                        'status' => 503,
                        'code'   => 'provider_unavailable',
                    )
),
                503,
                'provider_unavailable',
            ),
            array(
                new WP_Error(
                    'api_error',
                    'Slow down',
                    array(
                        'status' => 429,
                        'code'   => 'rate_limited',
                    )
),
                429,
                'rate_limited',
            ),
            array(
                new WP_Error(
                    'api_error',
                    'No credits',
                    array(
                        'status' => 429,
                        'code'   => 'credits_exhausted',
                    )
),
                402,
                'insufficient_credits',
            ),
            array(
                new WP_Error(
                    'api_error',
                    'Not found',
                    array(
                        'status' => 404,
                        'code'   => '',
                    )
),
                501,
                'images_unavailable',
            ),
        );
        foreach ( $cases as $case ) {
            $this->api->shouldReceive( 'generate_images' )->once()->andReturn( $case[0] );
            $response = $this->controller()->generate( $this->request( $this->generate_body() ) );
            $this->assertSame( $case[1], $response->get_status(), $case[2] );
            $this->assertSame( $case[2], $response->get_data()['code'] );
        }
        $this->assertSame( array(), $this->db->runs, 'A failed generation is not saved.' );
    }

    /**
     * A rate limited request says when to try again when Statute Cloud sent Retry-After.
     *
     * @return void
     */
    public function test_generate_rate_limited_says_when_to_try_again(): void {
        $this->api->shouldReceive( 'generate_images' )->andReturn(
            new WP_Error(
                'api_error',
                'Slow down',
                array(
                    'status'      => 429,
                    'code'        => 'rate_limited',
                    'retry_after' => 30,
                )
            ),
            new WP_Error(
                'api_error',
                'Slow down',
                array(
                    'status'      => 429,
                    'code'        => 'rate_limited',
                    'retry_after' => 90,
                )
            )
        );
        $controller = $this->controller();

        $response = $controller->generate( $this->request( $this->generate_body() ) );
        $this->assertSame( 429, $response->get_status() );
        $this->assertSame( 'Too many images were requested in a short time. Try again in 30 seconds.', $response->get_data()['message'] );
        $this->assertSame( 'Too many images were requested in a short time. Try again in 2 minutes.', $controller->generate( $this->request( $this->generate_body() ) )->get_data()['message'] );
    }

    /**
     * Only the chosen option is downloaded, from its own URL, and it lands in the Media Library with alt text and meta.
     *
     * @return void
     */
    public function test_sideload_downloads_only_the_chosen_option(): void {
        $this->caps = array( 'edit_post' );
        $this->api->shouldReceive( 'generate_images' )->andReturn( $this->cloud_answer() );
        $controller = $this->controller();
        $options    = $controller->generate( $this->request( $this->generate_body() ) )->get_data()['images'];

        $response = $controller->sideload(
            $this->request(
                $this->sideload_body(
                    array(
                        'url'     => $options[1]['url'],
                        'alt'     => $options[1]['alt'],
                        'post_id' => 12,
                    )
                )
            )
        );

        $this->assertSame( 201, $response->get_status() );
        $this->assertSame( array( $options[1]['url'] ), $this->downloads );
        $this->assertSame( 0, $this->download_args[0]['redirection'] );
        $this->assertArrayNotHasKey( 'headers', $this->download_args[0] );
        $this->assertSame( 77, $response->get_data()['id'] );
        $this->assertSame( 'A red fox b', $response->get_data()['alt'] );
        $this->assertSame( 'a-red-fox-in-the-snow.png', $this->sideloaded[0]['name'] );
        $this->assertSame( 12, $this->sideloaded[1] );
        $this->assertSame( array( 'post_title' => 'A red fox in the snow' ), $this->sideloaded[3] );
        $this->assertSame(
            array(
                '_wp_attachment_image_alt'  => 'A red fox b',
                '_statute_seo_ai_generated' => 1,
                '_statute_seo_ai_prompt'    => 'A red fox in the snow',
            ),
            $this->post_meta[77]
        );
    }

    /**
     * The alt text and prompt keep their backslashes, quotes and accents.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sideload_keeps_backslashes_in_alt_and_prompt(): void {
        $this->caps = array( 'edit_post' );
        $this->stub_wp_slash();
        $alt    = 'C:\\path\\to "quoted" café';
        $prompt = 'A fox at \\"quoted\\" C:\\Temp, café';

        $response = $this->controller()->sideload(
            $this->request(
                $this->sideload_body(
                    array(
                        'alt'     => $alt,
                        'prompt'  => $prompt,
                        'post_id' => 12,
                    )
                )
            )
        );

        $this->assertSame( 201, $response->get_status() );
        $this->assertSame( $alt, $this->post_meta[77]['_wp_attachment_image_alt'] );
        $this->assertSame( $prompt, $this->post_meta[77]['_statute_seo_ai_prompt'] );
    }

    /**
     * A URL on any other host, scheme or port, or any path but a signed image download, is never downloaded.
     *
     * @return void
     */
    public function test_sideload_rejects_other_hosts(): void {
        $controller = $this->controller();
        foreach ( array(
            'https://evil.test/v1/images/files/b',
            'http://api.statute.test/v1/images/files/b',
            'https://api.statute.test:444/v1/images/files/b',
            'https://user@api.statute.test/v1/images/files/b',
            'https://api.statute.test\\@evil.test/b',
            'file:///etc/passwd',
            self::API . '/v1/account',
            self::API . '/v1/images/files/b?signature=x',
            self::API . '/v1/images/2026111410/00000000-0000-4000-8000-00000000000b.png',
        ) as $url ) {
            $response = $controller->sideload( $this->request( $this->sideload_body( array( 'url' => $url ) ) ) );
            $this->assertSame( 400, $response->get_status(), $url );
            $this->assertSame( 'image_host_rejected', $response->get_data()['code'], $url );
        }
        $this->assertSame( array(), $this->downloads );
        $this->assertNull( $this->sideloaded );
    }

    /**
     * Files that are not JPEG, PNG or WebP by their content are refused, whatever they claim.
     *
     * @return void
     */
    public function test_sideload_rejects_other_types(): void {
        $controller = $this->controller();
        $gif        = (string) base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test image.
        foreach ( array( $gif, '<html><script>alert(1)</script></html>', '<svg xmlns="http://www.w3.org/2000/svg"></svg>', '' ) as $body ) {
            $this->answer = array( 200, $body );
            $response     = $controller->sideload( $this->request( $this->sideload_body() ) );
            $this->assertSame( 415, $response->get_status() );
            $this->assertSame( 'image_type_rejected', $response->get_data()['code'] );
        }
        $this->assertNull( $this->sideloaded );
        foreach ( $this->files as $file ) {
            $this->assertFileDoesNotExist( $file, 'The rejected download is deleted.' );
        }
    }

    /**
     * An image over 10 MB is refused.
     *
     * @return void
     */
    public function test_sideload_rejects_large_files(): void {
        $this->answer = array( 200, $this->png() . str_repeat( "\0", ImageSideloader::MAX_BYTES ) );
        $response     = $this->controller()->sideload( $this->request( $this->sideload_body() ) );

        $this->assertSame( 413, $response->get_status() );
        $this->assertSame( ImageSideloader::MAX_BYTES + 1, $this->download_args[0]['limit_response_size'] );
        $this->assertNull( $this->sideloaded );
    }

    /**
     * Expired and missing images ask the user to generate again.
     *
     * @return void
     */
    public function test_sideload_expired_and_missing(): void {
        $controller = $this->controller();

        $this->answer = array( 403, 'expired' );
        $this->assertSame( 'image_expired', $controller->sideload( $this->request( $this->sideload_body() ) )->get_data()['code'] );
        $this->answer = array( 404, 'gone' );
        $this->assertSame( 'image_not_found', $controller->sideload( $this->request( $this->sideload_body() ) )->get_data()['code'] );
        $this->answer = array( 302, '' );
        $this->assertSame( 'image_download_failed', $controller->sideload( $this->request( $this->sideload_body() ) )->get_data()['code'] );
    }

    /**
     * A sideload needs a URL and a prompt, and a post the user can edit.
     *
     * @return void
     */
    public function test_sideload_validates_input(): void {
        $controller = $this->controller();

        $this->assertSame( 400, $controller->sideload( $this->request( $this->sideload_body( array( 'url' => '' ) ) ) )->get_status() );
        $this->assertSame( 400, $controller->sideload( $this->request( $this->sideload_body( array( 'prompt' => '' ) ) ) )->get_status() );
        $this->assertSame( 403, $controller->sideload( $this->request( $this->sideload_body( array( 'post_id' => 5 ) ) ) )->get_status() );
        $this->assertSame( array(), $this->downloads );

        $long = $controller->sideload( $this->request( $this->sideload_body( array( 'alt' => str_repeat( 'a', 200 ) ) ) ) );
        $this->assertSame( 125, strlen( $long->get_data()['alt'] ) );
    }
}
