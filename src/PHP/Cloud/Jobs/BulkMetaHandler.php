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
use StatuteSeo\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Handles one post's result from a bulk titles and descriptions batch.
 *
 * Keeps only the suggestions that pass the field's audit checks. With the
 * auto-apply setting on (the default), the best one is written straight into
 * a field that is still empty, so a paid result is never left unsaved; a field
 * that has a value is never overwritten here, its suggestions wait on the
 * review screen, as every suggestion does when auto-apply is off.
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
     * Setting (content_ai group) that writes suggestions into empty fields without review.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const AUTO_APPLY_SETTING = 'bulk_meta_auto_apply';

    /**
     * Auto-apply value when the setting is not stored: on, like the setting's default.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    public const AUTO_APPLY_DEFAULT = true;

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
        $auto   = (bool) Settings::get( 'content_ai', self::AUTO_APPLY_SETTING, self::AUTO_APPLY_DEFAULT );
        $apply  = array();
        $review = array();

        foreach ( BulkMetaFields::sanitize( $job['fields'] ?? array() ) as $field ) {
            $options = $picker->passing( $field, $result[ self::RESULT_KEYS[ $field ] ] ?? array(), $focus );
            if ( empty( $options ) ) {
                continue;
            }
            $current = BulkMetaFields::value( $post_id, $field );
            if ( $auto && '' === $current ) {
                $apply[ $field ] = $options[0];
            } else {
                $review[ $field ] = array(
                    'current' => $current,
                    'options' => $options,
                );
            }
        }

        if ( ! empty( $apply ) ) {
            ( new BulkMetaApplier() )->apply( $post_id, $apply );
        }
        if ( ! empty( $review ) ) {
            ( new BulkMetaSuggestions() )->save( $post_id, $review );
        }

        return ! empty( $apply ) || ! empty( $review );
    }
}
