<?php
/**
 * Image alt text request builder.
 *
 * @package StatuteSeo\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\ImageAlt;

defined( 'ABSPATH' ) || exit;

/**
 * Describes one image for a Statute Cloud alt text job.
 *
 * Picks the file to send (the original when it is at most 4 MB, else the
 * largest intermediate size that is), decides whether the cloud can fetch it
 * from its public URL or needs the image data, and adds the focus keyword of
 * the post the image is attached to. The image data itself is only read when
 * a request body is built, so a run never holds every file in memory.
 *
 * @since 1.0.0
 */
class ImageAltRequestBuilder {

    /**
     * Largest image file Statute Cloud accepts, in bytes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_IMAGE_BYTES = 4000000;

    /**
     * Longest focus keyword Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_KEYWORD_LENGTH = 120;

    /**
     * Image types Statute Cloud reads.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const MIME_TYPES = array( 'image/jpeg', 'image/png', 'image/webp' );

    /**
     * Host suffixes that never resolve on the public internet.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const PRIVATE_SUFFIXES = array( '.localhost', '.local', '.test', '.invalid', '.example', '.internal', '.lan', '.home.arpa' );

    /**
     * Describe an attachment for an alt text job.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     *
     * @return array{attachment_id: int, path: string, url: string, bytes: int, public: bool, focus_keyword: string}|null Image item, or null when no file of a supported type and size exists.
     */
    public function build( int $attachment_id ): ?array {
        $file = $this->pick_file( $attachment_id );
        if ( null === $file ) {
            return null;
        }

        return array(
            'attachment_id' => $attachment_id,
            'path'          => $file['path'],
            'url'           => $file['url'],
            'bytes'         => $file['bytes'],
            'public'        => self::is_public_url( $file['url'] ),
            'focus_keyword' => $this->focus_keyword( $attachment_id ),
        );
    }

    /**
     * Request body for one image.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $item    Image item from {@see self::build()}.
     * @param bool                 $as_data Send the image data instead of its URL.
     * @param string               $language Language code for the alt text.
     *
     * @return array<string, mixed>|null Body, or null when the image data cannot be read.
     */
    public static function body( array $item, bool $as_data, string $language ): ?array {
        $body = array( 'attachment_id' => (int) $item['attachment_id'] );

        if ( $as_data ) {
            $data = is_readable( (string) $item['path'] ) ? file_get_contents( (string) $item['path'] ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local upload file, not a remote URL.
            if ( false === $data || '' === $data ) {
                return null;
            }
            $body['image_data'] = base64_encode( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The cloud API takes the image as base64.
        } else {
            $body['image_url'] = (string) $item['url'];
        }

        if ( '' !== (string) ( $item['focus_keyword'] ?? '' ) ) {
            $body['focus_keyword'] = (string) $item['focus_keyword'];
        }
        if ( '' !== $language ) {
            $body['language'] = $language;
        }

        return $body;
    }

    /**
     * Bytes an image adds to a batch body.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $item    Image item from {@see self::build()}.
     * @param bool                 $as_data Whether the image data is sent.
     *
     * @return int Base64 length of the file when sent as data, else the URL length.
     */
    public static function payload_bytes( array $item, bool $as_data ): int {
        return $as_data ? 4 * (int) ceil( (int) $item['bytes'] / 3 ) : strlen( (string) $item['url'] );
    }

    /**
     * Whether Statute Cloud can fetch a URL.
     *
     * Only https URLs on a public host qualify: not localhost, not a local
     * development suffix such as .local or .test, not a single-label host and
     * not a private or reserved IP address.
     *
     * @since 1.0.0
     *
     * @param string $url Image URL.
     *
     * @return bool True when the URL is public.
     */
    public static function is_public_url( string $url ): bool {
        $scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
        $host   = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
        if ( 'https' !== $scheme || '' === $host ) {
            return false;
        }

        if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
            return false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
        }

        if ( 'localhost' === $host || false === strpos( $host, '.' ) ) {
            return false;
        }
        foreach ( self::PRIVATE_SUFFIXES as $suffix ) {
            if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
                return false;
            }
        }

        return true;
    }

    /**
     * The file to send: the original, or the largest intermediate size within the limit.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     *
     * @return array{path: string, url: string, bytes: int}|null File, or null when none fits.
     */
    private function pick_file( int $attachment_id ): ?array {
        $path = (string) get_attached_file( $attachment_id );
        $url  = (string) wp_get_attachment_url( $attachment_id );
        if ( '' === $path || '' === $url ) {
            return null;
        }

        $meta       = wp_get_attachment_metadata( $attachment_id );
        $meta       = is_array( $meta ) ? $meta : array();
        $candidates = array(
            array(
                'path'  => $path,
                'url'   => $url,
                'mime'  => (string) get_post_mime_type( $attachment_id ),
                'bytes' => $meta['filesize'] ?? null,
                'width' => PHP_INT_MAX,
            ),
        );

        $sizes = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();
        foreach ( $sizes as $size ) {
            if ( ! is_array( $size ) || empty( $size['file'] ) ) {
                continue;
            }
            $candidates[] = array(
                'path'  => dirname( $path ) . '/' . $size['file'],
                'url'   => dirname( $url ) . '/' . rawurlencode( (string) $size['file'] ),
                'mime'  => (string) ( $size['mime-type'] ?? '' ),
                'bytes' => $size['filesize'] ?? null,
                'width' => (int) ( $size['width'] ?? 0 ),
            );
        }

        usort(
            $candidates,
            static function ( array $a, array $b ): int {
                return $b['width'] <=> $a['width'];
            }
        );

        foreach ( $candidates as $candidate ) {
            if ( ! in_array( $candidate['mime'], self::MIME_TYPES, true ) ) {
                continue;
            }
            $bytes = is_numeric( $candidate['bytes'] ) ? (int) $candidate['bytes'] : ( is_readable( $candidate['path'] ) ? (int) filesize( $candidate['path'] ) : 0 );
            if ( $bytes > 0 && $bytes <= self::MAX_IMAGE_BYTES ) {
                return array(
                    'path'  => $candidate['path'],
                    'url'   => $candidate['url'],
                    'bytes' => $bytes,
                );
            }
        }

        return null;
    }

    /**
     * Primary focus keyword of the post the image is attached to.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     *
     * @return string Keyword, or an empty string when the image has no parent post or the post has none.
     */
    private function focus_keyword( int $attachment_id ): string {
        $parent = (int) wp_get_post_parent_id( $attachment_id );
        if ( $parent < 1 ) {
            return '';
        }

        $keywords = get_post_meta( $parent, '_statute_seo_focus_keywords', true );
        $keyword  = is_array( $keywords ) ? (string) reset( $keywords ) : (string) $keywords;

        return mb_substr( trim( sanitize_text_field( $keyword ) ), 0, self::MAX_KEYWORD_LENGTH, 'UTF-8' );
    }
}
