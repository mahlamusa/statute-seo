<?php
/**
 * Leaves excluded IDs out of query results in PHP.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Drops excluded posts or terms from query results after the query runs.
 *
 * Queries fetch a wider window that cannot miss any wanted row, then
 * {@see ExcludedIds::page()} removes the excluded IDs and cuts the requested
 * page. This keeps NOT IN clauses out of the SQL while returning the same
 * rows, in the same order, as a query that excluded the IDs itself.
 *
 * Used by the XML sitemap, the sitemap index, llms.txt and the internal link
 * candidate list.
 *
 * @since 1.0.0
 */
final class ExcludedIds {

    /**
     * Offset and limit to query so the page survives removing the excluded IDs.
     *
     * Without excluded IDs the page is queried directly. With them, the query
     * starts at the first row and reads enough rows to fill the page even if
     * every excluded ID ranks before or inside it. A per page value below 1
     * means no cap.
     *
     * @since 1.0.0
     *
     * @param int   $page        Page number, 1-based.
     * @param int   $per_page    Rows per page; below 1 means all rows.
     * @param int[] $exclude_ids IDs to leave out.
     *
     * @return array{offset: int, limit: int} Query offset and row limit (-1 for all rows).
     */
    public static function window( int $page, int $per_page, array $exclude_ids ): array {
        if ( $per_page < 1 ) {
            return array(
                'offset' => 0,
                'limit'  => -1,
            );
        }

        $page = max( 1, $page );
        if ( empty( $exclude_ids ) ) {
            return array(
                'offset' => ( $page - 1 ) * $per_page,
                'limit'  => $per_page,
            );
        }

        return array(
            'offset' => 0,
            'limit'  => $page * $per_page + count( $exclude_ids ),
        );
    }

    /**
     * Remove the excluded IDs from rows fetched with {@see ExcludedIds::window()} and cut the page.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $rows        Rows: IDs, posts or terms, in query order.
     * @param int[]             $exclude_ids IDs to leave out.
     * @param int               $page        Page number, 1-based.
     * @param int               $per_page    Rows per page; below 1 means all rows.
     *
     * @return array<int, mixed> The rows of the page, without excluded IDs.
     */
    public static function page( array $rows, array $exclude_ids, int $page, int $per_page ): array {
        if ( empty( $exclude_ids ) ) {
            return array_values( $rows );
        }

        $rows = self::remove( $rows, $exclude_ids );
        if ( $per_page < 1 ) {
            return $rows;
        }

        return array_slice( $rows, ( max( 1, $page ) - 1 ) * $per_page, $per_page );
    }

    /**
     * Remove the excluded IDs from rows.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $rows        Rows: IDs, posts (ID property) or terms (term_id property).
     * @param int[]             $exclude_ids IDs to leave out.
     *
     * @return array<int, mixed> The remaining rows, reindexed, in their original order.
     */
    public static function remove( array $rows, array $exclude_ids ): array {
        $excluded = array_flip( array_map( 'intval', $exclude_ids ) );

        return array_values(
            array_filter(
                $rows,
                static function ( $row ) use ( $excluded ): bool {
                    return ! isset( $excluded[ self::id_of( $row ) ] );
                }
            )
        );
    }

    /**
     * The ID of a row.
     *
     * @since 1.0.0
     *
     * @param mixed $row An ID, a post object or a term object.
     *
     * @return int The ID, or 0 when the row has none.
     */
    private static function id_of( $row ): int {
        if ( is_object( $row ) ) {
            return (int) ( $row->ID ?? $row->term_id ?? 0 );
        }

        return (int) $row;
    }
}
