<?php
/**
 * Inserted internal link remover.
 *
 * @package StatuteSeo\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\InternalLinks;

use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\Blocks\HtmlEditor;
use StatuteSeo\Optimize\OptimizationSnapshot;
use StatuteSeo\Optimize\PostContentWriter;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Undoes one internal link the user inserted.
 *
 * Undo unwraps exactly the link element the inserter wrote: an `a` tag with
 * only that `href`, around the anchor text (any casing). Undo runs only
 * while the post holds that element exactly once; when the link was edited,
 * removed or appears twice, nothing is changed. Everything around the link,
 * including later edits, is kept. An AI optimize that could be reverted
 * before the undo can still be reverted after it.
 *
 * @since 1.0.0
 */
final class InternalLinkRemover {

    /**
     * Store of the inserted links.
     *
     * @since 1.0.0
     *
     * @var InsertedLinkStore
     */
    private InsertedLinkStore $store;

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->store = new InsertedLinkStore();
    }

    /**
     * Remove one inserted link from the post, keeping its anchor text.
     *
     * @since 1.0.0
     *
     * @param int $post_id        Post the link was added to.
     * @param int $target_post_id Linked post.
     *
     * @return bool|WP_Error True when the link was removed; an error when nothing was changed.
     */
    public function remove( int $post_id, int $target_post_id ): bool|WP_Error {
        $link = $this->store->get( $post_id, $target_post_id );
        if ( null === $link ) {
            return new WP_Error( 'link_not_found', __( 'This link can no longer be undone.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $content = (string) get_post_field( 'post_content', $post_id, 'raw' );
        if ( 1 !== preg_match_all( self::pattern( $link ), $content ) ) {
            return new WP_Error( 'link_changed', __( 'The link was changed or removed after it was inserted, so it was not undone. Edit the post to remove it.', 'statute-seo' ), array( 'status' => 409 ) );
        }

        $edited = (string) preg_replace( self::pattern( $link ), '$1', $content, 1 );
        wp_save_post_revision( $post_id );
        if ( ! ( new PostContentWriter() )->write( $post_id, $edited ) ) {
            return new WP_Error( 'save_failed', __( 'The post could not be saved, so the link was not removed.', 'statute-seo' ), array( 'status' => 500 ) );
        }
        ( new OptimizationSnapshot() )->carry( $post_id, $content, (string) get_post_field( 'post_content', $post_id, 'raw' ) );

        $this->store->forget( $post_id, $target_post_id );
        ( new RunAuditJob() )->handle( $post_id );
        return true;
    }

    /**
     * Inserted links the post still holds exactly once, so Undo would remove them.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<int, array{target_post_id: int, url: string, anchor_text: string, target_title: string}> Links, oldest first.
     */
    public function undoable( int $post_id ): array {
        $links = $this->store->all( $post_id );
        if ( empty( $links ) ) {
            return array();
        }

        $content = (string) get_post_field( 'post_content', $post_id, 'raw' );
        $list    = array();
        foreach ( $links as $link ) {
            if ( 1 === preg_match_all( self::pattern( $link ), $content ) ) {
                $list[] = $link;
            }
        }
        return $list;
    }

    /**
     * Pattern of the link element the inserter wrote, capturing its text.
     *
     * @since 1.0.0
     *
     * @param array{url: string, anchor_text: string} $link Inserted link.
     *
     * @return string Regular expression.
     */
    private static function pattern( array $link ): string {
        return '#<a href="' . preg_quote( HtmlEditor::escape( $link['url'] ), '#' ) . '">((?i:' . preg_quote( $link['anchor_text'], '#' ) . '))</a>#u';
    }
}
