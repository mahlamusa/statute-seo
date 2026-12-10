<?php
/**
 * Lists the broken links of the whole site.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Reads one page of the unresolved broken links, newest check first,
 * optionally for one post or one HTTP status, leaving out the links of
 * posts the current user may not read.
 *
 * Used by the broken links ability. The per-post list and the pages widget
 * of the Site Auditor read through {@see BrokenLinkService}.
 *
 * @since 1.0.0
 */
class BrokenLinkQuery {

    /**
     * One page of broken links.
     *
     * @since 1.0.0
     *
     * @param int      $post_id     Only links found in this post, or 0 for every post.
     * @param int|null $status_code Only links that answered this HTTP status, 0 for links that gave no answer (timeout, DNS or TLS error), or null for any.
     * @param int      $page        Page, from 1.
     * @param int      $per_page    Links per page.
     *
     * @return array{total: int, links: array<int, array{id: int, post_id: int, url: string, status_code: int|null, error_message: string|null, first_detected: string, last_checked: string}>} Matching links on all pages, and the links of this page.
     */
    public function page( int $post_id, ?int $status_code, int $page, int $per_page ): array {
        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return array(
                'total' => 0,
                'links' => array(),
            );
        }

        $where = array( 'is_resolved = 0' );
        $args  = array( $table );
        if ( 0 === $status_code ) {
            $where[] = 'status_code IS NULL';
        } elseif ( null !== $status_code ) {
            $where[] = 'status_code = %d';
            $args[]  = $status_code;
        }

        $post_ids = $this->readable_post_ids( $post_id, implode( ' AND ', $where ), $args );
        if ( empty( $post_ids ) ) {
            return array(
                'total' => 0,
                'links' => array(),
            );
        }
        $where[] = 'post_id IN (' . implode( ',', array_fill( 0, count( $post_ids ), '%d' ) ) . ')';
        $args    = array_merge( $args, $post_ids );
        $where   = implode( ' AND ', $where );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; $where holds only fixed clauses with placeholders, whose values are in $args.
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $args ) );

        $args[] = $per_page;
        $args[] = ( max( 1, $page ) - 1 ) * $per_page;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; $where holds only fixed clauses with placeholders, whose values are in $args.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, url, status_code, error_message, first_detected, last_checked FROM %i WHERE {$where} ORDER BY last_checked DESC, id DESC LIMIT %d OFFSET %d", $args ), ARRAY_A );

        return array(
            'total' => $total,
            'links' => array_map(
                static function ( array $row ): array {
                    return array(
                        'id'             => (int) $row['id'],
                        'post_id'        => (int) $row['post_id'],
                        'url'            => (string) $row['url'],
                        'status_code'    => null === $row['status_code'] ? null : (int) $row['status_code'],
                        'error_message'  => null === $row['error_message'] ? null : (string) $row['error_message'],
                        'first_detected' => (string) $row['first_detected'],
                        'last_checked'   => (string) $row['last_checked'],
                    );
                },
                $rows
            ),
        );
    }

    /**
     * The posts with matching links whose SEO data the current user may read.
     *
     * Links in drafts, private posts and other posts the user may not read
     * ({@see PostAccess::can_read()}) are left out before the links are
     * counted and paged, so the totals and pages only hold links the user
     * may see, and a post filter on such a post finds nothing, as if the
     * post had no broken links.
     *
     * @since 1.0.0
     *
     * @param int                    $post_id Only this post, or 0 for every post with matching links.
     * @param string                 $where   Fixed clauses with placeholders.
     * @param array<int, string|int> $args    The table, then the values of the placeholders in $where.
     *
     * @return int[] Post IDs.
     */
    private function readable_post_ids( int $post_id, string $where, array $args ): array {
        global $wpdb;

        if ( $post_id > 0 ) {
            $post_ids = array( $post_id );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; $where holds only fixed clauses with placeholders, whose values are in $args.
            $post_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM %i WHERE {$where}", $args ) ) );
        }
        _prime_post_caches( $post_ids, false, false );

        return array_values( array_filter( $post_ids, array( PostAccess::class, 'can_read' ) ) );
    }
}
