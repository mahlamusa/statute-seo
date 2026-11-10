<?php
/**
 * Content brief draft creator.
 *
 * @package StatuteSeo\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Services\ContentBrief;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the user's latest content brief into a draft post.
 *
 * The draft takes the keyword as its title and focus keyword, and one
 * heading block per outline heading as its content, so the writer starts
 * from the brief's structure. The draft is built from the stored brief,
 * never from browser input. A brief makes one draft: asking again returns
 * the draft made before while it still exists.
 *
 * @since 1.0.0
 */
final class ContentBriefDraftCreator {

    /**
     * Create (or find) the draft for the user's latest brief.
     *
     * @since 1.0.0
     *
     * @param int $user_id User who owns the brief and becomes the draft author.
     *
     * @return array{post_id: int, edit_url: string}|WP_Error The draft, or why there is none.
     */
    public function create( int $user_id ): array|WP_Error {
        $record = ContentBriefStore::get( $user_id );
        $brief  = $record['brief'];
        if ( 'completed' !== $record['status'] || empty( $brief['outline'] ) ) {
            return new WP_Error(
                'no_brief',
                __( 'Create a content brief with an outline first.', 'statute-seo' ),
                array( 'status' => 400 )
            );
        }

        $existing = $record['draft_post_id'];
        $status   = $existing > 0 ? get_post_status( $existing ) : false;
        if ( false !== $status && 'trash' !== $status ) {
            return $this->result( $existing );
        }

        $post_id = wp_insert_post(
            wp_slash(
                array(
                    'post_type'    => 'post',
                    'post_status'  => 'draft',
                    'post_author'  => $user_id,
                    'post_title'   => $record['keyword'],
                    'post_content' => $this->headings( $brief['outline'] ),
                )
            ),
            true
        );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        update_post_meta( $post_id, '_statute_seo_focus_keywords', array( $record['keyword'] ) );
        ContentBriefStore::save( $user_id, array_merge( $record, array( 'draft_post_id' => $post_id ) ) );

        return $this->result( $post_id );
    }

    /**
     * Block markup with one heading block per outline row.
     *
     * @since 1.0.0
     *
     * @param array<int, array{level: int, text: string}> $outline Stored outline.
     *
     * @return string Post content.
     */
    private function headings( array $outline ): string {
        $blocks = array();
        foreach ( $outline as $row ) {
            $level    = 3 === (int) $row['level'] ? 3 : 2;
            $comment  = 3 === $level ? '<!-- wp:heading {"level":3} -->' : '<!-- wp:heading -->';
            $blocks[] = $comment . "\n" . sprintf( '<h%1$d class="wp-block-heading">%2$s</h%1$d>', $level, esc_html( $row['text'] ) ) . "\n<!-- /wp:heading -->";
        }

        return implode( "\n\n", $blocks );
    }

    /**
     * The draft's ID and editor link.
     *
     * @since 1.0.0
     *
     * @param int $post_id Draft post ID.
     *
     * @return array{post_id: int, edit_url: string} Draft.
     */
    private function result( int $post_id ): array {
        return array(
            'post_id'  => $post_id,
            'edit_url' => (string) get_edit_post_link( $post_id, 'raw' ),
        );
    }
}
