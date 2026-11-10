<?php
/**
 * Internal-link target resolver.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an AI-chosen link target post ID into a local permalink.
 *
 * Only the link targets actually sent with the request (stored on the pending
 * job) resolve, and only while still published and never to the post itself;
 * the URL is always built locally with `get_permalink()`, never taken from
 * Statute Cloud.
 *
 * @since 1.0.0
 */
final class InternalLinkResolver {

    /**
     * Post being optimized.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $self_id;

    /**
     * Link target IDs that were sent with the request.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private array $allowed;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param int   $self_id Post being optimized.
     * @param int[] $allowed Link target IDs sent with the request (site_posts).
     */
    public function __construct( int $self_id, array $allowed ) {
        $this->self_id = $self_id;
        $this->allowed = array_map( 'intval', $allowed );
    }

    /**
     * Local URL for a link target.
     *
     * @since 1.0.0
     *
     * @param int $post_id Target post ID from an add_link edit.
     *
     * @return string|null Permalink, or null when the target was not offered or is no longer published.
     */
    public function __invoke( int $post_id ): ?string {
        if ( $post_id === $this->self_id || ! in_array( $post_id, $this->allowed, true ) || 'publish' !== get_post_status( $post_id ) ) {
            return null;
        }
        $url = get_permalink( $post_id );
        return is_string( $url ) && '' !== $url ? $url : null;
    }
}
