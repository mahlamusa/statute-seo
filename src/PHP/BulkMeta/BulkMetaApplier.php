<?php
/**
 * Writes accepted SEO titles and descriptions.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;

defined( 'ABSPATH' ) || exit;

/**
 * Saves title and description values to a post and queues a fresh audit so
 * the post's score reflects them.
 *
 * Used for values the user accepted on the review screen and for values the
 * auto-apply setting fills into empty fields.
 *
 * @since 1.0.0
 */
class BulkMetaApplier {

    /**
     * Save values to a post.
     *
     * @since 1.0.0
     *
     * @param int                   $post_id Post ID.
     * @param array<string, string> $values  Values keyed by field key.
     *
     * @return void
     */
    public function apply( int $post_id, array $values ): void {
        $saved = false;
        foreach ( $values as $field => $value ) {
            if ( isset( BulkMetaFields::META_KEYS[ $field ] ) ) {
                update_post_meta( $post_id, BulkMetaFields::META_KEYS[ $field ], BulkMetaFields::clean( $field, $value ) );
                $saved = true;
            }
        }
        if ( $saved ) {
            JobDispatcher::async( new RunAuditJob( $post_id ) );
        }
    }
}
