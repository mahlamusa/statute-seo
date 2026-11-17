<?php
/**
 * Tests for OgImageMediaImporter.
 *
 * @package StatuteSeo\Tests\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\OgImage;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\OgImage\OgImageMediaImporter;
use StatuteSeo\Tests\Support\MetaSlashing;
use WP_Error;
use WP_Post;

/**
 * Importing a rendered image into the Media Library.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageMediaImporter
 * @since 1.0.0
 */
class OgImageMediaImporterTest extends TestCase {

    use MetaSlashing;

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
        Functions\when( 'wp_get_attachment_url' )->justReturn( 'https://site.example/uploads/social.png' );
        Functions\when( 'wp_get_attachment_metadata' )->justReturn(
            array(
                'width'  => 1200,
                'height' => 630,
            )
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
     * A post.
     *
     * @since 1.0.0
     *
     * @return WP_Post Post 5.
     */
    private function post(): WP_Post {
        return new WP_Post(
            (object) array(
                'ID'         => 5,
                'post_title' => 'Tom &amp; Jerry',
            )
        );
    }

    /**
     * A URL that is not http(s) is refused without a download.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refuses_non_https_url(): void {
        Functions\expect( 'get_posts' )->never();
        Functions\expect( 'download_url' )->never();

        foreach ( array( '', 'http://cdn.example/a.png', 'file:///etc/passwd' ) as $url ) {
            $result = ( new OgImageMediaImporter() )->import( $url, $this->post() );

            $this->assertInstanceOf( WP_Error::class, $result );
            $this->assertSame( 'og_image_invalid_url', $result->get_error_code() );
        }
    }

    /**
     * A downloaded file that is not an image is deleted and refused.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refuses_download_that_is_not_an_image(): void {
        Functions\when( 'get_posts' )->justReturn( array() );
        Functions\when( 'download_url' )->justReturn( '/tmp/social.tmp' );
        Functions\when( 'wp_get_image_mime' )->justReturn( false );
        Functions\expect( 'wp_delete_file' )->once()->with( '/tmp/social.tmp' );
        Functions\expect( 'media_handle_sideload' )->never();

        $result = ( new OgImageMediaImporter() )->import( 'https://cdn.example/a.png', $this->post() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'og_image_not_an_image', $result->get_error_code() );
    }

    /**
     * A new image is saved with the extension of its type, the raw post title and its cloud URL.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sideloads_new_image(): void {
        Functions\when( 'get_posts' )->justReturn( array() );
        Functions\when( 'download_url' )->justReturn( '/tmp/social.tmp' );
        Functions\when( 'wp_get_image_mime' )->justReturn( 'image/jpeg' );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'sanitize_file_name' )->returnArg();
        Functions\expect( 'media_handle_sideload' )
            ->once()
            ->with(
                Mockery::on(
                    function ( $file ) {
                        return '/tmp/social.tmp' === $file['tmp_name'] && str_ends_with( $file['name'], '.jpg' );
                    }
                ),
                5,
                'Social image: Tom & Jerry'
            )
            ->andReturn( 77 );
        Functions\expect( 'update_post_meta' )->once()->with( 77, OgImageMediaImporter::SOURCE_META, 'https://cdn.example/a.jpg' );
        Functions\expect( 'update_post_meta' )->once()->with( 77, '_wp_attachment_image_alt', 'Tom & Jerry' );

        $result = ( new OgImageMediaImporter() )->import( 'https://cdn.example/a.jpg', $this->post() );

        $this->assertSame( 77, $result['attachment_id'] );
    }

    /**
     * An image already imported from the same cloud URL is reused.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reuses_attachment_imported_from_same_url(): void {
        Functions\expect( 'get_posts' )
            ->once()
            ->with(
                Mockery::on(
                    function ( $args ) {
                        return OgImageMediaImporter::SOURCE_META === $args['meta_key'] && 'https://cdn.example/a.png' === $args['meta_value'];
                    }
                )
            )
            ->andReturn( array( 42 ) );
        Functions\expect( 'download_url' )->never();

        $this->assertSame(
            array(
                'attachment_id' => 42,
                'url'           => 'https://site.example/uploads/social.png',
                'width'         => 1200,
                'height'        => 630,
            ),
            ( new OgImageMediaImporter() )->import( 'https://cdn.example/a.png', $this->post() )
        );
    }

    /**
     * The alt text keeps backslashes, quotes and accents from the post title.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_alt_text_round_trips_with_backslashes(): void {
        $title = 'C:\\path\\to "quoted" Café';
        $meta  = array();
        $this->stub_wp_slash();
        Functions\when( 'get_posts' )->justReturn( array() );
        Functions\when( 'download_url' )->justReturn( '/tmp/social.tmp' );
        Functions\when( 'wp_get_image_mime' )->justReturn( 'image/png' );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'sanitize_file_name' )->returnArg();
        Functions\when( 'media_handle_sideload' )->justReturn( 77 );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $id, $key, $value ) use ( &$meta ) {
                $meta[ $key ] = self::meta_unslash( $value );
                return true;
            }
        );

        $post = new WP_Post(
            (object) array(
                'ID'         => 5,
                'post_title' => $title,
            )
        );
        ( new OgImageMediaImporter() )->import( 'https://cdn.example/a.png', $post );

        $this->assertSame( $title, $meta['_wp_attachment_image_alt'] );
    }
}
