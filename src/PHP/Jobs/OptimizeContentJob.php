<?php
namespace SeoMaestro\Jobs;

use SeoMaestro\Services\OpenAIService;
use SeoMaestro\Services\AuditService;
use SeoMaestro\Utils\Logger;
use SeoMaestro\Settings;
use Exception;

/**
 * Background job: run audit, call OpenAI, store and optionally apply optimizations.
 */
class OptimizeContentJob {

    /**
     * Run optimization for a single post (audit, OpenAI, store, optional apply).
     *
     * @param int $post_id Post ID.
     */
    public static function execute( $post_id ): void {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }

        // Snapshot current meta before optimization for before/after comparison.
        self::snapshot_pre_optimization( $post_id );

        try {
            $audit_service = new AuditService();
            $raw_audit     = get_post_meta( $post_id, '_seo_maestro_audit_data', true );
            $audit_data    = is_string( $raw_audit ) ? json_decode( $raw_audit, true ) : $raw_audit;
            if ( empty( $audit_data ) || ! is_array( $audit_data ) ) {
                $audit_data = $audit_service->run_quick_audit( $post_id );
                update_post_meta( $post_id, '_seo_maestro_audit_data', wp_json_encode( $audit_data ) );
                update_post_meta( $post_id, '_seo_maestro_last_audit', current_time( 'mysql' ) );
                if ( isset( $audit_data['score'] ) ) {
                    update_post_meta( $post_id, '_seo_maestro_score', (int) $audit_data['score'] );
                }
            }

            $open_ai       = new OpenAIService();
            $optimizations = $open_ai->optimize_content( $post_id, $audit_data );

            if ( ! $optimizations ) {
                Logger::log(
                    'optimize',
                    'error',
                    array(
                        'post_id' => $post_id,
                        'message' => 'No optimizations returned',
                    )
                );
                return;
            }

            self::store_optimizations( $post_id, $optimizations );

            if ( Settings::get( 'optimization', 'auto_apply', false ) ) {
                self::apply_optimizations( $post_id, $optimizations );
            }

            Logger::log(
                'optimize',
                'success',
                array(
                    'post_id' => $post_id,
                    'title'   => $optimizations['title'],
                )
            );
        } catch ( Exception $e ) {
            Logger::log(
                'optimize',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => $e->getMessage(),
                )
            );
        }
    }

    /**
     * Save optimization results to post meta.
     *
     * @param int   $post_id       Post ID.
     * @param array $optimizations Optimized title, meta_description, h1, focus_keywords, internal_links.
     */
    private static function store_optimizations( $post_id, $optimizations ): void {
        update_post_meta( $post_id, '_seo_maestro_title', $optimizations['title'] );
        update_post_meta( $post_id, '_seo_maestro_meta_description', $optimizations['meta_description'] );
        update_post_meta( $post_id, '_seo_maestro_h1_tag', $optimizations['h1'] );
        update_post_meta( $post_id, '_seo_maestro_focus_keywords', $optimizations['focus_keywords'] );
        update_post_meta( $post_id, '_seo_maestro_internal_links', $optimizations['internal_links'] );
        update_post_meta( $post_id, '_seo_maestro_last_optimization', current_time( 'mysql' ) );

        $raw   = get_post_meta( $post_id, '_seo_maestro_audit_data', true );
        $audit = is_string( $raw ) ? json_decode( $raw, true ) : null;
        $score = is_array( $audit ) && isset( $audit['score'] ) ? (int) $audit['score'] : 85;
        update_post_meta( $post_id, '_seo_maestro_score', $score );
    }

    /**
     * Apply optimizations to post title and excerpt.
     *
     * @param int   $post_id       Post ID.
     * @param array $optimizations Must include title and meta_description.
     */
    private static function apply_optimizations( $post_id, $optimizations ): void {
        wp_update_post(
            array(
                'ID'           => $post_id,
                'post_title'   => $optimizations['title'],
                'post_excerpt' => $optimizations['meta_description'],
            )
        );
    }

    /**
     * Snapshot current SEO meta into a transient before optimization.
     *
     * @param int $post_id Post ID.
     */
    private static function snapshot_pre_optimization( $post_id ): void {
        $snapshot = array(
            'title'            => get_post_meta( $post_id, '_seo_maestro_title', true ),
            'meta_description' => get_post_meta( $post_id, '_seo_maestro_meta_description', true ),
            'focus_keywords'   => get_post_meta( $post_id, '_seo_maestro_focus_keywords', true ),
            'score'            => (int) get_post_meta( $post_id, '_seo_maestro_score', true ),
        );
        set_transient( 'seo_maestro_pre_optimize_' . $post_id, $snapshot, DAY_IN_SECONDS );
    }

    /**
     * Get pre-optimization snapshot for a post.
     *
     * @param int $post_id Post ID.
     * @return array|false Snapshot data or false if not found.
     */
    public static function get_pre_optimization_snapshot( $post_id ) {
        return get_transient( 'seo_maestro_pre_optimize_' . $post_id );
    }
}
