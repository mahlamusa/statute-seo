<?php
/**
 * Tests that the audit requests images on other sites only once the user opts in.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Closure;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\Criteria\ImageWeightUnderThreshold;
use StatuteSeo\Audit\Criteria\OgImagePresent;
use StatuteSeo\Audit\Criteria\TwitterCardPresent;
use StatuteSeo\Audit\CriterionResult;
use stdClass;
use WP_Error;
use WP_Post;

/**
 * Images on this site are always checked; images on other sites only once
 * Check links and images on other sites is on.
 *
 * Brain Monkey replaces the WordPress HTTP functions, so the tests assert that
 * wp_remote_head() and wp_remote_get() are never called instead of hooking
 * pre_http_request.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\AuditContext
 * @covers \StatuteSeo\Audit\Criteria\ImageWeightUnderThreshold
 * @covers \StatuteSeo\Audit\Criteria\OgImagePresent
 * @covers \StatuteSeo\Audit\Criteria\TwitterCardPresent
 */
class AuditContextOtherSiteTest extends TestCase {

    /**
     * Stored plugin settings returned by get_option.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>
     */
    private array $stored = array();

    /**
     * Set up Brain\Monkey and the WordPress functions the audit uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->stored = array();
        Functions\when( '__' )->returnArg();
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\when( 'size_format' )->alias(
            static function ( $bytes ) {
                return round( $bytes / 1024 ) . ' KB';
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return 'statute_seo_settings' === $name ? $this->stored : $fallback;
            }
        );
        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'site_url' )->justReturn( 'https://example.test/wp' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'get_site_transient' )->justReturn( false );
        Functions\when( 'set_site_transient' )->justReturn( true );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['response']['code'];
            }
        );
        Functions\when( 'wp_remote_retrieve_header' )->alias(
            static function ( $response, $header ) {
                return $response['headers'][ $header ] ?? '';
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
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
     * Build an audit context without running its constructor.
     *
     * @since 1.0.0
     *
     * @param string $content_html Post HTML the criteria read.
     *
     * @return AuditContext The context.
     */
    private function context( string $content_html = '' ): AuditContext {
        $ctx = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();
        Closure::bind(
            static function ( AuditContext $context ) use ( $content_html ): void {
                $context->content_html = $content_html;
            },
            null,
            AuditContext::class
        )( $ctx );

        return $ctx;
    }

    /**
     * Answer every HEAD request with a 200 and the given size.
     *
     * @since 1.0.0
     *
     * @param int $size Content-Length to report.
     *
     * @return void
     */
    private function answer_head_with_size( int $size ): void {
        Functions\when( 'wp_remote_head' )->justReturn(
            array(
                'response' => array( 'code' => 200 ),
                'headers'  => array( 'content-length' => (string) $size ),
            )
        );
    }

    /**
     * Run the image weight criterion against the given content.
     *
     * @since 1.0.0
     *
     * @param string $content_html Post HTML.
     *
     * @return CriterionResult The result.
     */
    private function evaluate_image_weight( string $content_html ): CriterionResult {
        $post     = new WP_Post( new stdClass() );
        $post->ID = 7;

        return ( new ImageWeightUnderThreshold() )->evaluate( $post, $this->context( $content_html ) );
    }

