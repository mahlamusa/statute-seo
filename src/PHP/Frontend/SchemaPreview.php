<?php
/**
 * The JSON-LD graph a post prints.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the JSON-LD graph a post prints on the front end, from anywhere,
 * such as a REST request or an ability run.
 *
 * {@see SchemaOutput} and the graph filters of the modules (Rich Snippet,
 * FAQ, Local SEO, WooCommerce and the others) read the main query, so the
 * main query and the global post point at the post while the graph is
 * built, and are put back afterwards. Modules that are off add nothing, as
 * on the front end.
 *
 * @since 1.0.0
 */
class SchemaPreview {

    /**
     * Front end JSON-LD output.
     *
     * @since 1.0.0
     *
     * @var SchemaOutput
     */
    private SchemaOutput $output;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param SchemaOutput $output Front end JSON-LD output.
     */
    public function __construct( SchemaOutput $output ) {
        $this->output = $output;
    }

    /**
     * The JSON-LD of a post.
     *
     * The breadcrumb trail is built afresh for the post, and forgotten
     * afterwards so the request's own trail is built again for its page.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array{'@context': string, '@graph': array<int, mixed>} The JSON-LD object, as printed.
     */
    public function of( WP_Post $post ): array {
        global $wp_query, $wp_the_query;

        $saved = array( $wp_query, $wp_the_query, $GLOBALS['post'] ?? null );

        $query = new WP_Query();
        $query->parse_query( $this->query_vars( $post ) );
        $query->posts             = array( $post );
        $query->post              = $post;
        $query->post_count        = 1;
        $query->found_posts       = 1;
        $query->queried_object    = $post;
        $query->queried_object_id = $post->ID;

        // phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The main query points at the post only while its graph is built, and is put back below.
        $wp_query        = $query;
        $wp_the_query    = $query;
        $GLOBALS['post'] = $post;
        Breadcrumbs::reset();
        try {
            $graph = $this->output->build_graph();
        } finally {
            list( $wp_query, $wp_the_query, $GLOBALS['post'] ) = $saved;
            Breadcrumbs::reset();
        }
        // phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

        return array(
            '@context' => 'https://schema.org',
            '@graph'   => array_values( $graph ),
        );
    }

    /**
     * The query vars of the post's own URL, so the conditional tags answer as on its page.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array{page_id?: int, attachment_id?: int, p?: int, post_type?: string} Query vars.
     */
    private function query_vars( WP_Post $post ): array {
        if ( 'page' === $post->post_type ) {
            return array( 'page_id' => $post->ID );
        }
        if ( 'attachment' === $post->post_type ) {
            return array( 'attachment_id' => $post->ID );
        }

        return array(
            'p'         => $post->ID,
            'post_type' => $post->post_type,
        );
    }
}
