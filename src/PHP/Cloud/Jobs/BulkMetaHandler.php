<?php
/**
 * Statute Cloud bulk titles and descriptions job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Audit\AuditContext;
use StatuteSeo\BulkMeta\BulkMetaApplier;
use StatuteSeo\BulkMeta\BulkMetaFields;
use StatuteSeo\BulkMeta\BulkMetaSuggestions;
use StatuteSeo\BulkMeta\MetaCandidatePicker;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Handles one post's result from a bulk titles and descriptions batch.
 *
 * Keeps only the suggestions that pass the field's audit checks. The best one
 * is written straight into a field that is still empty, so a paid result is
 * never left unsaved, and any older suggestion for that field is dropped. A
 * field that already has a value is never overwritten here: its suggestions
 * wait on the review screen, where the user sees both values.
 *
 * @since 1.0.0
 */
final class BulkMetaHandler {

    /**
     * Pending job type of a bulk titles and descriptions post.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'bulk_meta';

    /**
     * Webhook result key holding each field's suggestions.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const RESULT_KEYS = array(
        BulkMetaFields::TITLE       => 'titles',
        BulkMetaFields::DESCRIPTION => 'descriptions',
    );

    /**
     * Apply or store one post's suggestions.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post the suggestions are for.
     * @param array<string, mixed> $result  Webhook result: {titles: string[], descriptions: string[], confidence}.
     * @param array<string, mixed> $job     Pending job (fields, batch_id, user_id).
     *
     * @return bool False when the post is gone or no suggestion passes the checks.
     */
    public static function handle( int $post_id, array $result, array $job ): bool {
        if ( ! get_post( $post_id ) instanceof WP_Post ) {
            return false;
        }

        $picker = new MetaCandidatePicker();
        $focus  = AuditContext::resolve_focus( get_post_meta( $post_id, '_statute_seo_focus_keywords', true ) );
        $apply  = array();
        $review = array();

        foreach ( BulkMetaFields::sanitize( $job['fields'] ?? array() ) as $field ) {
            $options = $picker->passing( $field, $result[ self::RESULT_KEYS[ $field ] ] ?? array(), $focus );
            if ( empty( $options ) ) {
                continue;
            }
            $current = BulkMetaFields::value( $post_id, $field );
            if ( '' === $current ) {
                $apply[ $field ] = $options[0];
            } else {
                $review[ $field ] = array(
                    'current' => $current,
                    'options' => $options,
                );
            }
        }

        $suggestions = new BulkMetaSuggestions();
        if ( ! empty( $apply ) ) {
            ( new BulkMetaApplier() )->apply( $post_id, $apply );
            $suggestions->forget_fields( $post_id, array_keys( $apply ) );
        }
        if ( ! empty( $review ) ) {
            $suggestions->save( $post_id, $review );
        }

        return ! empty( $apply ) || ! empty( $review );
    }

    /**
     * Whether a handled post has suggestions for any of its job's fields waiting for review.
     *
     * The handler saves every empty field and drops older suggestions for it,
     * so a suggestion left for one of the job's fields is one this result
     * stored for a field that already had a value.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post the job was for.
     * @param array<string, mixed> $job     Pending job (fields).
     *
     * @return bool True when the user has to review the post's suggestions.
     */
    public static function awaits_review( int $post_id, array $job ): bool {
        $stored = ( new BulkMetaSuggestions() )->get( $post_id );
        if ( null === $stored ) {
            return false;
        }
        return array() !== array_intersect( BulkMetaFields::sanitize( $job['fields'] ?? array() ), array_keys( $stored['fields'] ) );
    }
}
