<?php
/**
 * AI run history filter.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * The filters of a History tab search, and the SQL condition they make.
 *
 * Built from the request by {@see self::from_params()}, which applies the
 * scope: a user who may not see everyone's history is always limited to
 * their own runs, whatever user the request names. Every condition leads
 * with a column the AI runs table indexes (user, post or date), so a page
 * is read through an index; the text search only narrows those rows.
 *
 * @since 1.0.0
 */
final class HistoryFilter {

    /**
     * Longest search text kept, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const SEARCH_MAX = 100;

    /**
     * User whose runs to list, or 0 for every user.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public int $user_id = 0;

    /**
     * Post the runs were written for, or 0 for any post.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public int $post_id = 0;

    /**
     * Kind of run (one of {@see RunKinds::ALL}), or an empty string for any.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $kind = '';

    /**
     * Tool slug, or an empty string for any.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $tool = '';

    /**
     * Earliest run time, `Y-m-d H:i:s` in UTC, or an empty string.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $from = '';

    /**
     * Run time the runs are older than, `Y-m-d H:i:s` in UTC, or an empty string.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $before = '';

    /**
     * Text the output or the tool contains, or an empty string.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $search = '';

    /**
     * A filter from request parameters, scoped to what the user may see.
     *
     * Dates are days in the site's time zone (`Y-m-d`); the end date is
     * included.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params  Request parameters: user_id, post_id, kind, tool, from, to, search.
     * @param int                  $user_id Current user.
     * @param bool                 $see_all Whether the current user may see every user's runs.
     *
     * @return self Filter.
     */
    public static function from_params( array $params, int $user_id, bool $see_all ): self {
        $filter          = new self();
        $filter->user_id = $see_all ? self::id( $params['user_id'] ?? 0 ) : $user_id;
        $filter->post_id = self::id( $params['post_id'] ?? 0 );
        $filter->kind    = isset( $params['kind'] ) && in_array( $params['kind'], RunKinds::ALL, true ) ? $params['kind'] : '';
        $filter->tool    = isset( $params['tool'] ) && is_string( $params['tool'] ) ? strtolower( substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $params['tool'] ), 0, 64 ) ) : '';
        $filter->from    = self::day_start( $params['from'] ?? '', 0 );
        $filter->before  = self::day_start( $params['to'] ?? '', 1 );
        $filter->search  = isset( $params['search'] ) && is_string( $params['search'] ) ? mb_substr( trim( sanitize_text_field( $params['search'] ) ), 0, self::SEARCH_MAX ) : '';

        return $filter;
    }

    /**
     * The SQL condition and its placeholder values.
     *
     * @since 1.0.0
     *
     * @return array{0: string, 1: array<int, int|string>} `WHERE` clause (or an empty string) and the values for `$wpdb->prepare()`.
     */
    public function where(): array {
        global $wpdb;

        $clauses = array();
        $args    = array();
        if ( $this->user_id > 0 ) {
            $clauses[] = 'user_id = %d';
            $args[]    = $this->user_id;
        }
        if ( $this->post_id > 0 ) {
            $clauses[] = 'post_id = %d';
            $args[]    = $this->post_id;
        }
        if ( '' !== $this->from ) {
            $clauses[] = 'created_at >= %s';
            $args[]    = $this->from;
        }
        if ( '' !== $this->before ) {
            $clauses[] = 'created_at < %s';
            $args[]    = $this->before;
        }
        if ( '' !== $this->kind ) {
            $clauses[] = 'kind = %s';
            $args[]    = $this->kind;
        }
        if ( '' !== $this->tool ) {
            $clauses[] = 'tool = %s';
            $args[]    = $this->tool;
        }
        if ( '' !== $this->search ) {
            $like      = '%' . $wpdb->esc_like( $this->search ) . '%';
            $clauses[] = '(output LIKE %s OR tool LIKE %s)';
            $args[]    = $like;
            $args[]    = $like;
        }

        return array( array() === $clauses ? '' : 'WHERE ' . implode( ' AND ', $clauses ), $args );
    }

    /**
     * A positive ID from a request value.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     *
     * @return int ID, or 0.
     */
    private static function id( $value ): int {
        return is_numeric( $value ) ? max( 0, (int) $value ) : 0;
    }

    /**
     * The start of a day in the site's time zone, as UTC.
     *
     * @since 1.0.0
     *
     * @param mixed $day      Raw `Y-m-d` day.
     * @param int   $add_days Days to add, 1 for the start of the next day.
     *
     * @return string `Y-m-d H:i:s` in UTC, or an empty string when the day is not valid.
     */
    private static function day_start( $day, int $add_days ): string {
        if ( ! is_string( $day ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $day, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
            return '';
        }

        $start = date_create_immutable( $day . ' 00:00:00', wp_timezone() );
        if ( false === $start ) {
            return '';
        }

        return $start->modify( '+' . $add_days . ' day' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
    }
}
