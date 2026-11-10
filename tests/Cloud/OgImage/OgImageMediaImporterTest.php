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
use WP_Error;
use WP_Post;

/**
 * Importing a rendered image into the Media Library.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageMediaImporter
 * @since 1.0.0
 */
class OgImageMediaImporterTest extends TestCase {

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
        return new WP_Post( (object) array( 'ID' => 5 ) );
    }

    /**
     * A URL that is not http(s) is refused without a download.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refuses_non_http_url(): void {
        Functions\expect( 'get_posts' )->never();

        $result = ( new OgImageMediaImporter() )->import( '', $this->post() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'og_image_invalid_url', $result->get_error_code() );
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
}
