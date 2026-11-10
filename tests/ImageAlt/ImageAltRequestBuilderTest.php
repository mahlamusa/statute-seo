<?php
/**
 * Tests for the image alt text request builder and batch splitter.
 *
 * @package StatuteSeo\Tests\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\ImageAlt;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\ImageAlt\ImageAltBatcher;
use StatuteSeo\ImageAlt\ImageAltRequestBuilder;

/**
 * Request builder and batcher test suite.
 *
 * @covers \StatuteSeo\ImageAlt\ImageAltRequestBuilder
 * @covers \StatuteSeo\ImageAlt\ImageAltBatcher
 */
class ImageAltRequestBuilderTest extends TestCase {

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
        Functions\when( 'wp_parse_url' )->alias(
            function ( $url, $component = -1 ) {
                return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Test stand-in for wp_parse_url().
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
     * Public https hosts qualify; local, private and plain http ones do not.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_is_public_url(): void {
        $this->assertTrue( ImageAltRequestBuilder::is_public_url( 'https://example.com/wp-content/uploads/a.jpg' ) );
        $this->assertTrue( ImageAltRequestBuilder::is_public_url( 'https://8.8.8.8/a.jpg' ) );

        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'http://example.com/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://localhost/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://shop.localhost/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://nimbyms.local/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://site.test/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://intranet/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://192.168.1.10/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://127.0.0.1/a.jpg' ) );
        $this->assertFalse( ImageAltRequestBuilder::is_public_url( 'https://[::1]/a.jpg' ) );
    }

