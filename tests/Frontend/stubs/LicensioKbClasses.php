<?php
/**
 * Stand-ins for the Licensio KB 1.0.0 classes the FAQ reader uses.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, PEAR.NamingConventions.ValidClassName.Invalid, Squiz.Classes.ValidClassName.NotCamelCaps -- Test doubles named after the Licensio KB classes.

/**
 * The FAQ block: its attribute defaults, normaliser and question builder.
 *
 * @since 1.0.0
 */
class Licensio_KB_FAQ_Block {

    /**
     * The block name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function block_name() {
        return 'licensio-kb/faq';
    }

    /**
     * Fill in the attribute defaults, as the block does.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $raw Raw attributes.
     *
     * @return array<string, bool|int|string> Attributes.
     */
    public static function normalize( $raw ) {
        return array_merge(
            array(
                'category'    => '',
                'orderBy'     => 'menu_order',
                'order'       => 'asc',
                'count'       => 10,
                'showExcerpt' => true,
                'openFirst'   => false,
            ),
            (array) $raw
        );
    }

    /**
     * Turn articles into questions, as the block does.
     *
     * @since 1.0.0
     *
     * @param array<int, WP_Post> $posts        Articles.
     * @param bool                $show_excerpt Whether the answer carries the excerpt.
     *
     * @return array<int, array<string, string>> Question, answer and URL of each article.
     */
    public function items( array $posts, $show_excerpt ) {
        $items = array();
        foreach ( $posts as $post ) {
            $items[] = array(
                'question' => (string) $post->post_title,
                'answer'   => $show_excerpt ? (string) $post->post_excerpt : '',
                'url'      => '',
            );
        }
        return $items;
    }
}

/**
 * The per-category article order.
 *
 * @since 1.0.0
 */
class Licensio_KB_Article_Order {

    /**
     * The orderby value of the per-category order.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const ORDERBY = 'licensio_order';

    /**
     * Category IDs that have a saved order.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    public static $ordered = array();

    /**
     * Whether a category has a saved order.
     *
     * @since 1.0.0
     *
     * @param int $term_id Category term ID.
     *
     * @return bool
     */
    public static function has_positions( $term_id ) {
        return in_array( (int) $term_id, self::$ordered, true );
    }
}
