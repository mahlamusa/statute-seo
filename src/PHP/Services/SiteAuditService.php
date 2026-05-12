<?php
namespace SeoMaestro\Services;

use SeoMaestro\Plugin;
use SeoMaestro\Settings;
use SeoMaestro\Utils\Logger;

/**
 * Site-wide SEO audit.
 *
 * Crawls every public post in batches and persists site-wide health to a
 * single option (`seo_maestro_site_audit_results`).
 *
 * Not to be confused with {@see AuditService}, which scores one post at a
 * time and stores per-post meta.
 *
 * @since 1.0.0
 */
class SiteAuditService {

    const STATUS_OPTION  = 'seo_maestro_site_audit_status';
    const RESULTS_OPTION = 'seo_maestro_site_audit_results';
    const BATCH_HOOK     = 'seo_maestro_site_audit_batch';
    const BATCH_SIZE     = 20;

    /**
     * Start a new site-wide audit.
     *
     * @return array{success: bool, message: string}
     */
    public function start_audit() {
        $current = $this->get_status();
        if ( $current['state'] === 'running' ) {
            return array(
                'success' => false,
                'message' => __( 'An audit is already running.', 'seo-maestro' ),
            );
        }

        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) || empty( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }

        global $wpdb;
        $placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $total = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($placeholders)",
                ...$post_types
            )
        );

        if ( $total === 0 ) {
            return array(
                'success' => false,
                'message' => __( 'No published posts found.', 'seo-maestro' ),
            );
        }

        $status = array(
            'state'      => 'running',
            'total'      => $total,
            'completed'  => 0,
            'current'    => '',
            'started_at' => current_time( 'mysql' ),
            'post_types' => $post_types,
        );
        update_option( self::STATUS_OPTION, $status, false );

        Logger::log( 'site_audit', 'start', array( 'total' => $total ) );

        $this->schedule_batch( 0 );

        return array(
            'success' => true,
            'message' => sprintf( __( 'Audit started for %d posts.', 'seo-maestro' ), $total ),
        );
    }

    /**
     * Process a batch of posts.
     *
     * @param int $offset Current offset.
     * @param int $batch_size Batch size.
     */
    public function process_batch( $offset, $batch_size ) {
        $status = get_option( self::STATUS_OPTION, array() );
        if ( ! is_array( $status ) || ( $status['state'] ?? '' ) !== 'running' ) {
            return;
        }

        $post_types = $status['post_types'] ?? array( 'post', 'page' );
        $posts      = get_posts(
            array(
                'post_type'      => $post_types,
                'post_status'    => 'publish',
                'posts_per_page' => $batch_size,
                'offset'         => $offset,
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'fields'         => 'ids',
            )
        );

        if ( empty( $posts ) ) {
            $this->finalize_audit( $status );
            return;
        }

        $audit_service = Plugin::get_instance()->get_audit_service();
        $per_post      = array();

        foreach ( $posts as $post_id ) {
            // Re-check cancellation between posts.
            $current_status = get_option( self::STATUS_OPTION, array() );
            if ( ! is_array( $current_status ) || ( $current_status['state'] ?? '' ) !== 'running' ) {
                return;
            }

            $post = get_post( $post_id );
            if ( ! $post ) {
                continue;
            }

            $status['current']   = $post->post_title;
            $status['completed'] = $offset + count( $per_post ) + 1;
            update_option( self::STATUS_OPTION, $status, false );

            $result = $audit_service->run_quick_audit( $post_id );
            if ( ! empty( $result['error'] ) ) {
                continue;
            }

            // Store per-post audit data (JSON-encoded since meta type is string).
            update_post_meta( $post_id, '_seo_maestro_audit_data', wp_json_encode( $result ) );
            update_post_meta( $post_id, '_seo_maestro_last_audit', current_time( 'mysql' ) );
            if ( isset( $result['score'] ) ) {
                update_post_meta( $post_id, '_seo_maestro_score', (int) $result['score'] );
            }

            $per_post[ $post_id ] = array(
                'score' => $result['score'] ?? 0,
                'title' => $post->post_title,
            );
        }

        $status['completed'] = $offset + count( $posts );
        update_option( self::STATUS_OPTION, $status, false );

        $new_offset = $offset + $batch_size;
        if ( $new_offset < $status['total'] ) {
            $this->schedule_batch( $new_offset );
        } else {
            $this->finalize_audit( $status );
        }
    }

    /**
     * Cancel a running audit.
     *
     * @return array{success: bool, message: string}
     */
    public function cancel_audit() {
        $status = get_option( self::STATUS_OPTION, array() );
        if ( ! is_array( $status ) || ( $status['state'] ?? '' ) !== 'running' ) {
            return array(
                'success' => false,
                'message' => __( 'No audit is running.', 'seo-maestro' ),
            );
        }

        $status['state'] = 'cancelled';
        update_option( self::STATUS_OPTION, $status, false );

        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( self::BATCH_HOOK );
        }

        Logger::log( 'site_audit', 'cancelled', array() );

        return array(
            'success' => true,
            'message' => __( 'Audit cancelled.', 'seo-maestro' ),
        );
    }

    /**
     * Get current audit status.
     *
     * @return array{state: string, total: int, completed: int, current: string, started_at: string}
     */
    public function get_status() {
        $status = get_option( self::STATUS_OPTION, array() );
        if ( ! is_array( $status ) ) {
            $status = array();
        }
        return array_merge(
            array(
                'state'      => 'idle',
                'total'      => 0,
                'completed'  => 0,
                'current'    => '',
                'started_at' => '',
            ),
            $status
        );
    }

    /**
     * Get stored audit results.
     *
     * @return array
     */
    public function get_results() {
        $results = get_option( self::RESULTS_OPTION, array() );
        return is_array( $results ) ? $results : array();
    }

    /**
     * Detect site-level SEO issues beyond per-post audits.
     *
     * @param array $post_types Post types to check.
     * @return array{critical: array, warning: array, info: array}
     */
    public function detect_site_issues( $post_types ) {
        global $wpdb;

        $issues = array(
            'critical' => array(),
            'warning'  => array(),
            'info'     => array(),
        );

        // SSL check.
        if ( strpos( home_url(), 'https://' ) !== 0 ) {
            $issues['critical'][] = array(
                'type'    => 'no_ssl',
                'title'   => __( 'Site is not using HTTPS', 'seo-maestro' ),
                'message' => __( 'Your site URL does not use HTTPS. SSL is important for SEO and security.', 'seo-maestro' ),
                'posts'   => array(),
            );
        }

        // Sitemap check.
        $sitemap_url  = home_url( '/sitemap_index.xml' );
        $sitemap_resp = wp_remote_get(
            $sitemap_url,
            array(
                'timeout'   => 5,
                'sslverify' => false,
            )
        );
        $sitemap_code = wp_remote_retrieve_response_code( $sitemap_resp );
        if ( is_wp_error( $sitemap_resp ) || $sitemap_code === 404 || $sitemap_code === 0 ) {
            $issues['warning'][] = array(
                'type'    => 'missing_sitemap',
                'title'   => __( 'XML Sitemap not found', 'seo-maestro' ),
                'message' => sprintf( __( 'No sitemap was found at %s. A sitemap helps search engines discover your content.', 'seo-maestro' ), $sitemap_url ),
                'posts'   => array(),
            );
        }

        $placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

        // Duplicate titles.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $dup_titles = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT pm.meta_value AS title, GROUP_CONCAT(pm.post_id) AS post_ids, COUNT(*) AS cnt
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE pm.meta_key = '_seo_maestro_title'
                   AND pm.meta_value != ''
                   AND p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                 GROUP BY pm.meta_value
                 HAVING cnt > 1",
                ...$post_types
            )
        );
        if ( ! empty( $dup_titles ) ) {
            $dup_posts = array();
            foreach ( $dup_titles as $row ) {
                $ids = array_map( 'intval', explode( ',', $row->post_ids ) );
                foreach ( $ids as $id ) {
                    $dup_posts[] = array(
                        'id'     => $id,
                        'title'  => get_the_title( $id ),
                        'edit'   => get_edit_post_link( $id, 'raw' ),
                        'detail' => sprintf( __( 'Shares SEO title: "%s"', 'seo-maestro' ), $row->title ),
                    );
                }
            }
            $issues['critical'][] = array(
                'type'    => 'duplicate_titles',
                'title'   => sprintf( __( '%d posts share duplicate SEO titles', 'seo-maestro' ), count( $dup_posts ) ),
                'message' => __( 'Multiple posts have the same SEO title, which confuses search engines.', 'seo-maestro' ),
                'posts'   => $dup_posts,
            );
        }

        // Missing meta descriptions.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $missing_desc = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_title
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_seo_maestro_meta_description'
                 WHERE p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                   AND (pm.meta_value IS NULL OR pm.meta_value = '')",
                ...$post_types
            )
        );
        if ( ! empty( $missing_desc ) ) {
            $posts_list = array();
            foreach ( $missing_desc as $row ) {
                $posts_list[] = array(
                    'id'    => (int) $row->ID,
                    'title' => $row->post_title,
                    'edit'  => get_edit_post_link( (int) $row->ID, 'raw' ),
                );
            }
            $issues['critical'][] = array(
                'type'    => 'missing_meta_description',
                'title'   => sprintf( __( '%d posts missing meta description', 'seo-maestro' ), count( $posts_list ) ),
                'message' => __( 'Posts without meta descriptions may show poor snippets in search results.', 'seo-maestro' ),
                'posts'   => $posts_list,
            );
        }

        // Missing focus keywords.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $missing_focus = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_title
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_seo_maestro_focus_keywords'
                 WHERE p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                   AND (pm.meta_value IS NULL OR pm.meta_value = '' OR pm.meta_value = 'a:0:{}')",
                ...$post_types
            )
        );
        if ( ! empty( $missing_focus ) ) {
            $posts_list = array();
            foreach ( $missing_focus as $row ) {
                $posts_list[] = array(
                    'id'    => (int) $row->ID,
                    'title' => $row->post_title,
                    'edit'  => get_edit_post_link( (int) $row->ID, 'raw' ),
                );
            }
            $issues['warning'][] = array(
                'type'    => 'missing_focus_keywords',
                'title'   => sprintf( __( '%d posts missing focus keywords', 'seo-maestro' ), count( $posts_list ) ),
                'message' => __( 'Setting focus keywords helps target your content for specific search queries.', 'seo-maestro' ),
                'posts'   => $posts_list,
            );
        }

        // Thin content (under 300 words) -- use CHAR_LENGTH heuristic to avoid loading full content.
        // Average English word is ~5 chars + 1 space = ~6 chars, so 300 words ~ 1800 chars.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $thin_candidates = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title
                 FROM {$wpdb->posts}
                 WHERE post_status = 'publish'
                   AND post_type IN ($placeholders)
                   AND CHAR_LENGTH(post_content) < 1800",
                ...$post_types
            )
        );
        $thin_list       = array();
        foreach ( $thin_candidates as $row ) {
            $content    = get_post_field( 'post_content', (int) $row->ID );
            $word_count = str_word_count( wp_strip_all_tags( $content ) );
            if ( $word_count < 300 ) {
                $thin_list[] = array(
                    'id'     => (int) $row->ID,
                    'title'  => $row->post_title,
                    'edit'   => get_edit_post_link( (int) $row->ID, 'raw' ),
                    'detail' => sprintf( __( '%d words', 'seo-maestro' ), $word_count ),
                );
            }
        }
        if ( ! empty( $thin_list ) ) {
            $issues['warning'][] = array(
                'type'    => 'thin_content',
                'title'   => sprintf( __( '%d posts with thin content (under 300 words)', 'seo-maestro' ), count( $thin_list ) ),
                'message' => __( 'Short content may rank poorly. Aim for at least 300 words per post.', 'seo-maestro' ),
                'posts'   => $thin_list,
            );
        }

        // Missing alt text -- only load posts that contain <img tags.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $img_posts        = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title, post_content
                 FROM {$wpdb->posts}
                 WHERE post_status = 'publish'
                   AND post_type IN ($placeholders)
                   AND post_content LIKE %s",
                ...array_merge( $post_types, array( '%<img%' ) )
            )
        );
        $missing_alt_list = array();
        foreach ( $img_posts as $row ) {
            if ( preg_match_all( '/<img\b[^>]*>/i', $row->post_content, $img_matches ) ) {
                foreach ( $img_matches[0] as $img_tag ) {
                    if ( ! preg_match( '/\balt\s*=\s*["\'][^"\']+["\']/i', $img_tag ) ) {
                        $missing_alt_list[] = array(
                            'id'    => (int) $row->ID,
                            'title' => $row->post_title,
                            'edit'  => get_edit_post_link( (int) $row->ID, 'raw' ),
                        );
                        break;
                    }
                }
            }
        }
        if ( ! empty( $missing_alt_list ) ) {
            $issues['warning'][] = array(
                'type'    => 'missing_alt_text',
                'title'   => sprintf( __( '%d posts with images missing alt text', 'seo-maestro' ), count( $missing_alt_list ) ),
                'message' => __( 'Images without alt text hurt accessibility and image SEO.', 'seo-maestro' ),
                'posts'   => $missing_alt_list,
            );
        }

        // Orphaned content -- posts not linked from any other post's content.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $all_posts = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title
                 FROM {$wpdb->posts}
                 WHERE post_status = 'publish'
                   AND post_type IN ($placeholders)",
                ...$post_types
            )
        );
        // Build a map of post ID => permalink for link matching.
        $permalink_map = array();
        foreach ( $all_posts as $row ) {
            $permalink_map[ (int) $row->ID ] = get_permalink( (int) $row->ID );
        }
        // Gather all post_content in one pass to scan for internal links.
        $linked_ids = array();
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $content_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_content
                 FROM {$wpdb->posts}
                 WHERE post_status = 'publish'
                   AND post_type IN ($placeholders)
                   AND post_content LIKE %s",
                ...array_merge( $post_types, array( '%href=%' ) )
            )
        );
        foreach ( $content_rows as $row ) {
            $source_id = (int) $row->ID;
            foreach ( $permalink_map as $target_id => $url ) {
                if ( $target_id === $source_id ) {
                    continue;
                }
                if ( strpos( $row->post_content, $url ) !== false ) {
                    $linked_ids[ $target_id ] = true;
                }
            }
        }
        $orphan_list = array();
        foreach ( $all_posts as $row ) {
            $pid = (int) $row->ID;
            if ( empty( $linked_ids[ $pid ] ) ) {
                $orphan_list[] = array(
                    'id'    => $pid,
                    'title' => $row->post_title,
                    'edit'  => get_edit_post_link( $pid, 'raw' ),
                );
            }
        }
        if ( ! empty( $orphan_list ) ) {
            $issues['info'][] = array(
                'type'    => 'orphaned_content',
                'title'   => sprintf( __( '%d posts with no internal links pointing to them', 'seo-maestro' ), count( $orphan_list ) ),
                'message' => __( 'Orphaned content is harder for search engines and users to discover. Add internal links to these posts from other content.', 'seo-maestro' ),
                'posts'   => $orphan_list,
            );
        }

        return $issues;
    }

    /**
     * Calculate overall health score from issue counts.
     *
     * @param array $per_post_scores Array of post scores.
     * @param array $site_issues     Issues grouped by severity.
     * @return int Score 0-100.
     */
    public function calculate_health_score( $per_post_scores, $site_issues ) {
        $critical_count = 0;
        $warning_count  = 0;
        $info_count     = 0;

        foreach ( $site_issues as $severity => $issues_list ) {
            $count = 0;
            foreach ( $issues_list as $issue ) {
                $count += max( 1, count( $issue['posts'] ?? array() ) );
            }
            if ( $severity === 'critical' ) {
                $critical_count = $count;
            } elseif ( $severity === 'warning' ) {
                $warning_count = $count;
            } else {
                $info_count = $count;
            }
        }

        $score = 100 - ( $critical_count * 5 + $warning_count * 2 + $info_count * 0.5 );
        return max( 0, min( 100, (int) round( $score ) ) );
    }

    /**
     * Finalize audit: detect site issues, calculate score, store results.
     *
     * @param array $status Current status array.
     */
    private function finalize_audit( $status ) {
        $post_types = $status['post_types'] ?? array( 'post', 'page' );

        // Gather per-post scores.
        $posts           = get_posts(
            array(
                'post_type'      => $post_types,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            )
        );
        $per_post_scores = array();
        $score_sum       = 0;
        foreach ( $posts as $post_id ) {
            $score             = (int) get_post_meta( $post_id, '_seo_maestro_score', true );
            $per_post_scores[] = $score;
            $score_sum        += $score;
        }
        $avg_score = count( $per_post_scores ) > 0 ? round( $score_sum / count( $per_post_scores ) ) : 0;

        $site_issues  = $this->detect_site_issues( $post_types );
        $health_score = $this->calculate_health_score( $per_post_scores, $site_issues );

        // Score distribution.
        $distribution = array(
            'good' => 0,
            'ok'   => 0,
            'poor' => 0,
        );
        foreach ( $per_post_scores as $s ) {
            if ( $s >= 70 ) {
                ++$distribution['good'];
            } elseif ( $s >= 40 ) {
                ++$distribution['ok'];
            } else {
                ++$distribution['poor'];
            }
        }

        $results = array(
            'health_score'   => $health_score,
            'avg_post_score' => (int) $avg_score,
            'total_posts'    => count( $posts ),
            'issues'         => $site_issues,
            'distribution'   => $distribution,
            'completed_at'   => current_time( 'mysql' ),
            'started_at'     => $status['started_at'] ?? '',
        );

        update_option( self::RESULTS_OPTION, $results, false );

        $status['state']     = 'complete';
        $status['current']   = '';
        $status['completed'] = $status['total'];
        update_option( self::STATUS_OPTION, $status, false );

        Logger::log(
            'site_audit',
            'complete',
            array(
                'health_score' => $health_score,
                'total'        => count( $posts ),
            )
        );
    }

    /**
     * Schedule a batch via Action Scheduler or fallback.
     *
     * @param int $offset Offset for this batch.
     */
    private function schedule_batch( $offset ) {
        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( self::BATCH_HOOK, array( $offset, self::BATCH_SIZE ) );
        } else {
            wp_schedule_single_event( time(), self::BATCH_HOOK, array( $offset, self::BATCH_SIZE ) );
        }
    }
}