    /**
     * A URL body carries the URL, keyword and language; a data body the base64 file.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_body_sends_url_or_data(): void {
        $path = tempnam( sys_get_temp_dir(), 'alt' );
        file_put_contents( $path, 'image-bytes' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        $item = array(
            'attachment_id' => 9,
            'path'          => $path,
            'url'           => 'https://example.com/a.jpg',
            'bytes'         => 11,
            'public'        => true,
            'focus_keyword' => 'red shoes',
        );

        $this->assertSame(
            array(
                'attachment_id' => 9,
                'image_url'     => 'https://example.com/a.jpg',
                'focus_keyword' => 'red shoes',
                'language'      => 'en',
            ),
            ImageAltRequestBuilder::body( $item, false, 'en' )
        );

        $data = ImageAltRequestBuilder::body( $item, true, '' );
        $this->assertSame( base64_encode( 'image-bytes' ), $data['image_data'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Expected value.
        $this->assertArrayNotHasKey( 'image_url', $data );
        $this->assertArrayNotHasKey( 'language', $data );

        unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
        $this->assertNull( ImageAltRequestBuilder::body( $item, true, 'en' ) );
    }

    /**
     * Only real image files inside the uploads directory are picked; symlinks, paths outside it, fake images and oversized files are not.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_build_reads_only_image_files_inside_uploads(): void {
        $root    = sys_get_temp_dir() . '/statute-alt-' . uniqid();
        $uploads = $root . '/uploads';
        mkdir( $uploads . '/2024', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture.
        $png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- One pixel PNG fixture.
        file_put_contents( $uploads . '/2024/real.png', $png ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        file_put_contents( $uploads . '/2024/fake.png', '<?php echo 1;' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        file_put_contents( $root . '/secret.png', $png ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        symlink( $root . '/secret.png', $uploads . '/2024/link.png' );

        $files = array(
            1 => $uploads . '/2024/real.png',
            2 => $uploads . '/2024/link.png',
            3 => $uploads . '/2024/../../secret.png',
            4 => $uploads . '/2024/fake.png',
            5 => $root . '/secret.png',
        );
        Functions\when( 'get_attached_file' )->alias(
            function ( $id ) use ( $files ) {
                return $files[ $id ];
            }
        );
        Functions\when( 'wp_get_attachment_url' )->justReturn( 'https://example.com/wp-content/uploads/2024/a.png' );
        Functions\when( 'wp_get_upload_dir' )->justReturn( array( 'basedir' => $uploads ) );
        Functions\when( 'wp_get_attachment_metadata' )->justReturn( array() );
        Functions\when( 'get_post_mime_type' )->justReturn( 'image/png' );
        Functions\when( 'wp_get_post_parent_id' )->justReturn( 0 );
        Functions\when( 'wp_get_image_mime' )->alias(
            function ( $file ) {
                $info = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Test stand-in for wp_get_image_mime().
                return $info ? $info['mime'] : false;
            }
        );

        $builder = new ImageAltRequestBuilder();
        $item    = $builder->build( 1 );
        $this->assertSame( realpath( $files[1] ), $item['path'] );
        $this->assertSame( strlen( $png ), $item['bytes'] );
        foreach ( array( 2, 3, 4, 5 ) as $id ) {
            $this->assertNull( $builder->build( $id ), 'Attachment ' . $id );
        }

        Functions\when( 'wp_get_attachment_metadata' )->justReturn(
            array(
                'sizes' => array(
                    'evil' => array(
                        'file'      => '../../secret.png',
                        'mime-type' => 'image/png',
                        'width'     => 100,
                    ),
                ),
            )
        );
        Functions\when( 'wp_basename' )->alias( 'basename' );
        $this->assertNull( $builder->build( 4 ), 'A size file name cannot leave the upload folder.' );

        foreach ( array( '2024/real.png', '2024/link.png', '2024/fake.png' ) as $file ) {
            unlink( $uploads . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
        }
        unlink( $root . '/secret.png' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
        rmdir( $uploads . '/2024' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
        rmdir( $uploads ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
        rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
    }

    /**
     * Batches hold at most 20 images.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_split_caps_images_per_batch(): void {
        $items   = array_map( array( $this, 'item' ), range( 1, 45 ), array_fill( 0, 45, 1000 ) );
        $batches = ImageAltBatcher::split( $items, false );

        $this->assertSame( array( 20, 20, 5 ), array_map( 'count', $batches ) );
        $this->assertSame( 21, $batches[1][0]['attachment_id'] );
    }

    /**
     * Data batches stay under the byte cap; an oversized image gets a batch of its own.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_split_caps_data_bytes(): void {
        $items = array(
            $this->item( 1, 2000000 ),
            $this->item( 2, 2000000 ),
            $this->item( 3, 2000000 ),
            $this->item( 4, 5000000 ),
            $this->item( 5, 10 ),
        );

        $batches = ImageAltBatcher::split( $items, true );
        $ids     = array_map(
            static function ( array $batch ): array {
                return array_column( $batch, 'attachment_id' );
            },
            $batches
        );

        $this->assertSame( array( array( 1, 2 ), array( 3 ), array( 4 ), array( 5 ) ), $ids );
        foreach ( $batches as $batch ) {
            if ( count( $batch ) > 1 ) {
                $bytes = array_sum(
                    array_map(
                        static function ( array $item ): int {
                            return ImageAltRequestBuilder::payload_bytes( $item, true );
                        },
                        $batch
                    )
                );
                $this->assertLessThanOrEqual( ImageAltBatcher::MAX_BYTES, $bytes );
            }
        }

        $this->assertCount( 1, ImageAltBatcher::split( $items, false ), 'URL batches ignore file sizes.' );
    }

    /**
     * Build an image item.
     *
     * @since 1.0.0
     *
     * @param int $id    Attachment ID.
     * @param int $bytes File size.
     *
     * @return array<string, mixed> Item.
     */
    private function item( int $id, int $bytes ): array {
        return array(
            'attachment_id' => $id,
            'path'          => '/tmp/' . $id . '.jpg',
            'url'           => 'https://example.com/' . $id . '.jpg',
            'bytes'         => $bytes,
            'public'        => true,
            'focus_keyword' => '',
        );
    }
}
