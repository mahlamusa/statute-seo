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
use StatuteSeo\Cloud\Jobs\SuggestKeywordsHandler;
use StatuteSeo\Services\ContentAiService;

/**
 * ContentAiService test suite.
 *
 * @covers \StatuteSeo\Services\ContentAiService
 */
class ContentAiServiceTest extends TestCase {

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
     * Build a fake WP_Post-like object.
     *
     * @param int    $id      Post ID.
     * @param string $content Post content.
     *
     * @return object Stub post object with ID and post_content properties.
     */
    private function fake_post( int $id, string $content ): object {
        $post               = new \stdClass();
        $post->ID           = $id;
        $post->post_content = $content;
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

        $h1 = $service->content_hash( 1, 'Hello world.' );
        $h2 = $service->content_hash( 1, 'Hello world.' );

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

        $h1 = $service->content_hash( 1, 'Hello world.' );
        $h2 = $service->content_hash( 1, 'Hello universe.' );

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
        $h1 = $service->content_hash( 1, 'Hello.' );

        Functions\when( 'get_post_meta' )->justReturn( array( 'one', 'two' ) );
        $h2 = $service->content_hash( 1, 'Hello.' );

        $this->assertNotSame( $h1, $h2 );
    }

    /**
     * Changing the tone setting should produce a different hash.
     *
     * @return void
     */
    public function test_content_hash_changes_when_tone_changes(): void {
        Functions\when( 'get_post_meta' )->justReturn( array() );

        $api     = Mockery::mock( ApiClient::class );
        $service = new ContentAiService( $api );

        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'professional',
                    'language' => 'auto',
                ),
            )
        );
        $h1 = $service->content_hash( 1, 'Hello.' );

        Functions\when( 'get_option' )->justReturn(
            array(
                'content_ai' => array(
                    'tone'     => 'casual',
                    'language' => 'auto',
                ),
            )
        );
        $h2 = $service->content_hash( 1, 'Hello.' );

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
        $expected_hash = ( new ContentAiService( Mockery::mock( ApiClient::class ) ) )->content_hash( 7, 'Hello.' );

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
        $expected_hash = ( new ContentAiService( Mockery::mock( ApiClient::class ) ) )->content_hash( 9, 'Body.' );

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
                    function( $context ) {
                        return $context['title'] === 'Custom Title' &&
                            $context['slug'] === 'custom-slug' &&
                            ! isset( $context['content'] );
                    }
                )
            )
            ->andReturn( $receipt );

        $service = new ContentAiService( $api );
        
        // Pass a mix of valid string overrides, and an invalid non-scalar WP_REST_Request override
        $dummy_request = Mockery::mock( 'WP_REST_Request' );
        $overrides = array(
            'post_title'   => 'Custom Title',
            'post_slug'    => 'custom-slug',
            'post_content' => $dummy_request, // non-scalar should be ignored
        );
        $result = $service->generate_meta( 7, $overrides );

        $this->assertFalse( $result['cached'] );
        $this->assertSame( $receipt, $result['receipt'] );
    }
}
