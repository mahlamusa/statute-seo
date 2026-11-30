<?php
/**
 * Input schema parts the Statute SEO abilities share.
 *
 * @package StatuteSeo\Abilities\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Property schemas more than one ability takes, so the same input is
 * described the same way everywhere: the post ID of the post SEO and post
 * link abilities, and the paging of the find posts, site audit and broken
 * link lists.
 *
 * @since 1.0.0
 */
final class InputSchemas {

    /**
     * Schema of a post ID input.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Property schema.
     */
    public static function post_id(): array {
        return array(
            'type'        => 'integer',
            'minimum'     => 1,
            'description' => __( 'ID of the post, page or other post type entry.', 'statute-seo' ),
        );
    }

    /**
     * The page and per_page properties of a paginated list.
     *
     * @since 1.0.0
     *
     * @param int    $per_page    Default page size.
     * @param string $description Description of per_page.
     *
     * @return array<string, array<string, mixed>> Property schemas by name.
     */
    public static function paging( int $per_page, string $description ): array {
        return array(
            'page'     => array(
                'type'        => 'integer',
                'minimum'     => 1,
                'default'     => 1,
                'description' => __( 'Page number, from 1.', 'statute-seo' ),
            ),
            'per_page' => array(
                'type'        => 'integer',
                'minimum'     => 1,
                'maximum'     => 100,
                'default'     => $per_page,
                'description' => $description,
            ),
        );
    }
}
