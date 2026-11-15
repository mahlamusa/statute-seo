<?php
/**
 * Free social image re-render when a post is published or updated.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\OgImageRenderJob;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Queues {@see OgImageRenderJob} when a published post is saved and its social image would change.
 *
 * Runs on `wp_after_insert_post`, which fires once the post, its featured
 * image and its meta are saved, for a post that is published (newly or as
 * an update), never for an autosave or a revision. Only a post whose
 * Facebook or Twitter image is a generated social image is covered: an
 * image the owner set is never replaced, and no social image is made for a
 * post that has none. Nothing is queued when nothing the image draws changed
 * (title, background image, template, brand, site name). The job is
 * debounced: each save pushes it back to ten seconds after the last one,
 * and only one waits per post. Renders are free and the job never makes an
 * AI background, so this never spends credits.
 *
 * @since 1.0.0
 */
class OgImageAutoRender {

    /**
     * Seconds after the last save before the render is asked for.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DELAY = 10;

    /**
     * Register the hook.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'wp_after_insert_post', array( $this, 'on_save' ), 10, 2 );
    }

    /**
     * Queue the re-render when a published post's social image would change.
     *
     * @since 1.0.0
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post.
     *
     * @return void
     */
    public function on_save( $post_id, $post ): void {
        if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
            return;
        }
        if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
            return;
        }
        $post_id = (int) $post_id;
        if ( ! ( new OgImageFields() )->uses_generated( $post_id ) || ! ( new CredentialStore() )->is_connected() ) {
            return;
        }
        if ( ! $this->service()->changed( $post_id ) ) {
            return;
        }

        JobDispatcher::debounce( new OgImageRenderJob( $post_id ), self::DELAY );
    }

    /**
     * The social image service.
     *
     * @since 1.0.0
     *
     * @return OgImageService Service wired to the plugin API client.
     */
    protected function service(): OgImageService {
        return OgImageService::make();
    }
}
