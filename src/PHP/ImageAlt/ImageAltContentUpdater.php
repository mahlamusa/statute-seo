<?php
/**
 * Fills an image's missing alt text in the posts that use it.
 *
 * @package StatuteSeo\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\ImageAlt;

use StatuteSeo\Audit\ImageAltAttribute;
use StatuteSeo\Optimize\Blocks\HtmlEditor;
use StatuteSeo\Optimize\PostContentWriter;

defined( 'ABSPATH' ) || exit;

/**
 * Copies new attachment alt text into the img tags of the posts that show the image.
 *
 * Image blocks and classic editor images keep their own alt attribute in the
 * post content, which is what readers, search engines and the SEO checks see,
 * so the attachment alt text alone changes nothing on a published post. Only
 * img tags marked with the image's `wp-image-{id}` class and an empty or
 * missing alt are changed; alt text someone wrote in a post, and images
 * explicitly marked decorative (an empty alt with role="presentation",
 * role="none" or aria-hidden="true"), are kept. Only posts the user who
 * started the run may edit are changed, since the background job that fills
 * the alt text runs without a logged-in user. Saving the post queues its SEO
 * audit again.
 *
 * @since 1.0.0
 */
class ImageAltContentUpdater {

    /**
     * Most posts updated for one image.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_POSTS = 100;

    /**
     * Pattern for one img tag; quoted attribute values may hold `>`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const IMG_TAG = '/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i';

    /**
     * Content writer.
     *
     * @since 1.0.0
     *
     * @var PostContentWriter
     */
    private PostContentWriter $writer;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param PostContentWriter $writer Content writer.
     */
    public function __construct( PostContentWriter $writer ) {
        $this->writer = $writer;
    }

    /**
     * Fill the image's missing alt text in every post that shows it and the user may edit.
     *
     * @since 1.0.0
     *
     * @param int    $attachment_id Attachment ID.
     * @param string $alt           Alt text.
     * @param int    $user_id       User who started the run.
     *
     * @return int Number of posts updated.
     */
    public function apply( int $attachment_id, string $alt, int $user_id ): int {
        $updated = 0;
        foreach ( $this->posts_using( $attachment_id ) as $post_id ) {
            if ( ! user_can( $user_id, 'edit_post', $post_id ) ) {
                continue;
            }
            $content = (string) get_post_field( 'post_content', $post_id, 'raw' );
            $filled  = self::fill_alt( $content, $attachment_id, $alt );
            if ( $filled !== $content && $this->writer->write( $post_id, $filled ) ) {
                ++$updated;
            }
        }
        return $updated;
    }

    /**
     * Set the alt text of the image's img tags whose alt is empty or missing.
     *
     * Tags explicitly marked decorative keep their empty alt. Every other byte
     * of the content is kept as it was.
     *
     * @since 1.0.0
     *
     * @param string $content       Post content.
     * @param int    $attachment_id Attachment ID.
     * @param string $alt           Alt text.
     *
     * @return string Content, unchanged when no tag needed alt text.
     */
    public static function fill_alt( string $content, int $attachment_id, string $alt ): string {
        $class_token = 'wp-image-' . $attachment_id;
        if ( '' === $alt || false === strpos( $content, $class_token ) ) {
            return $content;
        }

        $filled = preg_replace_callback(
            self::IMG_TAG,
            static function ( array $found ) use ( $class_token, $alt ): string {
                $tag = $found[0];
                if ( ! self::has_class( $tag, $class_token ) || '' !== self::alt_of( $tag ) || ImageAltAttribute::is_decorative( $tag ) ) {
                    return $tag;
                }
                return (string) HtmlEditor::set_img_alt( $tag, $alt );
            },
            $content
        );

        return null === $filled ? $content : $filled;
    }

    /**
     * Whether an img tag has a class.
     *
     * @since 1.0.0
     *
     * @param string $tag        img tag.
     * @param string $class_name Class name.
     *
     * @return bool True when the class attribute lists the class.
     */
    private static function has_class( string $tag, string $class_name ): bool {
        if ( ! preg_match( '/\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $match ) ) {
            return false;
        }
        $classes = preg_split( '/\s+/', trim( $match[1] . ( $match[2] ?? '' ) ) );
        return in_array( $class_name, (array) $classes, true );
    }

    /**
     * Trimmed alt text of an img tag.
     *
     * @since 1.0.0
     *
     * @param string $tag img tag.
     *
     * @return string Alt text, or an empty string when the attribute is empty or missing.
     */
    private static function alt_of( string $tag ): string {
        if ( ! preg_match( '/\salt\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/i', $tag, $match ) ) {
            return '';
        }
        return trim( html_entity_decode( $match[1] . ( $match[2] ?? '' ) . ( $match[3] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    }

    /**
     * Posts whose content shows the image, newest first.
     *
     * The LIKE narrows the rows cheaply and the REGEXP then drops longer IDs
     * that start with the same digits (wp-image-12 in wp-image-123), so they
     * never use up the limit. `[^0-9]` is used instead of a word boundary
     * because MySQL and MariaDB spell word boundaries differently.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     *
     * @return int[] Post IDs.
     */
    private function posts_using( int $attachment_id ): array {
        global $wpdb;

        $class_token = 'wp-image-' . $attachment_id;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off lookup in the background job that fills new alt text; WP_Query cannot search post_content for a class name.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_content REGEXP %s AND post_type NOT IN ('revision', 'attachment', 'nav_menu_item') AND post_status NOT IN ('trash', 'auto-draft', 'inherit') ORDER BY ID DESC LIMIT %d",
                '%' . $wpdb->esc_like( $class_token ) . '%',
                $class_token . '([^0-9]|$)',
                self::MAX_POSTS
            )
        );

        return array_map( 'intval', (array) $ids );
    }
}
