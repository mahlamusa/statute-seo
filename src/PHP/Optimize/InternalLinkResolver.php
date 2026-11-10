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
 * Only posts from the same candidate list sent with the request (published
 * posts and pages, never the post itself) resolve; the URL is always built
 * locally with `get_permalink()`, never taken from Statute Cloud.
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
     * Allowed target IDs, loaded on first use.
     *
     * @since 1.0.0
     *
     * @var int[]|null
     */
    private ?array $allowed = null;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param int $self_id Post being optimized.
     */
    public function __construct( int $self_id ) {
        $this->self_id = $self_id;
    }

    /**
     * Local URL for a link target.
     *
     * @since 1.0.0
     *
     * @param int $post_id Target post ID from an add_link edit.
     *
     * @return string|null Permalink, or null when the target is not an allowed site post.
     */
    public function __invoke( int $post_id ): ?string {
        if ( null === $this->allowed ) {
            $this->allowed = ( new SitePostsProvider() )->ids( $this->self_id );
        }
        if ( ! in_array( $post_id, $this->allowed, true ) ) {
            return null;
        }
        $url = get_permalink( $post_id );
        return is_string( $url ) && '' !== $url ? $url : null;
    }
}
