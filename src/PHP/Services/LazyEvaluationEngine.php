<?php
namespace StatuteSeo\Services;

use StatuteSeo\Plugin;
use StatuteSeo\Utils\Logger;
use StatuteSeo\Utils\ScoreBands;
use StatuteSeo\Utils\TitleTemplate;

/**
 * Lazy SEO evaluation engine.
 *
 * Powers the SureRank-style "magically works out of the box" experience for
 * posts that have never been audited. When the WordPress Posts/Pages list
 * table renders, the SEO Score column emits a placeholder span for each
 * un-scored post; the list-table-scores JS entry batches those IDs into one
 * REST call that flows through this service.
 *
 * Per-post flow:
 *
 *   1. Read the cached audit ({@see _statute_seo_audit_data}). If present and
 *      decodes to the AuditEngine result shape, derive the summary from it
 *      without re-running the engine.
 *   2. Otherwise call AuditEngine::run_quick_audit() and persist the result
 *      with the exact writes {@see \StatuteSeo\Jobs\RunAuditJob::audit_post()}
 *      performs — same meta keys, same JSON encoding — so the existing
 *      save_post invalidation flow remains authoritative.
 *   3. Wrap the audit work in a per-post transient lock to avoid racing with
 *      a save_post-triggered RunAuditJob for the same post.
 *
 * Reuses {@see ScoreBands} so the band/label returned here matches the
 * server-rendered chip pixel-for-pixel.
 *
 * @since 1.0.0
 */
class LazyEvaluationEngine {

    /**
     * Default cap on the number of posts evaluated in a single batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DEFAULT_BATCH_CAP = 40;

    /**
     * Lock TTL in seconds. Matches RunAuditJob's own audit lock so the two
     * code paths cooperate rather than overlap.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const LOCK_TTL = 120;

    /**
     * Summarize the SEO check status for a single post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID to summarize.
     *
     * @return array{
     *     score: int|null,
     *     band: string,
     *     label: string,
     *     goodChecks: int,
     *     fairChecks: int,
     *     badChecks: int,
     *     audited_at: string|null,
     *     can_edit: bool
     * } Summary suitable for the list-table chip.
     */
    public function summarize_for_post( int $post_id ): array {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return $this->empty_summary( $post_id );
        }

        $audit = $this->read_cached_audit( $post_id );
        if ( null === $audit ) {
            $audit = $this->run_and_persist( $post_id );
        }