    /**
     * By default an image on another site gets no request, and is reported as not checked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_on_other_site_is_not_requested_by_default(): void {
        Functions\expect( 'wp_remote_head' )->never();
        Functions\expect( 'wp_remote_get' )->never();

        $this->assertSame(
            array(
                'code' => AuditContext::NOT_CHECKED_OTHER_SITE,
                'size' => null,
            ),
            $this->context()->head( 'https://cdn.other.test/og.jpg' )
        );
    }

    /**
     * A cached result for an image on another site is not used either.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cached_result_for_other_site_is_not_used_by_default(): void {
        Functions\when( 'get_site_transient' )->justReturn(
            array(
                'code' => 200,
                'size' => 10,
            )
        );
        Functions\expect( 'wp_remote_head' )->never();

        $this->assertSame( AuditContext::NOT_CHECKED_OTHER_SITE, $this->context()->head( 'https://cdn.other.test/og.jpg' )['code'] );
    }

    /**
     * With the opt-in on, an image on another site is requested through the
     * safe request functions, which refuse local and private addresses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_on_other_site_is_requested_once_opted_in(): void {
        $this->stored = array( 'broken_links' => array( 'check_external' => true ) );
        Functions\expect( 'wp_remote_head' )->never();
        Functions\expect( 'wp_safe_remote_head' )->once()->with( 'https://cdn.other.test/og.jpg', Mockery::any() )->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'headers'  => array( 'content-length' => '1234' ),
            )
        );

        $this->assertSame(
            array(
                'code' => 200,
                'size' => 1234,
            ),
            $this->context()->head( 'https://cdn.other.test/og.jpg' )
        );
    }

    /**
     * Images on this site, by home address, WordPress address or relative URL, are always requested.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_images_on_this_site_are_requested_by_default(): void {
        Functions\when( 'site_url' )->justReturn( 'https://wp.example.test' );
        Functions\expect( 'wp_safe_remote_head' )->never();
        Functions\expect( 'wp_remote_head' )->times( 3 )->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'headers'  => array( 'content-length' => '50' ),
            )
        );

        $ctx = $this->context();
        foreach ( array( 'https://example.test/a.jpg', 'https://wp.example.test/b.jpg', '/wp-content/uploads/c.jpg' ) as $url ) {
            $this->assertSame( 200, $ctx->head( $url )['code'], $url );
        }
    }

    /**
     * A post whose images are all on other sites gets an info result naming the setting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_weight_reports_images_on_other_sites_as_not_checked(): void {
        Functions\expect( 'wp_remote_head' )->never();

        $result = $this->evaluate_image_weight( '<img src="https://cdn.other.test/a.jpg"><img src="https://cdn.other.test/b.jpg">' );

        $this->assertSame( 'info', $result->status );
        $this->assertStringContainsString( 'All 2 images are on other sites, so they were not checked.', $result->message );
        $this->assertStringContainsString( 'Check links and images on other sites', $result->message );
    }

    /**
     * With images on both sites, light images on this site do not make the check pass.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_weight_with_mixed_images_is_info_when_own_images_are_light(): void {
        $this->answer_head_with_size( 1000 );

        $result = $this->evaluate_image_weight( '<img src="https://example.test/a.jpg"><img src="https://cdn.other.test/b.jpg">' );

        $this->assertSame( 'info', $result->status );
        $this->assertStringContainsString( '1 image is on another site, so it was not checked. The images on this site are under 500 KB.', $result->message );
    }

    /**
     * A heavy image on this site still fails when other images were not checked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_weight_with_mixed_images_fails_on_a_heavy_own_image(): void {
        $this->answer_head_with_size( 5000000 );

        $result = $this->evaluate_image_weight( '<img src="https://cdn.other.test/b.jpg"><img src="https://example.test/a.jpg">' );

        $this->assertSame( 'fail', $result->status );
    }

    /**
     * Give the post a Facebook and a Twitter image at the given address.
     *
     * @since 1.0.0
     *
     * @param string $url Image address.
     *
     * @return WP_Post The post.
     */
    private function post_with_social_image( string $url ): WP_Post {
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) use ( $url ) {
                return in_array( $key, array( '_statute_seo_facebook_image', '_statute_seo_twitter_image' ), true ) ? $url : '';
            }
        );

        $post     = new WP_Post( new stdClass() );
        $post->ID = 7;

        return $post;
    }

    /**
     * By default an Open Graph image on another site is reported as not checked, without a request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_og_image_on_other_site_is_info_by_default(): void {
        Functions\expect( 'wp_remote_head' )->never();
        Functions\expect( 'wp_remote_get' )->never();

        $result = ( new OgImagePresent() )->evaluate( $this->post_with_social_image( 'https://cdn.other.test/og.jpg' ), $this->context() );

        $this->assertSame( 'info', $result->status );
        $this->assertStringContainsString( 'The Open Graph image https://cdn.other.test/og.jpg is on another site, so it was not checked.', $result->message );
        $this->assertStringContainsString( 'Check links and images on other sites', $result->message );
    }

    /**
     * By default a Twitter Card image on another site is reported as not checked, without a request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_twitter_image_on_other_site_is_info_by_default(): void {
        Functions\expect( 'wp_remote_head' )->never();
        Functions\expect( 'wp_remote_get' )->never();

        $result = ( new TwitterCardPresent() )->evaluate( $this->post_with_social_image( 'https://cdn.other.test/tw.jpg' ), $this->context() );

        $this->assertSame( 'info', $result->status );
        $this->assertStringContainsString( 'The Twitter Card image https://cdn.other.test/tw.jpg is on another site, so it was not checked.', $result->message );
    }

    /**
     * With the opt-in on, an Open Graph image on another site is checked as before.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_og_image_on_other_site_is_checked_once_opted_in(): void {
        $this->stored = array( 'broken_links' => array( 'check_external' => true ) );
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'headers'  => array( 'content-length' => '1000' ),
            )
        );

        $result = ( new OgImagePresent() )->evaluate( $this->post_with_social_image( 'https://cdn.other.test/og.jpg' ), $this->context() );

        $this->assertSame( 'pass', $result->status );
    }

    /**
     * Only a whole leading www. label is ignored when telling this site from others.
     *
     * The site www.web.com must not treat eb.com as its own, and
     * w.example.com is another site than example.com.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_only_a_leading_www_label_counts_as_the_same_site(): void {
        Functions\when( 'home_url' )->justReturn( 'https://www.web.com' );
        Functions\when( 'site_url' )->justReturn( 'https://www.web.com' );
        Functions\expect( 'wp_remote_head' )->once()->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'headers'  => array( 'content-length' => '50' ),
            )
        );

        $ctx = $this->context();
        $this->assertSame( 200, $ctx->head( 'https://web.com/a.jpg' )['code'] );
        $this->assertSame( AuditContext::NOT_CHECKED_OTHER_SITE, $ctx->head( 'https://eb.com/b.jpg' )['code'] );
        $this->assertSame( AuditContext::NOT_CHECKED_OTHER_SITE, $ctx->head( 'https://w.web.com/c.jpg' )['code'] );
    }
}
