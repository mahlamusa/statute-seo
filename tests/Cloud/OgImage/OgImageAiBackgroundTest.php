<?php
/**
 * Tests for OgImageAiBackground.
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
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\OgImage\OgImageAiBackground;
use StatuteSeo\Cloud\OgImage\OgImageBackground;
use StatuteSeo\Multilingual\ProviderInterface;
use StatuteSeo\Multilingual\ProviderRegistry;
use StatuteSeo\Writing\ImageContextBuilder;
use StatuteSeo\Writing\ImageHouseStyle;
use StatuteSeo\Writing\ImageSideloader;
use StatuteSeo\Writing\ProductContext;
use WP_Error;
use WP_Post;

/**
 * Making an AI background image for a post.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageAiBackground
 * @since 1.0.0
 */
class OgImageAiBackgroundTest extends TestCase {

    /**
     * Signed image download URL on the API host.
     *
     * @var string
     */
    private const IMAGE_URL = 'https://api.statuteseo.com/v1/images/2026111512/123e4567-e89b-12d3-a456-426614174000.jpg?expires=1900000000&signature=abc';

    /**
     * API client mock.
     *
     * @var ApiClient|Mockery\MockInterface
     */
    private $api;

    /**
     * Sideloader mock.
     *
     * @var ImageSideloader|Mockery\MockInterface
     */
    private $sideloader;

    /**
     * Post meta by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Transients deleted.
     *
     * @var string[]
     */
    private array $deleted = array();

    /**
     * Transients by key.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Stored options, by name.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * The test post.
     *
     * @var WP_Post|null
     */
    private ?WP_Post $post = null;

    /**
     * Set up Brain\Monkey, the mocks and in-memory post meta.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        ProviderRegistry::reset();
        $this->meta       = array();
        $this->deleted    = array();
        $this->transients = array();
        $this->options    = array();
        $this->post       = new WP_Post(
            (object) array(
                'ID'           => 5,
                'post_title'   => 'Best <b>Coffee</b> Beans',
                'post_excerpt' => 'A guide to beans.',
                'post_content' => '',
                'post_type'    => 'post',
            )
        );

        $provider = Mockery::mock( ProviderInterface::class );
        $provider->shouldReceive( 'get_slug' )->andReturn( 'stub' );
        $provider->shouldReceive( 'get_translations' )->andReturn( array() );

        Functions\when( '__' )->returnArg();
        Functions\when( 'apply_filters' )->alias(
            function ( $hook, $value ) use ( $provider ) {
                return 'statute_seo_multilingual_active_provider' === $hook ? $provider : $value;
            }
        );
        Functions\when( 'get_locale' )->justReturn( 'fr_FR' );
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return null !== $this->post && 5 === (int) $id ? $this->post : null;
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'wp_get_attachment_image_url' )->justReturn( 'https://site.example/bg-300.jpg' );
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
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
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
                $this->deleted[] = $key;
                unset( $this->transients[ $key ] );
                return true;
            }
        );

        $this->api = Mockery::mock( ApiClient::class );
        $this->api->shouldReceive( 'get_base_url' )->andReturn( 'https://api.statuteseo.com' );
        $this->sideloader = Mockery::mock( ImageSideloader::class );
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
     * The maker under test.
     *
     * @since 1.0.0
     *
     * @return OgImageAiBackground Maker.
     */
    private function maker(): OgImageAiBackground {
        return new OgImageAiBackground( $this->api, $this->sideloader, new OgImageBackground(), new ImageContextBuilder( new ProductContext() ), new ImageHouseStyle() );
    }

