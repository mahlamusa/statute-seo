<?php
/**
 * Background of a post's social image.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves what a post's social image is drawn over.
 *
 * - `featured`: the post's featured image, under the title (the `overlay`
 *   template). The default when the post has one.
 * - `ai`: an AI background image made for the post, kept as the
 *   `_statute_seo_social_background` attachment and reused by every later
 *   render, so re-renders stay free. A new one is kept apart until a social
 *   image over it is used, so making it does not change the image in use.
 * - `plain`: the brand colours only. The default without a featured image.
 *
 * The template the title is set with is chosen apart ({@see OgImageTemplate}).
 *
 * Used by the social image generator in the Social tab of the SEO panel and
 * by the automatic re-render when a post is updated.
 *
 * @since 1.0.0
 */
final class OgImageBackground {

    /**
     * Post meta holding the chosen background.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CHOICE_META = '_statute_seo_social_image_background';

    /**
     * Post meta holding the attachment ID of the AI background.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const AI_META = '_statute_seo_social_background';

    /**
     * Post meta holding the attachment ID of an AI background made since the last social image was used.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NEW_AI_META = '_statute_seo_social_background_new';

    /**
     * Background: the featured image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FEATURED = 'featured';

    /**
     * Background: the AI background image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const AI = 'ai';

    /**
     * Background: the brand colours only.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PLAIN = 'plain';

    /**
     * Every background.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const CHOICES = array( self::FEATURED, self::AI, self::PLAIN );

    /**
     * The background chosen for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string The saved choice, else `featured` when the post has a featured image, else `plain`.
     */
    public function choice( int $post_id ): string {
        $saved = get_post_meta( $post_id, self::CHOICE_META, true );
        if ( is_string( $saved ) && in_array( $saved, self::CHOICES, true ) ) {
            return $saved;
        }

        return $this->default_choice( $post_id );
    }

    /**
     * Save the background chosen for a post.
     *
     * The default (the featured image when the post has one, else plain) is
     * not stored, so a post that had no featured image when its social image
     * was made switches to the featured image once one is set.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $choice  One of CHOICES.
     *
     * @return void
     */
    public function choose( int $post_id, string $choice ): void {
        if ( ! in_array( $choice, self::CHOICES, true ) ) {
            return;
        }
        if ( $choice === $this->default_choice( $post_id ) ) {
            delete_post_meta( $post_id, self::CHOICE_META );
            return;
        }
        update_post_meta( $post_id, self::CHOICE_META, $choice );
    }

    /**
     * The background of a post without a saved choice.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string `featured` when the post has a featured image, else `plain`.
     */
    private function default_choice( int $post_id ): string {
        return (int) get_post_thumbnail_id( $post_id ) > 0 ? self::FEATURED : self::PLAIN;
    }

    /**
     * The attachment ID of the background image the choice uses.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $choice  One of CHOICES.
     *
     * @return int The featured image or the AI background, or 0 for `plain` or a missing image.
     */
    public function attachment_id( int $post_id, string $choice ): int {
        if ( self::FEATURED === $choice ) {
            return (int) get_post_thumbnail_id( $post_id );
        }

        return self::AI === $choice ? $this->ai_attachment_id( $post_id ) : 0;
    }

    /**
     * The AI background image of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return int Attachment ID, or 0 when none was made or it was deleted.
     */
    public function ai_attachment_id( int $post_id ): int {
        return self::attachment_meta( $post_id, self::AI_META );
    }

    /**
     * The newest AI background image of a post, which previews are drawn over.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return int The AI background made since the last social image was used, else the one in use, else 0.
     */
    public function newest_ai_attachment_id( int $post_id ): int {
        $new = self::attachment_meta( $post_id, self::NEW_AI_META );

        return $new > 0 ? $new : $this->ai_attachment_id( $post_id );
    }

    /**
     * The attachment ID of the background image a preview with the choice is drawn over.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $choice  One of CHOICES.
     *
     * @return int The featured image or the newest AI background, or 0 for `plain` or a missing image.
     */
    public function preview_attachment_id( int $post_id, string $choice ): int {
        return self::AI === $choice ? $this->newest_ai_attachment_id( $post_id ) : $this->attachment_id( $post_id, $choice );
    }

    /**
     * Make an AI background the one later renders use, once a social image over it is used.
     *
     * @since 1.0.0
     *
     * @param int $post_id       Post ID.
     * @param int $attachment_id Attachment ID of the AI background.
     *
     * @return void
     */
    public function adopt_ai( int $post_id, int $attachment_id ): void {
        update_post_meta( $post_id, self::AI_META, $attachment_id );
        if ( self::attachment_meta( $post_id, self::NEW_AI_META ) === $attachment_id ) {
            delete_post_meta( $post_id, self::NEW_AI_META );
        }
    }

    /**
     * An attachment ID kept in post meta, while that attachment exists.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $key     Meta key.
     *
     * @return int Attachment ID, or 0 when none is kept or it was deleted.
     */
    private static function attachment_meta( int $post_id, string $key ): int {
        $id = (int) get_post_meta( $post_id, $key, true );

        return $id > 0 && 'attachment' === get_post_type( $id ) ? $id : 0;
    }

    /**
     * Keep a new AI background image for a post, apart from the one in use.
     *
     * The author previews a social image over it; it becomes the background
     * later renders use only when they use that image ({@see self::adopt_ai()}).
     *
     * @since 1.0.0
     *
     * @param int $post_id       Post ID.
     * @param int $attachment_id Attachment ID of the AI background.
     *
     * @return void
     */
    public function keep_ai( int $post_id, int $attachment_id ): void {
        update_post_meta( $post_id, self::NEW_AI_META, $attachment_id );
    }
}