        return $this->build_summary( $post_id, $audit );
    }

    /**
     * Summarize a batch of posts in one call.
     *
     * Caps the batch size to bound REST request time on lists where most
     * rows are un-audited. Anything past the cap is silently dropped — the
     * frontend already chunks, so the cap is defense-in-depth.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs to summarize.
     * @param int   $cap      Maximum number of IDs to process. Defaults to {@see self::DEFAULT_BATCH_CAP}.
     *
     * @return array<int, array> Map of post_id => summary array.
     */
    public function summarize_many( array $post_ids, int $cap = self::DEFAULT_BATCH_CAP ): array {
        $unique = array();
        foreach ( $post_ids as $raw_id ) {
            $id = (int) $raw_id;
            if ( $id > 0 && ! isset( $unique[ $id ] ) ) {
                $unique[ $id ] = true;
            }
        }
        $ids = array_keys( $unique );
        if ( $cap > 0 && count( $ids ) > $cap ) {
            $ids = array_slice( $ids, 0, $cap );
        }

        $out = array();
        foreach ( $ids as $id ) {
            $out[ $id ] = $this->summarize_for_post( $id );
        }
        return $out;
    }

    /**
     * Derive good/fair/bad criterion counts from a stored audit payload.
     *
     * Walks every section in the AuditEngine result shape and bucketizes by
     * status. {@see \StatuteSeo\Audit\CriterionResult} emits one of
     * pass|warning|fail|info|na — info and na are excluded from the score
     * and excluded here too so the buckets sum to "actionable" criteria.
     *
     * Exposed publicly so tests can exercise the classifier with synthetic
     * payloads without touching the database.
     *
     * @since 1.0.0
     *
     * @param array $audit AuditEngine result array (the one stored in
     *                     `_statute_seo_audit_data`).
     *
     * @return array{goodChecks: int, fairChecks: int, badChecks: int} Bucket counts.
     */
    public function derive_counts( array $audit ): array {
        $good = 0;
        $fair = 0;
        $bad  = 0;

        $sections = isset( $audit['criteria'] ) && is_array( $audit['criteria'] ) ? $audit['criteria'] : array();
        foreach ( $sections as $section ) {
            if ( ! is_array( $section ) ) {
                continue;
            }
            foreach ( $section as $criterion ) {
                if ( ! is_array( $criterion ) || ! isset( $criterion['status'] ) ) {
                    continue;
                }
                switch ( $criterion['status'] ) {
                    case 'pass':
                        ++$good;
                        break;
                    case 'warning':
                        ++$fair;
                        break;
                    case 'fail':
                        ++$bad;
                        break;
                    default:
                        // info and na are excluded from the score so we ignore them here too.
                        break;
                }
            }
        }

        return array(
            'goodChecks' => $good,
            'fairChecks' => $fair,
            'badChecks'  => $bad,
        );
    }

    /**
     * Read the cached audit payload from post meta, if present and valid.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array|null Decoded audit array, or null when missing/invalid.
     */
    private function read_cached_audit( int $post_id ): ?array {
        $raw = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return null;
        }
        $decoded = json_decode( $raw, true );
        if ( ! is_array( $decoded ) || ! isset( $decoded['criteria'] ) ) {
            return null;
        }
        return $decoded;
    }

    /**
     * Run AuditEngine for the post and persist the result.
     *
     * Mirrors the writes {@see \StatuteSeo\Jobs\RunAuditJob::audit_post()}
     * performs so the lazy and async paths produce identical meta state.
     * Acquires a per-post transient lock with the same key/TTL as the job
     * to prevent racing with a save_post-triggered audit.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array|null AuditEngine result, or null when the audit was
     *                    skipped (locked) or errored.
     */
    private function run_and_persist( int $post_id ): ?array {
        $lock_key = 'statute_seo_audit_lock_' . $post_id;
        if ( get_transient( $lock_key ) ) {
            // Another worker already auditing this post. Surface the previously
            // cached value if any; otherwise return null and let the caller
            // render the neutral "No data" chip until the next page load.
            return $this->read_cached_audit( $post_id );
        }

        $meta_overrides = array();
        $seo_title = get_post_meta( $post_id, '_statute_seo_title', true );
        $meta_desc = get_post_meta( $post_id, '_statute_seo_meta_description', true );

        if ( empty( $seo_title ) || empty( $meta_desc ) ) {
            $simulated = $this->resolve_global_templates( $post_id );
            if ( empty( $seo_title ) && ! empty( $simulated['title'] ) ) {
                $meta_overrides['_statute_seo_title'] = $simulated['title'];
            }
            if ( empty( $meta_desc ) && ! empty( $simulated['description'] ) ) {
                $meta_overrides['_statute_seo_meta_description'] = $simulated['description'];
            }
        }

        set_transient( $lock_key, 1, self::LOCK_TTL );
        try {
            $audit = Plugin::get_instance()->get_audit_service()->run_quick_audit( $post_id, $meta_overrides );
        } finally {
            delete_transient( $lock_key );
        }

        if ( ! is_array( $audit ) || ! empty( $audit['error'] ) ) {
            $error = is_array( $audit ) && isset( $audit['error'] ) ? (string) $audit['error'] : 'unknown';
            Logger::log(
                'audit',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => $error,
                    'source'  => 'lazy-evaluation',
                )
            );
            return null;
        }

        update_post_meta( $post_id, '_statute_seo_audit_data', wp_json_encode( $audit ) );
        update_post_meta( $post_id, '_statute_seo_last_audit', current_time( 'mysql' ) );
        if ( isset( $audit['score'] ) ) {
            update_post_meta( $post_id, '_statute_seo_score', (int) $audit['score'] );
        }

        return $audit;
    }

    /**
     * Build the summary payload from an audit array (or empty state).
     *
     * @since 1.0.0
     *
     * @param int        $post_id Post ID.
     * @param array|null $audit   AuditEngine result, or null when no data.
     *
     * @return array Summary array.
     */
    private function build_summary( int $post_id, ?array $audit ): array {
        $score = null;
        if ( is_array( $audit ) && isset( $audit['score'] ) && is_numeric( $audit['score'] ) ) {
            $score = max( 0, min( 100, (int) $audit['score'] ) );
        }
        if ( null === $score ) {
            $stored = get_post_meta( $post_id, '_statute_seo_score', true );
            if ( is_numeric( $stored ) ) {
                $score = max( 0, min( 100, (int) $stored ) );
            }
        }

        $band   = ScoreBands::classify( $score );
        $counts = is_array( $audit )
            ? $this->derive_counts( $audit )
            : array(
                'goodChecks' => 0,
                'fairChecks' => 0,
                'badChecks'  => 0,
            );

        $audited_at = get_post_meta( $post_id, '_statute_seo_last_audit', true );

        return array(
            'score'      => $score,
            'band'       => $band['band'],
            'label'      => $band['label'],
            'goodChecks' => $counts['goodChecks'],
            'fairChecks' => $counts['fairChecks'],
            'badChecks'  => $counts['badChecks'],
            'audited_at' => is_string( $audited_at ) && '' !== $audited_at ? $audited_at : null,
            'can_edit'   => current_user_can( 'edit_post', $post_id ),
        );
    }

    /**
     * Build a neutral "no data" summary for an invalid post ID.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID (used only for `can_edit` resolution).
     *
     * @return array Empty summary array.
     */
    private function empty_summary( int $post_id ): array {
        $band = ScoreBands::classify( null );
        return array(
            'score'      => null,
            'band'       => $band['band'],
            'label'      => $band['label'],
            'goodChecks' => 0,
            'fairChecks' => 0,
            'badChecks'  => 0,
            'audited_at' => null,
            'can_edit'   => current_user_can( 'edit_post', $post_id ),
        );
    }

    /**
     * Simulate meta titles and descriptions based on global settings templates.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     * @return array{title: string, description: string}
     */
    private function resolve_global_templates( int $post_id ): array {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return array(
                'title'       => '',
                'description' => '',
            );
        }

        return array(
            'title'       => TitleTemplate::resolve_title( $post ),
            'description' => TitleTemplate::resolve_description( $post ),
        );
    }
}
