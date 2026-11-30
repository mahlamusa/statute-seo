<?php
/**
 * The internal and external links of a post.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Counts and lists the links in a post's content, split into internal and
 * external links.
 *
 * Shared by the post links REST route and the post links ability.
 *
 * @since 1.0.0
 */
class PostLinks {

    /**
     * The links of a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post          Post.
     * @param bool    $include_links Whether to list each link (URL, anchor text and linked post); the counts are always there.
     *
     * @return array{internal: array{count: int, urls: array<int, array<string, mixed>>}, external: array{count: int, urls: array<int, array<string, mixed>>}, total: int} Links by type.
     */
    public function of( WP_Post $post, bool $include_links ): array {
        $link_data = LinkExtractor::extract( $post->post_content, $include_links );

        $urls = array(
            'internal' => array(),
            'external' => array(),
        );
        foreach ( $link_data['links'] as $link ) {
            if ( isset( $urls[ $link['type'] ] ) ) {
                $urls[ $link['type'] ][] = $link;
            }
        }

        return array(
            'internal' => array(
                'count' => $link_data['internal_count'],
                'urls'  => $urls['internal'],
            ),
            'external' => array(
                'count' => $link_data['external_count'],
                'urls'  => $urls['external'],
            ),
            'total'    => $link_data['internal_count'] + $link_data['external_count'],
        );
    }
}
