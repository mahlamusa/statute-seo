<?php
/**
 * Tests for SocialImageSource and the social image criteria.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\Criteria\OgImagePresent;
use StatuteSeo\Audit\Criteria\TwitterCardPresent;
use StatuteSeo\Frontend\SocialImageSource;
use StatuteSeo\Settings;
use WP_Post;

/**
 * Covers the featured-image fallback of the Open Graph and Twitter images and
 * that the audit criteria read the same source as the output.
 *
 * @covers \StatuteSeo\Frontend\SocialImageSource
 * @covers \StatuteSeo\Audit\Criteria\OgImagePresent
 * @covers \StatuteSeo\Audit\Criteria\TwitterCardPresent
 */
class SocialImageSourceTest extends TestCase {

    /**
     * Post meta for post 5.
     *
     * @var array<string, string>
     */
    private array $meta = array();

    /**
     * Featured image attachment ID of post 5.
     *
     * @var int
     */
    private int $thumbnail = 0;

    /**
     * Set up Brain\Monkey and post data stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta      = array();
        $this->thumbnail = 0;

        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'get_post_thumbnail_id' )->alias(
            function () {
                return $this->thumbnail;
            }
        );
        Functions\when( 'wp_get_attachment_url' )->alias(
            static function ( $id ) {
                return 'https://example.test/uploads/' . $id . '.jpg';
            }
        );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * The featured image is the fallback for both images.
     *
     * @return void
     */
    public function test_featured_image_fallback(): void {
        $this->assertSame( '', SocialImageSource::og_image_url( 5 ) );
        $this->assertSame( '', SocialImageSource::twitter_image_url( 5 ) );

        $this->thumbnail = 12;
        $this->assertSame( 'https://example.test/uploads/12.jpg', SocialImageSource::og_image_url( 5 ) );
        $this->assertSame( 'https://example.test/uploads/12.jpg', SocialImageSource::twitter_image_url( 5 ) );
    }

    /**
     * Network-specific images win, and Twitter falls back to the Facebook image.
     *
     * @return void
     */
    public function test_specific_images_take_priority(): void {
        $this->thumbnail                           = 12;
        $this->meta['_statute_seo_facebook_image'] = 'https://example.test/fb.jpg';
        $this->assertSame( 'https://example.test/fb.jpg', SocialImageSource::og_image_url( 5 ) );
        $this->assertSame( 'https://example.test/fb.jpg', SocialImageSource::twitter_image_url( 5 ) );

        $this->meta['_statute_seo_twitter_image'] = 'https://example.test/tw.jpg';
        $this->assertSame( 'https://example.test/tw.jpg', SocialImageSource::twitter_image_url( 5 ) );

        $this->meta['_statute_seo_twitter_use_facebook'] = 'on';
        $this->assertSame( 'https://example.test/fb.jpg', SocialImageSource::twitter_image_url( 5 ) );
    }

    /**
     * Both criteria pass on a post that only has a featured image, and fail without any image.
     *
     * @return void
     */
    public function test_criteria_follow_the_output_source(): void {
        $post     = new WP_Post();
        $post->ID = 5;
        $ctx      = Mockery::mock( AuditContext::class );
        $ctx->shouldReceive( 'head' )
            ->with( 'https://example.test/uploads/12.jpg' )
            ->andReturn(
                array(
                    'code' => 200,
                    'size' => 1000,
                )
            );

        $this->assertSame( 'fail', ( new OgImagePresent() )->evaluate( $post, $ctx )->status );
        $this->assertSame( 'fail', ( new TwitterCardPresent() )->evaluate( $post, $ctx )->status );

        $this->thumbnail = 12;
        $this->assertSame( 'pass', ( new OgImagePresent() )->evaluate( $post, $ctx )->status );
        $this->assertSame( 'pass', ( new TwitterCardPresent() )->evaluate( $post, $ctx )->status );
    }

    /**
     * A Facebook image alone satisfies the Twitter check, matching the Twitter output fallback.
     *
     * @return void
     */
    public function test_twitter_criterion_accepts_facebook_image(): void {
        $post                                      = new WP_Post();
        $post->ID                                  = 5;
        $this->meta['_statute_seo_facebook_image'] = 'https://example.test/fb.jpg';
        $ctx                                       = Mockery::mock( AuditContext::class );
        $ctx->shouldReceive( 'head' )->andReturn(
            array(
                'code' => 200,
                'size' => null,
            )
        );

        $this->assertSame( 'pass', ( new TwitterCardPresent() )->evaluate( $post, $ctx )->status );
    }

    /**
     * The Open Graph criterion counts the default image from Settings > Social, which the output uses for a post without an image.
     *
     * @return void
     */
    public function test_og_criterion_counts_default_image(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $key ) {
                return Settings::OPTION_KEY === $key ? array( 'social' => array( 'default_og_image' => 'https://example.test/default.jpg' ) ) : array();
            }
        );
        $post     = new WP_Post();
        $post->ID = 5;
        $ctx      = Mockery::mock( AuditContext::class );
        $ctx->shouldReceive( 'head' )
            ->with( 'https://example.test/default.jpg' )
            ->andReturn(
                array(
                    'code' => 200,
                    'size' => 1000,
                )
            );

        $this->assertSame( '', SocialImageSource::og_image_url( 5 ) );
        $this->assertSame( 'pass', ( new OgImagePresent() )->evaluate( $post, $ctx )->status );
    }

    /**
     * The alt text follows the image that is picked, and only Media Library images have one.
     *
     * @return void
     */
    public function test_image_alt_follows_the_picked_image(): void {
        $alts = array(
            12 => 'Raised beds in a back garden',
            30 => '<b>Share card</b> for the post ',
            40 => 'X card',
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) use ( $alts ) {
                if ( '_wp_attachment_image_alt' === $key ) {
                    return $alts[ $id ] ?? '';
                }
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );

        $this->assertSame( '', SocialImageSource::og_image_alt( 5 ) );

        $this->thumbnail = 12;
        $this->assertSame( 'Raised beds in a back garden', SocialImageSource::og_image_alt( 5 ) );
        $this->assertSame( 'Raised beds in a back garden', SocialImageSource::twitter_image_alt( 5 ) );

        $this->meta['_statute_seo_facebook_image'] = 'https://example.test/pasted.jpg';
        $this->assertSame( '', SocialImageSource::og_image_alt( 5 ) );

        $this->meta['_statute_seo_facebook_image_id'] = '30';
        $this->assertSame( 'Share card for the post', SocialImageSource::og_image_alt( 5 ) );

        $this->meta['_statute_seo_twitter_image']    = 'https://example.test/tw.jpg';
        $this->meta['_statute_seo_twitter_image_id'] = '40';
        $this->assertSame( 'X card', SocialImageSource::twitter_image_alt( 5 ) );

        $this->meta['_statute_seo_twitter_use_facebook'] = 'on';
        $this->assertSame( 'Share card for the post', SocialImageSource::twitter_image_alt( 5 ) );
    }
}
