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
 * Saves title and description values to a post, clears its stored audit and
 * queues a fresh one so the post's score reflects them.
 *
 * The stored audit is cleared as a post save clears it, so the lists and the
 * next bulk run never read the scores from before the new values until the
 * fresh audit lands.
 *
 * Used for values the user accepted on the review screen and for values the
 * auto-apply setting fills into empty fields.
 *
 * @since 1.0.0 Slashes saved values so backslashes survive.
 */
class BulkMetaApplier {

    /**
     * Save values to a post, clear its stored audit and queue a fresh one.
     *
     * @since 1.0.0 Slashes saved values so backslashes survive.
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
                update_post_meta( $post_id, BulkMetaFields::META_KEYS[ $field ], wp_slash( BulkMetaFields::clean( $field, $value ) ) );
                $saved = true;
            }
        }
        if ( $saved ) {
            delete_post_meta( $post_id, '_statute_seo_audit_data' );
            JobDispatcher::async( new RunAuditJob( $post_id ) );
        }
    }
}
