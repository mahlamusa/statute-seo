<?php
namespace StatuteSeo\Audit;

use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\SiteAuditBatchJob;
use StatuteSeo\Plugin;

use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Settings;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\Logger;
use StatuteSeo\Utils\QueryCache;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide SEO audit.
 *
 * Crawls every public post in batches and persists site-wide health to a
 * single option (`statute_seo_site_audit_results`).
 *
 * Not to be confused with {@see AuditService}, which scores one post at a
 * time and stores per-post meta.
 *
 * @since 1.0.0
 */
class SiteAuditEngine {

    const STATUS_OPTION  = 'statute_seo_site_audit_status';
    const RESULTS_OPTION = 'statute_seo_site_audit_results';
    const BATCH_HOOK     = 'statute_seo_site_audit_batch';
    const BATCH_SIZE     = 20;

    /**
     * Count the published posts a site audit would score.
     *
     * @since 1.0.0
     *
     * @return int Published posts of the audited post types.
     */
    public function count_posts_to_audit(): int {
        return $this->count_published( $this->resolve_audit_post_types() );
    }

    /**
     * Count the published posts of some post types.
     *
     * Cached in the object cache until a post or post meta changes.
     *
     * @since 1.0.0
     *
     * @param string[] $post_types Post types.
     *
     * @return int Published posts.
     */
    private function count_published( array $post_types ): int {
        $cache_key = QueryCache::key( 'site_audit_post_count', array( QueryCache::POSTS ), $post_types );
        $total     = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $total ) {
            global $wpdb;
            $placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached in the object cache.
            $total = (int) $wpdb->get_var(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders contains only %s tokens from array_fill.
                    "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($placeholders)",
                    ...$post_types
                )
            );
            wp_cache_set( $cache_key, $total, QueryCache::GROUP, QueryCache::TTL );
        }

        return (int) $total;
    }

    /**
     * Start a new site-wide audit.
     *
     * The count of posts to audit is cached until a post or post meta changes.
     * The start time is stored as an ISO 8601 UTC time with its offset, so the
     * Site Auditor shows the right relative time in any browser time zone.
     *
     * @since 1.0.0
     *
     * @return array{success: bool, message: string}
     */
    public function start_audit() {
        $current = $this->get_status();
        if ( 'running' === $current['state'] ) {
            return array(
                'success' => false,
                'message' => __( 'An audit is already running.', 'statute-seo' ),
            );
        }

        $post_types = $this->resolve_audit_post_types();
        $total      = $this->count_published( $post_types );

        if ( 0 === $total ) {
            return array(
                'success' => false,
                'message' => __( 'No published posts found.', 'statute-seo' ),
            );
        }

        $status = array(
            'state'      => 'running',
            'total'      => $total,
            'completed'  => 0,
            'current'    => '',
            'started_at' => gmdate( 'c' ),
            'post_types' => $post_types,
        );
        update_option( self::STATUS_OPTION, $status, false );

        Logger::log( 'site_audit', 'start', array( 'total' => $total ) );

        $this->schedule_batch( 0 );

        return array(
            'success' => true,
            /* translators: %d is the number of posts queued for audit */
            'message' => sprintf( __( 'Audit started for %d posts.', 'statute-seo' ), $total ),
        );
    }

    /**
     * Process a batch of posts.
     *
     * @param int $offset Current offset.
     * @param int $batch_size Batch size.
     */
    public function process_batch( $offset, $batch_size ): void {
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

        $audit_service = Plugin::get_instance()->get_audit_engine();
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
            AuditMetaStore::save( $post_id, $result );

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
                'message' => __( 'No audit is running.', 'statute-seo' ),
            );
        }

        $status['state'] = 'cancelled';
        update_option( self::STATUS_OPTION, $status, false );

        // Clear every queued batch regardless of (offset, batch_size) args.
        JobDispatcher::unschedule_all_for_hook( new SiteAuditBatchJob() );

        Logger::log( 'site_audit', 'cancelled', array() );

        return array(
            'success' => true,
            'message' => __( 'Audit cancelled.', 'statute-seo' ),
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
     * Resolve which post types the site auditor should sweep.
     *
     * Reads the `optimization.post_types` setting and clamps to currently
     * registered public post types so a deleted plugin doesn't leave us
     * querying for a ghost type. Falls back to every public post type
     * (minus attachment) so users who never opened Settings still get the
     * full sweep — previously the auditor stopped at "post" + "page" by
     * default, hiding custom post types from results.
     *
     * @since 1.0.0
     *
     * @return array<int, string> Post type slugs.
     */
    private function resolve_audit_post_types(): array {
        $configured = Settings::get( 'optimization', 'post_types', array() );
        $configured = is_array( $configured ) ? array_values( array_filter( array_map( 'sanitize_key', $configured ) ) ) : array();

        $available = array_diff(
            array_keys( get_post_types( array( 'public' => true ), 'names' ) ),
            array( 'attachment' )
        );

        $resolved = array_values( array_intersect( $configured, $available ) );
        if ( empty( $resolved ) ) {
            $resolved = array_values( $available );
        }

        /**
         * Filter the post types swept by the site auditor.
         *
         * @since 1.0.0
         *
         * @param array<int, string> $resolved Sanitized post type slugs.
         * @param array<int, string> $configured Raw setting value.
         */
        $resolved = (array) apply_filters( 'statute_seo_site_audit_post_types', $resolved, $configured );

        if ( empty( $resolved ) ) {
            $resolved = TrackedPostTypes::registered( TrackedPostTypes::defaults() );
        }

        return $resolved;
    }

    /**
     * Detect site-level SEO issues beyond per-post audits.
     *
     * @since 1.0.0
     *
     * @param array $post_types Post types to check.
     *
     * @return array{critical: array, warning: array, info: array}
     */
    public function detect_site_issues( $post_types ) {
        $issues = array(
            'critical' => array(),
            'warning'  => array(),
            'info'     => array(),
        );

        // SSL check. Skipped on local/development environments where HTTPS is
        // not expected and would only produce noise.
        if ( ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true )
            && 0 !== strpos( home_url(), 'https://' )
        ) {
            $issues['critical'][] = array(
                'type'    => 'no_ssl',
                'title'   => __( 'Site is not using HTTPS', 'statute-seo' ),
                'message' => __( 'Your site URL does not use HTTPS. SSL is important for SEO and security.', 'statute-seo' ),
                'posts'   => array(),
            );
        }

        // Sitemap check. Only a genuine problem when no sitemap is served at
        // all — see has_sitemap() for the module-aware, multi-endpoint probe.
        if ( ! $this->has_sitemap() ) {
            $issues['warning'][] = array(
                'type'    => 'missing_sitemap',
                'title'   => __( 'XML Sitemap not found', 'statute-seo' ),
                'message' => __( 'No XML sitemap is being served. A sitemap helps search engines discover your content — enable the Sitemap module under Statute SEO → Modules.', 'statute-seo' ),
                'posts'   => array(),
            );
        }

        $rows = $this->find_post_issues( $post_types );

        if ( ! empty( $rows['duplicate_titles'] ) ) {
            $dup_posts = array();
            foreach ( $rows['duplicate_titles'] as $row ) {
                $ids = array_map( 'intval', explode( ',', $row->post_ids ) );
                foreach ( $ids as $id ) {
                    $dup_posts[] = array(
                        'id'     => $id,
                        'title'  => get_the_title( $id ),
                        'edit'   => get_edit_post_link( $id, 'raw' ),
                        /* translators: %s is the duplicate SEO title string */
                        'detail' => sprintf( __( 'Shares SEO title: "%s"', 'statute-seo' ), $row->title ),
                    );
                }
            }
            $issues['critical'][] = array(
                'type'    => 'duplicate_titles',
                /* translators: %d is the number of posts with duplicate SEO titles */
                'title'   => sprintf( _n( '%d post shares a duplicate SEO title', '%d posts share duplicate SEO titles', count( $dup_posts ), 'statute-seo' ), count( $dup_posts ) ),
                'message' => __( 'Multiple posts have the same SEO title, which confuses search engines.', 'statute-seo' ),
                'posts'   => $dup_posts,
            );
        }

        if ( ! empty( $rows['missing_description'] ) ) {
            $posts_list = array();
            foreach ( $rows['missing_description'] as $row ) {
                $posts_list[] = array(
                    'id'    => (int) $row->ID,
                    'title' => $row->post_title,
                    'edit'  => get_edit_post_link( (int) $row->ID, 'raw' ),
                );
            }
            $issues['critical'][] = array(
                'type'    => 'missing_meta_description',
                /* translators: %d is the number of posts missing a meta description */
                'title'   => sprintf( _n( '%d post missing meta description', '%d posts missing meta description', count( $posts_list ), 'statute-seo' ), count( $posts_list ) ),
                'message' => __( 'Posts without meta descriptions may show poor snippets in search results.', 'statute-seo' ),
                'posts'   => $posts_list,
            );
        }

        if ( ! empty( $rows['missing_focus'] ) ) {
            $posts_list = array();
            foreach ( $rows['missing_focus'] as $row ) {
                $posts_list[] = array(
                    'id'    => (int) $row->ID,
                    'title' => $row->post_title,
                    'edit'  => get_edit_post_link( (int) $row->ID, 'raw' ),
                );
            }
            $issues['warning'][] = array(
                'type'    => 'missing_focus_keywords',
                /* translators: %d is the number of posts missing a focus keyword */
                'title'   => sprintf( _n( '%d post missing focus keywords', '%d posts missing focus keywords', count( $posts_list ), 'statute-seo' ), count( $posts_list ) ),
                'message' => __( 'Setting focus keywords helps target your content for specific search queries.', 'statute-seo' ),
                'posts'   => $posts_list,
            );
        }

        $thin_list = array();
        foreach ( $rows['thin_content'] as $row ) {
            $thin_list[] = array(
                'id'     => (int) $row->ID,
                'title'  => $row->post_title,
                'edit'   => get_edit_post_link( (int) $row->ID, 'raw' ),
                /* translators: %d is the word count of the thin post */
                'detail' => sprintf( _n( '%d word', '%d words', $row->word_count, 'statute-seo' ), $row->word_count ),
            );
        }
        if ( ! empty( $thin_list ) ) {
            $issues['warning'][] = array(
                'type'    => 'thin_content',
                /* translators: %d is the number of posts with fewer than 300 words */
                'title'   => sprintf( _n( '%d post with thin content (under 300 words)', '%d posts with thin content (under 300 words)', count( $thin_list ), 'statute-seo' ), count( $thin_list ) ),
                'message' => __( 'Short content may rank poorly. Aim for at least 300 words per post.', 'statute-seo' ),
                'posts'   => $thin_list,
            );
        }

        $missing_alt_list = array();
        foreach ( $rows['missing_alt'] as $row ) {
            $missing_alt_list[] = array(
                'id'    => (int) $row->ID,
                'title' => $row->post_title,
                'edit'  => get_edit_post_link( (int) $row->ID, 'raw' ),
            );
        }
        if ( ! empty( $missing_alt_list ) ) {
            $issues['warning'][] = array(
                'type'    => 'missing_alt_text',
                /* translators: %d is the number of posts with images missing alt text */
                'title'   => sprintf( _n( '%d post with images missing alt text', '%d posts with images missing alt text', count( $missing_alt_list ), 'statute-seo' ), count( $missing_alt_list ) ),
                'message' => __( 'Images without alt text hurt accessibility and image SEO.', 'statute-seo' ),
                'posts'   => $missing_alt_list,
            );
        }

        $orphan_list = array();
        foreach ( $rows['orphans'] as $row ) {
            $pid           = (int) $row->ID;
            $orphan_list[] = array(
                'id'    => $pid,
                'title' => $row->post_title,
                'edit'  => get_edit_post_link( $pid, 'raw' ),
            );
        }
        if ( ! empty( $orphan_list ) ) {
            $issues['info'][] = array(
                'type'    => 'orphaned_content',
                /* translators: %d is the number of posts with no internal links pointing to them */
                'title'   => sprintf( _n( '%d post with no internal links pointing to it', '%d posts with no internal links pointing to them', count( $orphan_list ), 'statute-seo' ), count( $orphan_list ) ),
                'message' => __( 'Orphaned content is harder for search engines and users to discover. Add internal links to these posts from other content.', 'statute-seo' ),
                'posts'   => $orphan_list,
            );
        }

        // Layer in user + term meta-completeness so the site auditor reports
        // on every authored surface, not just posts.
        $this->add_user_issues( $issues );
        $this->add_term_issues( $issues );

        return $issues;
    }

    /**
     * Find the posts each post-level site check flags.
     *
     * Runs the post and post meta queries behind the site checks. The scans
     * that read post content (thin content, image alt text and inbound links)
     * are reduced to post rows here, so the cached result stays small. The
     * result is cached until a post or post meta changes.
     *
     * @since 1.0.0
     *
     * @param array $post_types Post types to check.
     *
     * @return array{duplicate_titles: object[], missing_description: object[], missing_focus: object[], thin_content: object[], missing_alt: object[], orphans: object[]} Flagged rows per check; thin content rows also carry a word_count.
     */
    private function find_post_issues( array $post_types ): array {
        $cache_key = QueryCache::key( 'site_audit_post_issues', array( QueryCache::POSTS ), $post_types );
        $found     = wp_cache_get( $cache_key, QueryCache::GROUP );
        if ( false !== $found ) {
            return $found;
        }

        global $wpdb;
        $placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

        // Duplicate titles.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared -- $placeholders contains only %s tokens built via array_fill; post types are sanitized settings values. Cached in the object cache.
        $dup_titles = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT pm.meta_value AS title, GROUP_CONCAT(pm.post_id) AS post_ids, COUNT(*) AS cnt
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE pm.meta_key = '_statute_seo_title'
                   AND pm.meta_value != ''
                   AND p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                 GROUP BY pm.meta_value
                 HAVING cnt > 1",
                ...$post_types
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared

        // Missing meta descriptions.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The appended noindex_exclusion_sql() fragment is fixed SQL that only names the postmeta table. Cached in the object cache.
        $missing_desc = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_title
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_statute_seo_meta_description'
                 WHERE p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                   AND (pm.meta_value IS NULL OR pm.meta_value = '')"
                . $this->noindex_exclusion_sql(),
                ...$post_types
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Missing focus keywords.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The appended noindex_exclusion_sql() fragment is fixed SQL that only names the postmeta table. Cached in the object cache.
        $missing_focus = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_title
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_statute_seo_focus_keywords'
                 WHERE p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                   AND (pm.meta_value IS NULL OR pm.meta_value = '' OR pm.meta_value = 'a:0:{}')"
                . $this->noindex_exclusion_sql(),
                ...$post_types
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Thin content (under 300 words) -- use CHAR_LENGTH heuristic to avoid loading full content.
        // Average English word is ~5 chars + 1 space = ~6 chars, so 300 words ~ 1800 chars.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The appended noindex_exclusion_sql() fragment is fixed SQL that only names the postmeta table. Cached in the object cache.
        $thin_candidates = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_title
                 FROM {$wpdb->posts} p
                 WHERE p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                   AND CHAR_LENGTH(p.post_content) < 1800"
                . $this->noindex_exclusion_sql(),
                ...$post_types
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $thin_content = array();
        foreach ( $thin_candidates as $row ) {
            $content    = get_post_field( 'post_content', (int) $row->ID );
            $word_count = str_word_count( wp_strip_all_tags( $content ) );
            if ( $word_count < 300 ) {
                $row->word_count = $word_count;
                $thin_content[]  = $row;
            }
        }

        // Missing alt text -- only load posts that contain <img tags.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The appended noindex_exclusion_sql() fragment is fixed SQL that only names the postmeta table. Cached in the object cache.
        $img_posts = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_title, p.post_content
                 FROM {$wpdb->posts} p
                 WHERE p.post_status = 'publish'
                   AND p.post_type IN ($placeholders)
                   AND p.post_content LIKE %s"
                . $this->noindex_exclusion_sql(),
                ...array_merge( $post_types, array( '%<img%' ) )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $missing_alt = array();
        foreach ( $img_posts as $row ) {
            if ( preg_match_all( '/<img\b[^>]*>/i', $row->post_content, $img_matches ) ) {
                foreach ( $img_matches[0] as $img_tag ) {
                    if ( ImageAltAttribute::is_missing( $img_tag ) ) {
                        $missing_alt[] = (object) array(
                            'ID'         => $row->ID,
                            'post_title' => $row->post_title,
                        );
                        break;
                    }
                }
            }
        }

        // Orphaned content -- posts not linked from any other post's content.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared -- $placeholders contains only %s tokens built via array_fill. Cached in the object cache.
        $all_posts = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title
                 FROM {$wpdb->posts}
                 WHERE post_status = 'publish'
                   AND post_type IN ($placeholders)",
                ...$post_types
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared
        // Build a map of post ID => permalink for link matching.
        $permalink_map = array();
        foreach ( $all_posts as $row ) {
            $permalink_map[ (int) $row->ID ] = get_permalink( (int) $row->ID );
        }
        // Gather all post_content in one pass to scan for internal links.
        $linked_ids = array();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared -- $placeholders contains only %s tokens built via array_fill. Cached in the object cache.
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
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared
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
        $orphans = array();
        foreach ( $all_posts as $row ) {
            if ( empty( $linked_ids[ (int) $row->ID ] ) ) {
                $orphans[] = $row;
            }
        }

        $found = array(
            'duplicate_titles'    => $dup_titles,
            'missing_description' => $missing_desc,
            'missing_focus'       => $missing_focus,
            'thin_content'        => $thin_content,
            'missing_alt'         => $missing_alt,
            'orphans'             => $orphans,
        );
        wp_cache_set( $cache_key, $found, QueryCache::GROUP, QueryCache::TTL );

        return $found;
    }

    /**
     * Determine whether the site serves an XML sitemap.
     *
     * The plugin's own Sitemap module is authoritative: when enabled it always
     * serves /sitemap_index.xml, so no network probe is needed (and a flaky
     * loopback request must never produce a false "not found" warning). When
     * the module is off, probe the index another SEO plugin usually serves
     * and, when core sitemaps are on, the index URL core reports, which
     * follows the permalink structure and any filter on it. Redirects are
     * followed and a 2xx/3xx XML response counts as a sitemap being present:
     * with plain permalinks a pretty sitemap address can answer with the
     * home page.
     *
     * @since 1.0.0
     *
     * @return bool True when a sitemap is being served, false otherwise.
     */
    private function has_sitemap(): bool {
        if ( ModuleRegistry::is_enabled( 'sitemap' ) ) {
            return true;
        }

        $candidates = array( home_url( '/sitemap_index.xml' ) );

        $core = wp_sitemaps_get_server();
        if ( $core->sitemaps_enabled() ) {
            $candidates[] = $core->index->get_index_url();
        }

        foreach ( $candidates as $url ) {
            $resp = wp_remote_get(
                $url,
                array(
                    'timeout'     => 8,
                    'sslverify'   => apply_filters( 'statute_seo_sslverify', true ),
                    'redirection' => 3,
                )
            );

            if ( is_wp_error( $resp ) ) {
                continue;
            }

            $code = (int) wp_remote_retrieve_response_code( $resp );
            // A repeated header comes back as an array.
            $type = implode( ',', (array) wp_remote_retrieve_header( $resp, 'content-type' ) );
            if ( $code >= 200 && $code < 400 && false !== stripos( $type, 'xml' ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * SQL fragment that excludes posts explicitly marked noindex.
     *
     * Mirrors the Sitemap generator's exclusion so the auditor never flags an
     * intentionally hidden page (e.g. cart, checkout, account) for missing SEO
     * metadata it does not need. Correlates on the posts-table alias `p`.
     *
     * The literal percent signs are doubled so the fragment is safe to
     * concatenate into a string passed through {@see wpdb::prepare()}.
     *
     * @since 1.0.0
     *
     * @return string SQL `AND NOT EXISTS (...)` clause, safe to append to a prepared query.
     */
    private function noindex_exclusion_sql(): string {
        global $wpdb;

        return " AND NOT EXISTS (
            SELECT 1 FROM {$wpdb->postmeta} nix
            WHERE nix.post_id = p.ID
              AND nix.meta_key = '_statute_seo_robots'
              AND nix.meta_value LIKE '%%noindex%%'
        )";
    }

    /**
     * Add issues for users (authors) missing SEO meta on their author archives.
     *
     * Walks every user who has authored ≥1 published post (i.e., the people
     * whose author archive pages are actually indexable). Reports counts of
     * missing SEO title + meta description.
     *
     * @since 1.0.0
     *
     * @param array{critical: array, warning: array, info: array} $issues Issue bucket (mutated).
     *
     * @return void
     */
    private function add_user_issues( array &$issues ): void {
        $users = get_users(
            array(
                'has_published_posts' => true,
                'fields'              => array( 'ID', 'display_name' ),
            )
        );

        $missing_title = array();
        $missing_desc  = array();

        foreach ( $users as $u ) {
            $uid   = (int) $u->ID;
            $title = get_user_meta( $uid, '_statute_seo_title', true );
            $desc  = get_user_meta( $uid, '_statute_seo_meta_description', true );

            $row = array(
                'id'    => $uid,
                'title' => $u->display_name,
                'edit'  => get_edit_user_link( $uid ),
            );

            if ( ! is_string( $title ) || '' === trim( $title ) ) {
                $missing_title[] = $row;
            }
            if ( ! is_string( $desc ) || '' === trim( $desc ) ) {
                $missing_desc[] = $row;
            }
        }

        if ( ! empty( $missing_title ) ) {
            $issues['warning'][] = array(
                'type'    => 'users_missing_seo_title',
                /* translators: %d is the number of authors missing an SEO title */
                'title'   => sprintf( _n( '%d author archive missing SEO title', '%d author archives missing SEO title', count( $missing_title ), 'statute-seo' ), count( $missing_title ) ),
                'message' => __( 'Author archive pages without an SEO title fall back to a generic template. Set one per author to improve search appearance.', 'statute-seo' ),
                'posts'   => $missing_title,
            );
        }
        if ( ! empty( $missing_desc ) ) {
            $issues['warning'][] = array(
                'type'    => 'users_missing_meta_description',
                /* translators: %d is the number of authors missing a meta description */
                'title'   => sprintf( _n( '%d author archive missing meta description', '%d author archives missing meta description', count( $missing_desc ), 'statute-seo' ), count( $missing_desc ) ),
                'message' => __( 'Add a meta description for each author so their archive page surfaces a useful snippet in search results.', 'statute-seo' ),
                'posts'   => $missing_desc,
            );
        }
    }

    /**
     * Add issues for taxonomy terms missing SEO meta.
     *
     * Walks every term in every public taxonomy (categories, tags, custom
     * taxonomies) and reports terms missing SEO title or meta description.
     * Empty taxonomies and terms with zero posts attached are skipped — they
     * usually aren't indexed anyway.
     *
     * @since 1.0.0
     *
     * @param array{critical: array, warning: array, info: array} $issues Issue bucket (mutated).
     *
     * @return void
     */
    private function add_term_issues( array &$issues ): void {
        $taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
        if ( empty( $taxonomies ) ) {
            return;
        }

        $terms = get_terms(
            array(
                'taxonomy'   => array_values( $taxonomies ),
                'hide_empty' => true,
                'number'     => 500,
            )
        );

        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return;
        }

        $missing_title = array();
        $missing_desc  = array();

        foreach ( $terms as $term ) {
            $tid   = (int) $term->term_id;
            $title = get_term_meta( $tid, '_statute_seo_title', true );
            $desc  = get_term_meta( $tid, '_statute_seo_meta_description', true );
            $link  = get_edit_term_link( $tid, $term->taxonomy );

            $row = array(
                'id'    => $tid,
                'title' => $term->name . ' (' . $term->taxonomy . ')',
                'edit'  => is_string( $link ) ? $link : '',
            );

            if ( ! is_string( $title ) || '' === trim( $title ) ) {
                $missing_title[] = $row;
            }
            if ( ! is_string( $desc ) || '' === trim( $desc ) ) {
                $missing_desc[] = $row;
            }
        }

        if ( ! empty( $missing_title ) ) {
            $issues['warning'][] = array(
                'type'    => 'terms_missing_seo_title',
                /* translators: %d is the number of terms missing an SEO title */
                'title'   => sprintf( _n( '%d taxonomy term missing SEO title', '%d taxonomy terms missing SEO title', count( $missing_title ), 'statute-seo' ), count( $missing_title ) ),
                'message' => __( 'Term archive pages (categories, tags, custom taxonomies) without an SEO title fall back to a generic template.', 'statute-seo' ),
                'posts'   => $missing_title,
            );
        }
        if ( ! empty( $missing_desc ) ) {
            $issues['warning'][] = array(
                'type'    => 'terms_missing_meta_description',
                /* translators: %d is the number of terms missing a meta description */
                'title'   => sprintf( _n( '%d taxonomy term missing meta description', '%d taxonomy terms missing meta description', count( $missing_desc ), 'statute-seo' ), count( $missing_desc ) ),
                'message' => __( 'Add a meta description for each term so the archive page surfaces a useful snippet in search results.', 'statute-seo' ),
                'posts'   => $missing_desc,
            );
        }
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
            if ( 'critical' === $severity ) {
                $critical_count = $count;
            } elseif ( 'warning' === $severity ) {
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
     * The completion time is stored as an ISO 8601 UTC time with its offset.
     *
     * @since 1.0.0
     *
     * @param array $status Current status array.
     *
     * @return void
     */
    private function finalize_audit( $status ): void {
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
            $score             = (int) get_post_meta( $post_id, '_statute_seo_score', true );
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
            'completed_at'   => gmdate( 'c' ),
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
     * Schedule the next batch via the JobDispatcher.
     *
     * @since 1.0.0
     *
     * @param int $offset Offset for this batch.
     *
     * @return void
     */
    private function schedule_batch( $offset ): void {
        // The chain enqueues exactly one next batch at the end of each step;
        // args (offset, batch_size) are unique per step, so dedup never
        // matches — skip it to save one SELECT per ~20 audited posts.
        JobDispatcher::async_unchecked( new SiteAuditBatchJob( (int) $offset, self::BATCH_SIZE ) );
    }
}