    /**
     * The request names the post and asks for one text-free 16:9 photo scene in the house style and the post language.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_requests_one_scene_with_the_post_context(): void {
        $this->meta[5]['_statute_seo_focus_keywords'] = array( 'coffee beans', 'roast' );
        $this->options['statute_seo_settings']        = array( 'ai_images' => array( 'style_notes' => 'warm light' ) );
        $sent = null;
        $this->api->shouldReceive( 'generate_images' )->once()->andReturnUsing(
            function ( $body ) use ( &$sent ) {
                $sent = $body;
                return array( 'images' => array( array( 'url' => self::IMAGE_URL ) ) );
            }
        );
        $this->sideloader->shouldReceive( 'sideload' )->once()->andReturn( 77 );

        $this->maker()->make( 5 );

        $this->assertSame(
            array(
                'context'      => array(
                    'title'         => 'Best Coffee Beans',
                    'focus_keyword' => 'coffee beans',
                    'excerpt'       => 'A guide to beans.',
                    'post_type'     => 'post',
                ),
                'mode'         => 'scene',
                'style'        => 'photo',
                'aspect_ratio' => '16:9',
                'count'        => 1,
                'house_style'  => array( 'notes' => 'warm light' ),
                'language'     => 'fr',
            ),
            $sent
        );
    }

    /**
     * The first usable image is sideloaded into the post and kept as its background.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sideloads_the_first_usable_image_and_keeps_it(): void {
        $this->api->shouldReceive( 'generate_images' )->once()->andReturn(
            array(
                'images'      => array(
                    array( 'url' => 'https://evil.example/v1/images/2026111512/123e4567-e89b-12d3-a456-426614174000.jpg?expires=1&signature=a' ),
                    array(
                        'url' => self::IMAGE_URL,
                        'alt' => 'Beans',
                    ),
                ),
                'prompt_used' => 'A bowl of beans',
            )
        );
        $given = null;
        $this->sideloader->shouldReceive( 'sideload' )->once()->andReturnUsing(
            function ( $image ) use ( &$given ) {
                $given = $image;
                return 77;
            }
        );

        $result = $this->maker()->make( 5 );

        $this->assertSame( self::IMAGE_URL, $given['url'] );
        $this->assertSame( 'Beans', $given['alt'] );
        $this->assertSame( 'A bowl of beans', $given['prompt'] );
        $this->assertSame( 5, $given['post_id'] );
        $this->assertSame(
            array(
                'attachment_id' => 77,
                'url'           => 'https://site.example/bg-300.jpg',
            ),
            $result
        );
        $this->assertSame( 77, $this->meta[5]['_statute_seo_social_background_new'], 'Kept apart from the AI background in use until a preview over it is used.' );
        $this->assertArrayNotHasKey( '_statute_seo_social_image_background', $this->meta[5], 'The background is chosen when a preview over it is used.' );
        $this->assertContains( CloudContext::CACHE_TRANSIENT, $this->deleted );
    }

    /**
     * A refused post is explained, says nothing was charged and keeps its data.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_refused_image_says_no_credits_were_charged(): void {
        $data = array(
            'status' => 422,
            'code'   => 'image_refused',
        );
        $this->api->shouldReceive( 'generate_images' )->once()->andReturn( new WP_Error( 'api_error', 'Refused', $data ) );
        $this->sideloader->shouldNotReceive( 'sideload' );

        $result = $this->maker()->make( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'image_refused', $result->get_error_code() );
        $this->assertStringContainsString( 'No credits were charged.', $result->get_error_message() );
        $this->assertSame( $data, $result->get_error_data() );
        $this->assertContains( CloudContext::CACHE_TRANSIENT, $this->deleted );
    }

    /**
     * A credits error passes through for the error mapper.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_errors_pass_through(): void {
        $error = new WP_Error( 'api_error', 'Insufficient credits', array( 'status' => 402 ) );
        $this->api->shouldReceive( 'generate_images' )->once()->andReturn( $error );

        $this->assertSame( $error, $this->maker()->make( 5 ) );
    }

    /**
     * A response without a signed image on the API host is an image_failed error.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_usable_image_is_image_failed(): void {
        $this->api->shouldReceive( 'generate_images' )->once()->andReturn(
            array( 'images' => array( array( 'url' => 'https://api.statuteseo.com/v1/account' ) ) )
        );
        $this->sideloader->shouldNotReceive( 'sideload' );

        $result = $this->maker()->make( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'image_failed', $result->get_error_code() );
        $this->assertSame( array( 'status' => 502 ), $result->get_error_data() );
        $this->assertArrayNotHasKey( 5, $this->meta );
    }

    /**
     * A post without a title is refused before Statute Cloud is called.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_an_empty_title_is_refused_without_calling_the_api(): void {
        $this->post->post_title = '  ';
        $this->api->shouldNotReceive( 'generate_images' );

        $result = $this->maker()->make( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'og_image_no_title', $result->get_error_code() );
        $this->assertSame( array(), $this->deleted );
    }

    /**
     * A background already being made for the post is refused without calling Statute Cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_held_lock_is_busy_and_does_not_call_the_api(): void {
        $this->transients['statute_seo_og_background_5'] = 1;
        $this->api->shouldNotReceive( 'generate_images' );
        $this->sideloader->shouldNotReceive( 'sideload' );

        $result = $this->maker()->make( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'og_background_busy', $result->get_error_code() );
        $this->assertSame( array( 'status' => 409 ), $result->get_error_data() );
        $this->assertSame( 1, $this->transients['statute_seo_og_background_5'], 'The other run keeps its lock.' );
    }

    /**
     * The lock is taken for the run and released afterwards, on success and on an error.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_the_lock_is_released_after_a_run(): void {
        $seen = null;
        $this->api->shouldReceive( 'generate_images' )->twice()->andReturnUsing(
            function () use ( &$seen ) {
                $seen = $this->transients['statute_seo_og_background_5'] ?? null;
                return new WP_Error( 'api_error', 'Down', array( 'status' => 500 ) );
            },
            function () {
                return array( 'images' => array( array( 'url' => self::IMAGE_URL ) ) );
            }
        );
        $this->sideloader->shouldReceive( 'sideload' )->once()->andReturn( 77 );

        $this->maker()->make( 5 );
        $this->assertSame( 1, $seen );
        $this->assertArrayNotHasKey( 'statute_seo_og_background_5', $this->transients );

        $this->maker()->make( 5 );
        $this->assertArrayNotHasKey( 'statute_seo_og_background_5', $this->transients );
        $this->assertContains( 'statute_seo_og_background_5', $this->deleted );
    }

    /**
     * A missing post is a 404 without calling Statute Cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_missing_post_is_refused(): void {
        $this->api->shouldNotReceive( 'generate_images' );

        $result = $this->maker()->make( 99 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'og_image_no_post', $result->get_error_code() );
    }
}
