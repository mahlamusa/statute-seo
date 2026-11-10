<?php
/**
 * Picks AI title and description suggestions that pass the audit.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Audit\Criteria\MetaDescriptionLength;
use StatuteSeo\Audit\Criteria\SeoTitleLength;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the AI suggestions for a field that pass its audit checks.
 *
 * A title must be within the SEO title length check's ideal range and a
 * description within the meta description length check's range; when the
 * post has a focus keyword, the suggestion must also contain it. So a value
 * the bulk tool writes always passes the length and focus keyword checks.
 *
 * @since 1.0.0
 */
final class MetaCandidatePicker {

    /**
     * Most suggestions read per field; Statute Cloud sends at most this many.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CANDIDATES = 5;

    /**
     * Suggestions for a field that pass its checks, in the cloud's order.
     *
     * @since 1.0.0
     *
     * @param string $field      Field key, {@see BulkMetaFields::TITLE} or {@see BulkMetaFields::DESCRIPTION}.
     * @param mixed  $candidates Suggestions from the webhook result.
     * @param string $focus      Primary focus keyword, empty when none is set.
     *
     * @return string[] Sanitized passing suggestions among the first MAX_CANDIDATES, without duplicates.
     */
    public function passing( string $field, $candidates, string $focus ): array {
        if ( ! is_array( $candidates ) ) {
            return array();
        }

        $focus   = mb_strtolower( trim( $focus ) );
        $passing = array();
        foreach ( array_slice( $candidates, 0, self::MAX_CANDIDATES ) as $candidate ) {
            if ( ! is_string( $candidate ) ) {
                continue;
            }
            // Check the length before the field sanitizer, which would cut a too long suggestion to fit.
            $value = sanitize_text_field( $candidate );
            if ( $this->passes( $field, $value, $focus ) ) {
                $value = BulkMetaFields::clean( $field, $value );
                if ( ! in_array( $value, $passing, true ) ) {
                    $passing[] = $value;
                }
            }
        }
        return $passing;
    }

    /**
     * Whether one value passes the field's length and focus keyword checks.
     *
     * @since 1.0.0
     *
     * @param string $field Field key.
     * @param string $value Sanitized value.
     * @param string $focus Lowercase focus keyword, empty when none is set.
     *
     * @return bool True when it passes.
     */
    private function passes( string $field, string $value, string $focus ): bool {
        $length = mb_strlen( $value );
        if ( BulkMetaFields::TITLE === $field ) {
            $in_range = $length >= SeoTitleLength::MIN_LENGTH && $length <= SeoTitleLength::MAX_LENGTH;
        } else {
            $in_range = $length >= MetaDescriptionLength::MIN_LENGTH && $length <= MetaDescriptionLength::MAX_LENGTH;
        }
        return $in_range && ( '' === $focus || str_contains( mb_strtolower( $value ), $focus ) );
    }
}
