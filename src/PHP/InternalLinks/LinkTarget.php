<?php
/**
 * Internal link suggestion target check.
 *
 * @package StatuteSeo\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\InternalLinks;

use StatuteSeo\Optimize\InternalLinkResolver;
use StatuteSeo\Optimize\SitePostsProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the local URL of a suggested link target.
 *
 * A target only resolves while it is a published post or page of this site
 * other than the post being linked from; the URL is always built locally,
 * never taken from Statute Cloud. Used to list and to insert suggestions.
 *
 * @since 1.0.0
 */
final class LinkTarget {

    /**
     * Local permalink of a suggested target.
     *
     * @since 1.0.0
     *
     * @param int $post_id        Post the link would be added to.
     * @param int $target_post_id Suggested target post.
     *
     * @return string|null Permalink, or null when the target may not be linked.
     */
    public static function url( int $post_id, int $target_post_id ): ?string {
        if ( ! in_array( get_post_type( $target_post_id ), SitePostsProvider::POST_TYPES, true ) ) {
            return null;
        }
        return ( new InternalLinkResolver( $post_id, array( $target_post_id ) ) )( $target_post_id );
    }
}
