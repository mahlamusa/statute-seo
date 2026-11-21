<?php
/**
 * Tests for ContentAiService.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\Jobs\GenerateMetaHandler;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\Jobs\SuggestKeywordsHandler;
use StatuteSeo\Services\ContentAiService;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use StatuteSeo\Writing\VoiceProfiles;
use WP_Error;
use WP_Post;

/**
 * ContentAiService test suite.
 *
 * @covers \StatuteSeo\Services\ContentAiService
 */
class ContentAiServiceTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Initialize Brain\Monkey and stub the few WP helpers we cannot avoid.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        Functions\when( 'update_post_meta' )->justReturn( true );
        Functions\when( 'get_bloginfo' )->justReturn( 'Example site' );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_trim_words' )->returnArg();
        $this->stub_pending_jobs();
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
     * Build a post for the service to read.
     *
     * @since 1.0.0
     *
     * @param int    $id      Post ID.
     * @param string $content Post content.
     * @param string $title   Post title.
     *
     * @return WP_Post Post with ID, title, content, an empty excerpt and the post type.
     */
    private function fake_post( int $id, string $content, string $title = 'My post' ): WP_Post {
        $post               = new WP_Post();
        $post->ID           = $id;
        $post->post_title   = $title;
        $post->post_content = $content;
        $post->post_excerpt = '';
        $post->post_type    = 'post';
        return $post;
    }

    /**
     * The hash should be deterministic for identical inputs.
     *
     * @return void
     */
    public function test_content_hash_is_stable_for_identical_inputs(): void {
        Functions\when( 'get_post_meta' )->justReturn( array( 'wordpress seo' ) );
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $api     = Mockery::mock( ApiClient::class );
        $service = new ContentAiService( $api );

        $h1 = $service->content_hash( $this->fake_post( 1, 'Hello world.' ), array(), false );
        $h2 = $service->content_hash( $this->fake_post( 1, 'Hello world.' ), array(), false );

        $this->assertSame( $h1, $h2 );
        $this->assertSame( 64, strlen( $h1 ), 'SHA-256 hex is 64 chars.' );
    }

    /**
     * Different post content should produce a different hash.
     *
     * @return void
     */
    public function test_content_hash_changes_when_content_changes(): void {
        Functions\when( 'get_post_meta' )->justReturn( array( 'wordpress seo' ) );
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $api     = Mockery::mock( ApiClient::class );
        $service = new ContentAiService( $api );

        $h1 = $service->content_hash( $this->fake_post( 1, 'Hello world.' ), array(), false );
        $h2 = $service->content_hash( $this->fake_post( 1, 'Hello universe.' ), array(), false );

        $this->assertNotSame( $h1, $h2 );
    }

    /**
     * Adding or changing focus keywords should produce a different hash.
     *
     * @return void
     */
    public function test_content_hash_changes_when_focus_keywords_change(): void {
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $api     = Mockery::mock( ApiClient::class );
        $service = new ContentAiService( $api );

        Functions\when( 'get_post_meta' )->justReturn( array( 'one' ) );
        $h1 = $service->content_hash( $this->fake_post( 1, 'Hello.' ), array(), false );

        Functions\when( 'get_post_meta' )->justReturn( array( 'one', 'two' ) );
        $h2 = $service->content_hash( $this->fake_post( 1, 'Hello.' ), array(), false );

        $this->assertNotSame( $h1, $h2 );
    }

    /**
     * Changing the tone of the default voice profile should produce a different hash.
     *
     * @return void
     */
    public function test_content_hash_changes_when_tone_changes(): void {
        Functions\when( 'get_post_meta' )->justReturn( array() );

        $api     = Mockery::mock( ApiClient::class );
        $service = new ContentAiService( $api );

        $voice = static function ( string $tone ): callable {
            return static function ( $name, $fallback = false ) use ( $tone ) {
                return VoiceProfiles::OPTION === $name
                    ? array(
                        array(
                            'id'         => 'voice-1',
                            'is_default' => true,
                            'tone'       => $tone,
                        ),
                    )
                    : $fallback;
            };
        };

        Functions\when( 'get_option' )->alias( $voice( 'professional' ) );
        $h1 = $service->content_hash( $this->fake_post( 1, 'Hello.' ), array(), false );

        Functions\when( 'get_option' )->alias( $voice( 'casual' ) );
        $h2 = $service->content_hash( $this->fake_post( 1, 'Hello.' ), array(), false );

        $this->assertNotSame( $h1, $h2 );
    }

    /**
     * Generate-meta should return the cached payload without calling the API on a hit.
     *
     * @return void
     */
    public function test_generate_meta_returns_cached_data_on_hit(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, 'Hello.' ) );
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $cached = array(
            'titles'       => array( 'A', 'B' ),
            'descriptions' => array( 'X' ),
            'confidence'   => 0.9,
        );

        // Pre-compute the hash the service will derive for these inputs.
        Functions\when( 'get_post_meta' )->justReturn( array() );
        $expected_hash = ( new ContentAiService( Mockery::mock( ApiClient::class ) ) )->content_hash( $this->fake_post( 7, 'Hello.' ), array(), false );

        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key, $single ) use ( $cached, $expected_hash ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- callback signature mirrors get_post_meta().
                if ( '_statute_seo_focus_keywords' === $key ) {
                    return array();
                }
                if ( GenerateMetaHandler::META_KEY === $key ) {
                    return array(
                        'hash'         => $expected_hash,
                        'data'         => $cached,
                        'generated_at' => '2026-05-14 10:00:00',
                    );
                }
                return '';
            }
        );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'generate_meta' );

        $service = new ContentAiService( $api );
        $result  = $service->generate_meta( 7 );

        $this->assertIsArray( $result );
        $this->assertTrue( $result['cached'] );
        $this->assertSame( $cached, $result['data'] );
    }

    /**
     * Generate-meta should submit a job and return the receipt on a cache miss.
     *
     * @return void
     */
    public function test_generate_meta_submits_job_on_cache_miss(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, 'Hello.' ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $receipt = new JobReceipt( 'job-abc', 'queued', 10 );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'generate_meta' )
            ->once()
            ->with( 7, Mockery::type( 'string' ), Mockery::type( 'array' ) )
            ->andReturn( $receipt );

        $service = new ContentAiService( $api );
        $result  = $service->generate_meta( 7 );

        $this->assertIsArray( $result );
        $this->assertFalse( $result['cached'] );
        $this->assertSame( $receipt, $result['receipt'] );
        $this->assertSame( 64, strlen( $result['hash'] ) );
    }

    /**
     * A forced request deletes the previous result once the job is queued, so
     * a failed regenerate is not reported as completed with the old result.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_forced_generate_meta_deletes_the_previous_result_and_submits(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, 'Hello.' ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\expect( 'delete_post_meta' )
            ->once()
            ->with( 7, GenerateMetaHandler::META_KEY );

        $receipt = new JobReceipt( 'job-abc', 'queued', 10 );
        $api     = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'generate_meta' )->once()->andReturn( $receipt );

        $result = ( new ContentAiService( $api ) )->generate_meta( 7, array( 'force' => true ) );

        $this->assertFalse( $result['cached'] );
        $this->assertSame( $receipt, $result['receipt'] );
    }

    /**
     * A forced request asks Statute Cloud to skip its own cache, so it sends
     * context.force while the plugin content hash stays the same; a normal
     * request sends no force flag.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_forced_request_sends_force_in_the_context_with_the_same_hash(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, 'Hello.' ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'delete_post_meta' )->justReturn( true );

        $sent = array();
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'generate_meta' )
            ->twice()
            ->andReturnUsing(
                static function ( $post_id, $hash, $context ) use ( &$sent ) {
                    $sent[] = array( $hash, $context );
                    return new JobReceipt( 'job-1', 'queued', 5 );
                }
            );

        $service = new ContentAiService( $api );
        $service->generate_meta( 7 );
        $service->generate_meta( 7, array( 'force' => true ) );

        list( $normal_hash, $normal_context ) = $sent[0];
        list( $forced_hash, $forced_context ) = $sent[1];
        $this->assertArrayNotHasKey( 'force', $normal_context );
        $this->assertTrue( $forced_context['force'] );
        $this->assertSame( $normal_hash, $forced_hash );
        $this->assert_matches_cloud_rules( 7, $forced_hash, $forced_context );
    }

    /**
     * A forced request the cloud rejects keeps the previous result.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rejected_forced_generate_meta_keeps_the_previous_result(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, 'Hello.' ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\expect( 'delete_post_meta' )->never();

        $error = new WP_Error( 'api_error', 'Out of credits.', array( 'status' => 402 ) );
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'generate_meta' )->once()->andReturn( $error );

        $result = ( new ContentAiService( $api ) )->generate_meta( 7, array( 'force' => true ) );

        $this->assertSame( $error, $result );
    }

    /**
     * Suggest-keywords should return the cached payload on a hit.
     *
     * @return void
     */
    public function test_suggest_keywords_returns_cached_data_on_hit(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 9, 'Body.' ) );
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $cached = array(
            'related_keywords' => array( 'on-page seo' ),
            'lsi_keywords'     => array( 'meta tags' ),
            'questions'        => array( 'what is seo?' ),
        );

        Functions\when( 'get_post_meta' )->justReturn( array() );
        $expected_hash = ( new ContentAiService( Mockery::mock( ApiClient::class ) ) )->content_hash( $this->fake_post( 9, 'Body.' ), array(), false );

        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key, $single ) use ( $cached, $expected_hash ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- callback signature mirrors get_post_meta().
                if ( '_statute_seo_focus_keywords' === $key ) {
                    return array();
                }
                if ( SuggestKeywordsHandler::META_KEY === $key ) {
                    return array(
                        'hash'         => $expected_hash,
                        'data'         => $cached,
                        'generated_at' => '2026-05-14 10:00:00',
                    );
                }
                return '';
            }
        );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'suggest_keywords' );

        $service = new ContentAiService( $api );
        $result  = $service->suggest_keywords( 9 );

        $this->assertTrue( $result['cached'] );
        $this->assertSame( $cached, $result['data'] );
    }

    /**
     * Analyze-readability should submit a job and return the receipt on a cache miss.
     *
     * @return void
     */
    public function test_analyze_readability_submits_job_on_cache_miss(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 11, 'Body.' ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $receipt = new JobReceipt( 'job-r', 'queued', 5 );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'analyze_readability' )
            ->once()
            ->andReturn( $receipt );

        $service = new ContentAiService( $api );
        $result  = $service->analyze_readability( 11 );

        $this->assertFalse( $result['cached'] );
        $this->assertSame( $receipt, $result['receipt'] );
    }

    /**
     * Generate-meta should support valid overrides and safely ignore non-scalar ones to avoid crash.
     *
     * @return void
     */
    public function test_generate_meta_handles_overrides_correctly(): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, 'Hello.' ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );

        $receipt = new JobReceipt( 'job-abc', 'queued', 10 );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'generate_meta' )
            ->once()
            ->with(
                7,
                Mockery::type( 'string' ),
                Mockery::on(
                    function ( $context ) {
                        return 'Custom Title' === $context['title'] &&
                            'custom-slug' === $context['slug'] &&
                            'Hello.' === $context['content'];
                    }
                )
            )
            ->andReturn( $receipt );

        $service = new ContentAiService( $api );

        // Pass a mix of valid string overrides, and an invalid non-scalar WP_REST_Request override.
        $dummy_request = Mockery::mock( 'WP_REST_Request' );
        $overrides     = array(
            'post_title'   => 'Custom Title',
            'post_slug'    => 'custom-slug',
            'post_content' => $dummy_request, // Non-scalar, so the saved content is sent.
        );
        $result        = $service->generate_meta( 7, $overrides );

        $this->assertFalse( $result['cached'] );
        $this->assertSame( $receipt, $result['receipt'] );
    }

    /**
     * Each Content AI endpoint, with the ApiClient method that submits it.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}> Service method and ApiClient method.
     */
    public static function endpoints(): array {
        return array(
            'generate meta'       => array( 'generate_meta', 'generate_meta' ),
            'suggest keywords'    => array( 'suggest_keywords', 'suggest_keywords' ),
            'analyze readability' => array( 'analyze_readability', 'analyze_readability' ),
        );
    }

    /**
     * Assert a submission passes the Statute Cloud validation rules for a
     * single-post AI job: post_id an integer of at least 1, content_hash a
     * string of at most 128 characters, context.title a string of at most
     * 255, context.content a non-empty string, context.focus_keywords at most
     * 50 non-empty strings of at most 120, context.tone at most 32 and
     * context.language at most 16 characters, context.force a boolean when set.
     *
     * @since 1.0.0
     *
     * @param mixed $post_id Submitted post ID.
     * @param mixed $hash    Submitted content hash.
     * @param mixed $context Submitted context.
     *
     * @return void
     */
    private function assert_matches_cloud_rules( $post_id, $hash, $context ): void {
        $this->assertIsInt( $post_id );
        $this->assertGreaterThanOrEqual( 1, $post_id );
        $this->assertIsString( $hash );
        $this->assertLessThanOrEqual( 128, strlen( $hash ) );
        $this->assertIsArray( $context );
        $this->assertIsString( $context['title'] );
        $this->assertLessThanOrEqual( 255, mb_strlen( $context['title'] ) );
        $this->assertIsString( $context['content'] );
        $this->assertNotSame( '', $context['content'] );
        $this->assertIsArray( $context['focus_keywords'] );
        $this->assertLessThanOrEqual( 50, count( $context['focus_keywords'] ) );
        foreach ( $context['focus_keywords'] as $keyword ) {
            $this->assertIsString( $keyword );
            $this->assertNotSame( '', $keyword );
            $this->assertLessThanOrEqual( 120, mb_strlen( $keyword ) );
        }
        $this->assertIsString( $context['tone'] );
        $this->assertLessThanOrEqual( 32, mb_strlen( $context['tone'] ) );
        $this->assertIsString( $context['language'] );
        $this->assertLessThanOrEqual( 16, mb_strlen( $context['language'] ) );
        if ( array_key_exists( 'force', $context ) ) {
            $this->assertTrue( $context['force'] );
        }
    }

    /**
     * Every endpoint sends the saved post as plain text (the readability
     * analysis with its paragraphs and headings), the post title and no
     * empty focus keyword, in the shape Statute Cloud validates.
     *
     * @since 1.0.0
     *
     * @dataProvider endpoints
     *
     * @param string $service_method Service method.
     * @param string $api_method     ApiClient method.
     *
     * @return void
     */
    public function test_payload_sends_the_saved_post_in_the_cloud_shape( string $service_method, string $api_method ): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, '<h2>Intro</h2><p>Hello <strong>world</strong>.</p>', 'My post' ) );
        // No focus keywords stored: get_post_meta() returns an empty string.
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );

        $sent = null;
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( $api_method )
            ->once()
            ->andReturnUsing(
                static function ( $post_id, $hash, $context ) use ( &$sent ) {
                    $sent = array( $post_id, $hash, $context );
                    return new JobReceipt( 'job-1', 'queued', 5 );
                }
            );

        ( new ContentAiService( $api ) )->{$service_method}( 7 );

        list( $post_id, $hash, $context ) = $sent;
        $this->assert_matches_cloud_rules( $post_id, $hash, $context );
        $this->assertSame( 7, $post_id );
        $this->assertSame( 64, strlen( $hash ) );
        $this->assertSame( 'My post', $context['title'] );
        $this->assertSame( 'analyze_readability' === $api_method ? "## Intro\n\nHello world." : 'Intro Hello world .', $context['content'] );
        $this->assertSame( array(), $context['focus_keywords'] );
        $this->assertSame( 'professional', $context['tone'] );
        $this->assertSame( 'auto', $context['language'] );
    }

    /**
     * Editor draft values win over the saved post, and a comma-separated
     * keyword draft becomes a list without empty entries.
     *
     * @since 1.0.0
     *
     * @dataProvider endpoints
     *
     * @param string $service_method Service method.
     * @param string $api_method     ApiClient method.
     *
     * @return void
     */
    public function test_payload_prefers_the_editor_draft( string $service_method, string $api_method ): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, '<p>Saved.</p>', 'Saved title' ) );
        Functions\when( 'get_post_meta' )->justReturn( array( 'saved keyword' ) );
        Functions\when( 'get_option' )->justReturn( array() );

        $sent = null;
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( $api_method )
            ->once()
            ->andReturnUsing(
                static function ( $post_id, $hash, $context ) use ( &$sent ) {
                    $sent = array( $post_id, $hash, $context );
                    return new JobReceipt( 'job-1', 'queued', 5 );
                }
            );

        ( new ContentAiService( $api ) )->{$service_method}(
            7,
            array(
                'post_title'     => 'Draft title',
                'post_content'   => '<p>Draft body.</p>',
                'focus_keywords' => 'seo, , ' . str_repeat( 'k', 130 ),
                'force'          => false,
            )
        );

        list( $post_id, $hash, $context ) = $sent;
        $this->assert_matches_cloud_rules( $post_id, $hash, $context );
        $this->assertSame( 'Draft title', $context['title'] );
        $this->assertSame( 'Draft body.', $context['content'] );
        $this->assertSame( array( 'seo', str_repeat( 'k', 120 ) ), $context['focus_keywords'] );
    }

    /**
     * The cache hash covers the draft content, so new content asks again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_content_hash_changes_with_the_draft_content(): void {
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );

        $service = new ContentAiService( Mockery::mock( ApiClient::class ) );
        $post    = $this->fake_post( 7, '<p>Saved.</p>' );

        $this->assertNotSame(
            $service->content_hash( $post, array(), false ),
            $service->content_hash( $post, array( 'post_content' => '<p>Draft.</p>' ), false )
        );
    }

    /**
     * A post without content is refused before anything is sent.
     *
     * @since 1.0.0
     *
     * @dataProvider endpoints
     *
     * @param string $service_method Service method.
     * @param string $api_method     ApiClient method.
     *
     * @return void
     */
    public function test_empty_post_is_refused_without_a_cloud_call( string $service_method, string $api_method ): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, '<p> </p>' ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( $api_method );

        $result = ( new ContentAiService( $api ) )->{$service_method}( 7 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'empty_content', $result->get_error_code() );
    }

    /**
     * A password protected post is refused before anything is sent, even
     * with draft content from the editor.
     *
     * @since 1.0.0
     *
     * @dataProvider endpoints
     *
     * @param string $service_method Service method.
     * @param string $api_method     ApiClient method.
     *
     * @return void
     */
    public function test_protected_post_is_refused_without_a_cloud_call( string $service_method, string $api_method ): void {
        $post                = $this->fake_post( 7, '<p>Secret body.</p>' );
        $post->post_password = 'secret';
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( $api_method );

        $result = ( new ContentAiService( $api ) )->{$service_method}( 7, array( 'post_content' => '<p>Secret draft.</p>' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'password_protected', $result->get_error_code() );
    }

    /**
     * A job whose pending record still exists is reported as queued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_job_status_is_queued_while_the_job_is_pending(): void {
        $this->stub_pending_jobs();
        PendingJobs::add(
            'job-1',
            array(
                'post_id' => 7,
                'type'    => 'generate_meta',
            )
        );

        $service = new ContentAiService( Mockery::mock( ApiClient::class ) );

        $this->assertSame( array( 'status' => 'queued' ), $service->job_status( 'generate_meta', 7, 'job-1', 'abc' ) );
    }

    /**
     * A finished job returns the result cached under the submitted hash.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_job_status_returns_the_cached_result_once_the_job_finished(): void {
        $this->stub_pending_jobs();
        $data = array( 'related_keywords' => array( 'seo' ) );
        Functions\expect( 'get_post_meta' )
            ->once()
            ->with( 7, SuggestKeywordsHandler::META_KEY, true )
            ->andReturn(
                array(
                    'hash' => 'abc',
                    'data' => $data,
                )
            );

        $service = new ContentAiService( Mockery::mock( ApiClient::class ) );

        $this->assertSame(
            array(
                'status' => 'completed',
                'data'   => $data,
            ),
            $service->job_status( 'suggest_keywords', 7, 'job-1', 'abc' )
        );
    }

    /**
     * A finished job without a result under the submitted hash failed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_job_status_fails_when_the_job_finished_without_a_result(): void {
        $this->stub_pending_jobs();
        Functions\when( 'get_post_meta' )->justReturn(
            array(
                'hash' => 'older',
                'data' => array( 'titles' => array( 'Old' ) ),
            )
        );

        $service = new ContentAiService( Mockery::mock( ApiClient::class ) );
        $status  = $service->job_status( 'generate_meta', 7, 'job-1', 'abc' );

        $this->assertSame( 'failed', $status['status'] );
        $this->assertNotEmpty( $status['message'] );
    }

    /**
     * A job ID of another post or tool is never reported as queued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_job_status_fails_for_a_job_of_another_post_or_tool(): void {
        $this->stub_pending_jobs();
        PendingJobs::add(
            'job-1',
            array(
                'post_id' => 8,
                'type'    => 'generate_meta',
            )
        );
        PendingJobs::add(
            'job-2',
            array(
                'post_id' => 7,
                'type'    => 'suggest_keywords',
            )
        );

        $service = new ContentAiService( Mockery::mock( ApiClient::class ) );

        $this->assertSame( 'failed', $service->job_status( 'generate_meta', 7, 'job-1', 'abc' )['status'] );
        $this->assertSame( 'failed', $service->job_status( 'generate_meta', 7, 'job-2', 'abc' )['status'] );
    }

    /**
     * An unknown job type fails without reading any store.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_job_status_fails_for_an_unknown_type(): void {
        $service = new ContentAiService( Mockery::mock( ApiClient::class ) );

        $this->assertSame( 'failed', $service->job_status( 'optimize', 7, 'job-1', 'abc' )['status'] );
    }

    /**
     * Keep post meta in memory and record each job the cloud double accepts as pending.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $meta Post meta of post 7, keyed by meta key.
     *
     * @return void
     */
    private function stub_post_meta( array &$meta ): void {
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, 'Hello.' ) );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) use ( &$meta ) {
                return $meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$meta ) {
                $meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            static function ( $post_id, $key ) use ( &$meta ) {
                unset( $meta[ $key ] );
                return true;
            }
        );
    }

    /**
     * Cloud double that queues one job per call, recorded as pending like ApiClient does.
     *
     * @since 1.0.0
     *
     * @param int $times Calls expected.
     *
     * @return ApiClient Double.
     */
    private function queuing_api( int $times ): ApiClient {
        $count = 0;
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'generate_meta' )
            ->times( $times )
            ->andReturnUsing(
                static function ( $post_id, $hash ) use ( &$count ) {
                    $job_id = 'job-' . ( ++$count );
                    PendingJobs::add(
                        $job_id,
                        array(
                            'post_id'      => $post_id,
                            'type'         => 'generate_meta',
                            'content_hash' => $hash,
                        )
                    );
                    return new JobReceipt( $job_id, 'queued', 5 );
                }
            );
        return $api;
    }

    /**
     * Asking again for the same content while its job runs returns that job
     * instead of paying for a second one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_identical_request_while_pending_reuses_the_running_job(): void {
        $meta = array();
        $this->stub_post_meta( $meta );
        $service = new ContentAiService( $this->queuing_api( 1 ) );

        $first  = $service->generate_meta( 7 );
        $second = $service->generate_meta( 7 );

        $this->assertFalse( $second['cached'] );
        $this->assertSame( $first['hash'], $second['hash'] );
        $this->assertSame( 'job-1', $second['receipt']->job_id );
    }

    /**
     * Regenerate is a new paid request by choice, so it is sent while an older job runs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_forced_request_while_pending_submits_a_new_job(): void {
        $meta = array();
        $this->stub_post_meta( $meta );
        $service = new ContentAiService( $this->queuing_api( 2 ) );

        $service->generate_meta( 7 );
        $forced = $service->generate_meta( 7, array( 'force' => true ) );

        $this->assertSame( 'job-2', $forced['receipt']->job_id );
        $this->assertSame( 'job-2', $service->latest_job( 'generate_meta', 7 )['job_id'] );
    }

    /**
     * Changed content is a different request, so it is sent while a job for the old content runs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_request_for_changed_content_while_pending_submits_a_new_job(): void {
        $meta = array();
        $this->stub_post_meta( $meta );
        $service = new ContentAiService( $this->queuing_api( 2 ) );

        $service->generate_meta( 7 );
        $changed = $service->generate_meta( 7, array( 'post_content' => 'Hello again.' ) );

        $this->assertSame( 'job-2', $changed['receipt']->job_id );
    }

    /**
     * A job whose pending record expired without a webhook no longer blocks a new request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_request_after_the_pending_record_expired_submits_a_new_job(): void {
        $meta = array();
        $this->stub_post_meta( $meta );
        $service = new ContentAiService( $this->queuing_api( 2 ) );

        $service->generate_meta( 7 );
        $this->pending_jobs = array();
        $again              = $service->generate_meta( 7 );

        $this->assertSame( 'job-2', $again['receipt']->job_id );
    }

    /**
     * The latest job reads queued while it runs, completed once its result
     * is stored, and idle when its result was replaced or it never ran.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_latest_job_reports_running_then_its_result(): void {
        $meta = array();
        $this->stub_post_meta( $meta );
        $service = new ContentAiService( $this->queuing_api( 1 ) );

        $this->assertSame( array( 'status' => 'idle' ), $service->latest_job( 'generate_meta', 7 ) );

        $queued = $service->generate_meta( 7 );
        $this->assertSame(
            array(
                'status' => 'queued',
                'job_id' => 'job-1',
                'hash'   => $queued['hash'],
            ),
            $service->latest_job( 'generate_meta', 7 )
        );

        // The webhook stores the result and forgets the pending record.
        $meta[ GenerateMetaHandler::META_KEY ] = array(
            'hash' => $queued['hash'],
            'data' => array( 'titles' => array( 'T' ) ),
        );
        PendingJobs::delete( 'job-1' );
        $this->assertSame(
            array(
                'status' => 'completed',
                'data'   => array( 'titles' => array( 'T' ) ),
            ),
            $service->latest_job( 'generate_meta', 7 )
        );

        $meta[ GenerateMetaHandler::META_KEY ]['hash'] = 'other-content';
        $this->assertSame( array( 'status' => 'idle' ), $service->latest_job( 'generate_meta', 7 ) );
        $this->assertSame( array( 'status' => 'idle' ), $service->latest_job( 'suggest_keywords', 7 ) );
    }

    /**
     * The readability analysis gets the paragraphs and headings of the post, so
     * its findings point at the right paragraph; the other tools keep the flat text.
     *
     * @return void
     */
    public function test_readability_sends_paragraphs_and_headings(): void {
        $html = '<h2>Intro</h2><p>First paragraph.</p><p>Second paragraph.</p>';
        Functions\when( 'get_post' )->justReturn( $this->fake_post( 7, $html ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_option' )->justReturn( array() );

        $sent    = array();
        $receipt = new JobReceipt( 'job-abc', 'queued', 10 );
        $api     = Mockery::mock( ApiClient::class );
        foreach ( array( 'analyze_readability', 'generate_meta' ) as $method ) {
            $api->shouldReceive( $method )
                ->once()
                ->andReturnUsing(
                    static function ( $post_id, $hash, $context ) use ( &$sent, $method, $receipt ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- callback signature mirrors the ApiClient method.
                        $sent[ $method ] = $context['content'];
                        return $receipt;
                    }
                );
        }

        $service = new ContentAiService( $api );
        $service->analyze_readability( 7 );
        $service->generate_meta( 7 );

        $this->assertSame( "## Intro\n\nFirst paragraph.\n\nSecond paragraph.", $sent['analyze_readability'] );
        $this->assertSame( 'Intro First paragraph. Second paragraph.', $sent['generate_meta'] );
    }
}
