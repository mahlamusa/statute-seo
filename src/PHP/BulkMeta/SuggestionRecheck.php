<?php
/**
 * Re-checks accepted title and description suggestions against the post as it is now.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Audit\AuditContext;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the accepted suggestions that no longer fit the post.
 *
 * A suggestion was picked against the field value and focus keyword the post
 * had when it arrived. When someone has since edited the field, accepting
 * would overwrite their edit; when the focus keyword changed, the suggestion
 * may no longer contain it. Used by the review screen's Accept.
 *
 * @since 1.0.0
 */
final class SuggestionRecheck {

    /**
     * Fields whose chosen value no longer fits the post.
     *
     * @since 1.0.0
     *
     * @param int                                                      $post_id Post ID.
     * @param array<string, array{current: string, options: string[]}> $stored  Stored suggestions keyed by field.
     * @param array<string, string>                                    $values  Chosen values keyed by field.
     *
     * @return string[] Field keys whose value changed since the suggestion arrived, or whose chosen value fails the field's checks now.
     */
    public function stale_fields( int $post_id, array $stored, array $values ): array {
        $focus  = AuditContext::resolve_focus( get_post_meta( $post_id, '_statute_seo_focus_keywords', true ) );
        $picker = new MetaCandidatePicker();
        $stale  = array();
        foreach ( $values as $field => $value ) {
            $unchanged = BulkMetaFields::value( $post_id, $field ) === ( $stored[ $field ]['current'] ?? '' );
            if ( ! $unchanged || empty( $picker->passing( $field, array( $value ), $focus ) ) ) {
                $stale[] = $field;
            }
        }
        return $stale;
    }
}
