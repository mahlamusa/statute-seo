<?php
/**
 * Starts the site audit and reports its runs.
 *
 * @package StatuteSeo\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Starts a site audit, reports the state of one run and shapes the stored
 * results into a page an AI agent can read.
 *
 * {@see SiteAuditEngine} keeps one status and one result, so a run is known
 * by the time it started, which both carry. Used by the site audit
 * abilities: the start ability, the results ability and the status of the
 * job the start ability returns, which ends with the same page the results
 * ability returns by default.
 *
 * @since 1.0.0
 */
class SiteAuditRuns {

    /**
     * Severities of the site issues, most severe first.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const SEVERITIES = array( 'critical', 'warning', 'info' );

    /**
     * Affected items per issue on a page when none is asked for.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 20;

    /**
     * Site audit engine.
     *
     * @since 1.0.0
     *
     * @var SiteAuditEngine
     */
    private SiteAuditEngine $engine;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param SiteAuditEngine $engine Site audit engine.
     */
    public function __construct( SiteAuditEngine $engine ) {
        $this->engine = $engine;
    }

    /**
     * Whether a site audit can start or is already running.
     *
     * Changes nothing, so a guard can refuse a site with nothing to audit
     * before the run.
     *
     * @since 1.0.0
     *
     * @return bool False when no audit is running and there is no published post to audit.
     */
    public function can_start(): bool {
        return 'running' === $this->engine->get_status()['state'] || $this->engine->count_posts_to_audit() > 0;
    }

    /**
     * Start a site audit, or find the one already running.
     *
     * Only queues the work: the batches run in the background.
     *
     * @since 1.0.0
     *
     * @return array{started_at: string, already_running: bool}|null The run's start time and whether it was already running, or null when there is no published post to audit.
     */
    public function start(): ?array {
        $already_running = 'running' === $this->engine->get_status()['state'];
        if ( ! $already_running && ! $this->engine->start_audit()['success'] ) {
            // Another request may have started one in between.
            $already_running = 'running' === $this->engine->get_status()['state'];
            if ( ! $already_running ) {
                return null;
            }
        }

        return array(
            'started_at'      => (string) $this->engine->get_status()['started_at'],
            'already_running' => $already_running,
        );
    }

    /**
     * The state of the run that started at a time.
     *
     * A run that is no longer the current one and whose results were
     * replaced, or that was cancelled, reports `cancelled`.
     *
     * @since 1.0.0
     *
     * @param string $started_at Start time of the run.
     *
     * @return array{status: string, progress?: array{done: int, total: int}, result?: array<string, mixed>} Job status, as the job registry expects it.
     */
    public function run_status( string $started_at ): array {
        $status = $this->engine->get_status();
        if ( $started_at === $status['started_at'] && 'running' === $status['state'] ) {
            return array(
                'status'   => 0 === (int) $status['completed'] ? 'queued' : 'running',
                'progress' => array(
                    'done'  => (int) $status['completed'],
                    'total' => (int) $status['total'],
                ),
            );
        }

        $results = $this->engine->get_results();
        if ( isset( $results['started_at'] ) && $results['started_at'] === $started_at ) {
            return array(
                'status'   => 'complete',
                'progress' => array(
                    'done'  => (int) ( $results['total_posts'] ?? 0 ),
                    'total' => (int) ( $results['total_posts'] ?? 0 ),
                ),
                'result'   => $this->report( '', 1, self::PER_PAGE ),
            );
        }

        return array( 'status' => 'cancelled' );
    }

    /**
     * The latest results, one page of affected items per issue.
     *
     * @since 1.0.0
     *
     * @param string $severity Only issues of this severity, or an empty string for all.
     * @param int    $page     Page of the affected items of each issue, from 1.
     * @param int    $per_page Affected items per issue on a page.
     *
     * @return array<string, mixed> The report, see the get-site-audit output schema.
     */
    public function report( string $severity, int $page, int $per_page ): array {
        $results = $this->engine->get_results();
        $status  = $this->engine->get_status();
        $page    = max( 1, $page );

        $counts = array_fill_keys( self::SEVERITIES, 0 );
        $issues = array();
        foreach ( self::SEVERITIES as $level ) {
            $found            = isset( $results['issues'][ $level ] ) && is_array( $results['issues'][ $level ] ) ? $results['issues'][ $level ] : array();
            $counts[ $level ] = count( $found );
            if ( '' !== $severity && $severity !== $level ) {
                continue;
            }
            foreach ( $found as $issue ) {
                $issues[] = $this->issue( $level, (array) $issue, $page, $per_page );
            }
        }

        $distribution = isset( $results['distribution'] ) && is_array( $results['distribution'] ) ? $results['distribution'] : array();

        return array(
            'state'          => (string) $status['state'],
            'health_score'   => isset( $results['health_score'] ) ? (int) $results['health_score'] : null,
            'avg_post_score' => isset( $results['avg_post_score'] ) ? (int) $results['avg_post_score'] : null,
            'total_posts'    => (int) ( $results['total_posts'] ?? 0 ),
            'distribution'   => array(
                'good' => (int) ( $distribution['good'] ?? 0 ),
                'ok'   => (int) ( $distribution['ok'] ?? 0 ),
                'poor' => (int) ( $distribution['poor'] ?? 0 ),
            ),
            'started_at'     => isset( $results['started_at'] ) ? (string) $results['started_at'] : null,
            'completed_at'   => isset( $results['completed_at'] ) ? (string) $results['completed_at'] : null,
            'counts'         => $counts,
            'page'           => $page,
            'per_page'       => $per_page,
            'issues'         => $issues,
        );
    }

    /**
     * One issue with a page of its affected items.
     *
     * @since 1.0.0
     *
     * @param string               $severity Severity.
     * @param array<string, mixed> $issue    Issue as the engine stores it.
     * @param int                  $page     Page, from 1.
     * @param int                  $per_page Items per page.
     *
     * @return array<string, mixed> Issue.
     */
    private function issue( string $severity, array $issue, int $page, int $per_page ): array {
        $type  = (string) ( $issue['type'] ?? '' );
        $items = isset( $issue['posts'] ) && is_array( $issue['posts'] ) ? array_values( $issue['posts'] ) : array();

        $object = 'post';
        if ( 0 === strpos( $type, 'users_' ) ) {
            $object = 'user';
        } elseif ( 0 === strpos( $type, 'terms_' ) ) {
            $object = 'term';
        } elseif ( empty( $items ) ) {
            $object = 'site';
        }

        return array(
            'severity'    => $severity,
            'type'        => $type,
            'title'       => (string) ( $issue['title'] ?? '' ),
            'message'     => (string) ( $issue['message'] ?? '' ),
            'object_type' => $object,
            'total_items' => count( $items ),
            'items'       => array_map(
                static function ( $item ): array {
                    $item = (array) $item;

                    return array(
                        'id'     => (int) ( $item['id'] ?? 0 ),
                        'title'  => (string) ( $item['title'] ?? '' ),
                        'detail' => (string) ( $item['detail'] ?? '' ),
                    );
                },
                array_slice( $items, ( $page - 1 ) * $per_page, $per_page )
            ),
        );
    }
}
