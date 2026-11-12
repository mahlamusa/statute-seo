<?php
/**
 * Failing AI-fixable metric selector.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the audit criteria worth sending to Statute Cloud for one post.
 *
 * A criterion is selected when the local audit rated it `fail` or `warning`,
 * it is AI-fixable within the scope groups the user chose, and the AI can fix
 * it in the site language. Image alt checks also need an image in the
 * content, since the AI can only edit the alt text of an existing image.
 *
 * @since 1.0.0
 */
final class FailingMetricsSelector {

    /**
     * Audit statuses that mean a criterion still needs work.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const FAILING_STATUSES = array( 'fail', 'warning' );

    /**
     * Select the failing AI-fixable criterion IDs from an audit result.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $audit      Audit result from AuditEngine::run_quick_audit().
     * @param string               $language   Two-letter site language code.
     * @param bool                 $has_images Whether the post content has an image.
     * @param string[]|null        $groups     Scope group keys to limit to, or null for every group.
     *
     * @return string[] Criterion IDs, in audit order, without duplicates.
     */
    public function select( array $audit, string $language, bool $has_images, ?array $groups = null ): array {
        $allowed = null === $groups ? OptimizeMetrics::all() : OptimizeMetrics::ids_for_groups( $groups );
        $ids     = array();

        foreach ( $this->criteria( $audit ) as $criterion ) {
            $id     = isset( $criterion['id'] ) ? (string) $criterion['id'] : '';
            $status = isset( $criterion['status'] ) ? (string) $criterion['status'] : '';
            if ( in_array( $status, self::FAILING_STATUSES, true )
                && in_array( $id, $allowed, true )
                && OptimizeMetrics::supports_language( $id, $language )
                && ( $has_images || ! in_array( $id, OptimizeMetrics::GROUPS['image_alt'], true ) )
                && ! in_array( $id, $ids, true )
            ) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Count failing AI-fixable criteria per scope group.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $audit      Audit result from AuditEngine::run_quick_audit().
     * @param string               $language   Two-letter site language code.
     * @param bool                 $has_images Whether the post content has an image.
     *
     * @return array<string, int> Failing count keyed by every group key.
     */
    public function count_by_group( array $audit, string $language, bool $has_images ): array {
        $counts = array_fill_keys( OptimizeMetrics::group_keys(), 0 );
        foreach ( $this->select( $audit, $language, $has_images ) as $id ) {
            $group = OptimizeMetrics::group_of( $id );
            if ( null !== $group ) {
                ++$counts[ $group ];
            }
        }
        return $counts;
    }

    /**
     * Whether post content contains an image.
     *
     * @since 1.0.0
     *
     * @param string $content Post content.
     *
     * @return bool True when the content has an img element.
     */
    public static function content_has_images( string $content ): bool {
        return false !== stripos( $content, '<img' );
    }

    /**
     * Flatten the section-grouped criteria of an audit result.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $audit Audit result.
     *
     * @return array<int, array<string, mixed>> Criterion rows.
     */
    private function criteria( array $audit ): array {
        if ( empty( $audit['criteria'] ) || ! is_array( $audit['criteria'] ) ) {
            return array();
        }

        $rows = array();
        foreach ( $audit['criteria'] as $section ) {
            if ( ! is_array( $section ) ) {
                continue;
            }
            foreach ( $section as $criterion ) {
                if ( is_array( $criterion ) ) {
                    $rows[] = $criterion;
                }
            }
        }
        return $rows;
    }
}
