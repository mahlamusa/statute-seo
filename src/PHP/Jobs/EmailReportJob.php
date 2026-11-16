<?php
/**
 * EmailReportJob — recurring SEO summary email delivery.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Database;
use StatuteSeo\Email\ReportTemplate;
use StatuteSeo\Email\UnsubscribeHandler;
use StatuteSeo\Settings;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\Logger;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring background job that builds and dispatches the periodic SEO email report.
 *
 * Triggered by Action Scheduler on the cadence configured under the
 * 'email_reports' settings group (weekly or monthly). Collects metrics from
 * existing data sources (site audit option, 404 logs table, post-meta SEO
 * scores), renders an HTML body per recipient via {@see ReportTemplate}, and
 * dispatches each via wp_mail(). Failed sends schedule a one-shot retry via
 * {@see EmailReportRetryJob}.
 *
 * @since 1.0.0
 */
class EmailReportJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Option storing the unix timestamp of the last successful send.
     *
     * @since 1.0.0
     */
    public const LAST_SENT_OPTION = 'statute_seo_last_email_report_sent';

    /**
     * Option storing the audit score at the last send (used for trend delta).
     *
     * @since 1.0.0
     */
    public const LAST_SCORE_OPTION = 'statute_seo_last_email_report_score';

    /**
     * Number of top pages to include in the report.
     *
     * @since 1.0.0
     */
    private const TOP_PAGES_LIMIT = 5;

    /**
     * Number of top issues to include in the report.
     *
     * @since 1.0.0
     */
    private const TOP_ISSUES_LIMIT = 5;

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_email_report';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return JobDispatcher::GROUP_EMAIL_REPORTS;
    }

    /**
     * Cadence between runs, derived from the current settings.
     *
     * Read live (not cached) so a frequency change picks up on the next
     * reschedule via Plugin::on_settings_update().
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_interval_seconds(): int {
        $group     = Settings::get_group( 'email_reports' );
        $frequency = isset( $group['frequency'] ) ? (string) $group['frequency'] : 'weekly';
        return 'monthly' === $frequency ? 30 * DAY_IN_SECONDS : WEEK_IN_SECONDS;
    }

    /**
     * Delay before the first run. Plugin::on_settings_update() computes the
     * exact first-fire timestamp; the dispatcher does not call recurring() so
     * this default is unused on the production path.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return 0;
    }

    /**
     * Build and send the report to every configured recipient.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Unused. Required by JobInterface signature.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        $settings = Settings::get_group( 'email_reports' );
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $recipients = isset( $settings['recipients'] ) && is_array( $settings['recipients'] )
            ? array_values( array_filter( $settings['recipients'], 'is_email' ) )
            : array();
        if ( empty( $recipients ) ) {
            return;
        }

        $report = $this->collect_metrics( $settings );

        $sent_any = false;
        foreach ( $recipients as $email ) {
            if ( $this->send_to( $email, $report, $settings ) ) {
                $sent_any = true;
            }
        }

        if ( $sent_any ) {
            update_option( self::LAST_SENT_OPTION, time(), false );
            if ( isset( $report['audit_score'] ) && null !== $report['audit_score'] ) {
                update_option( self::LAST_SCORE_OPTION, (int) $report['audit_score'], false );
            }
        }
    }

    /**
     * Send the report immediately to a single address (test-email endpoint).
     *
     * Does not consult the enabled flag, does not update the last-sent
     * options, and never triggers a retry — failures bubble up to the caller
     * so the REST handler can surface a useful message.
     *
     * @since 1.0.0
     *
     * @param string $email Recipient address.
     *
     * @return bool True if wp_mail() reported success.
     */
    public function send_now( string $email ): bool {
        $email = sanitize_email( $email );
        if ( '' === $email || ! is_email( $email ) ) {
            return false;
        }
        $settings = Settings::get_group( 'email_reports' );
        $report   = $this->collect_metrics( $settings );
        return $this->dispatch_email( $email, $report, $settings );
    }

    /**
     * Send to one recipient with retry scheduling on failure.
     *
     * @since 1.0.0
     *
     * @param string $email    Recipient address.
     * @param array  $report   Metrics payload.
     * @param array  $settings email_reports settings group.
     *
     * @return bool True on successful wp_mail().
     */
    private function send_to( string $email, array $report, array $settings ): bool {
        $ok = $this->dispatch_email( $email, $report, $settings );
        if ( ! $ok ) {
            Logger::log( 'email_report', 'error', array( 'recipient' => $email ) );
            JobDispatcher::single( new EmailReportRetryJob( $email ), HOUR_IN_SECONDS );
            return false;
        }
        Logger::log( 'email_report', 'success', array( 'recipient' => $email ) );
        return true;
    }

    /**
     * Build the email body and hand it to wp_mail().
     *
     * @since 1.0.0
     *
     * @param string $email    Recipient address.
     * @param array  $report   Metrics payload.
     * @param array  $settings email_reports settings group.
     *
     * @return bool wp_mail() result.
     */
    private function dispatch_email( string $email, array $report, array $settings ): bool {
        $site_name = (string) get_bloginfo( 'name' );
        $cadence   = 'monthly' === ( $report['frequency'] ?? 'weekly' )
            ? __( 'Monthly Report', 'statute-seo' )
            : __( 'Weekly Report', 'statute-seo' );

        $html = ReportTemplate::render(
            $report,
            $settings,
            UnsubscribeHandler::build_url( $email )
        );

        $subject = (string) apply_filters(
            'statute_seo_email_report_subject',
            sprintf(
                /* translators: 1: site name. 2: report cadence label. */
                __( '%1$s — Statute SEO %2$s', 'statute-seo' ),
                $site_name,
                $cadence
            ),
            $report,
            $settings
        );

        return (bool) wp_mail(
            $email,
            $subject,
            $html,
            array( 'Content-Type: text/html; charset=UTF-8' )
        );
    }

    /**
     * Build the metrics payload consumed by the email template.
     *
     * @since 1.0.0
     *
     * @param array $settings email_reports settings group.
     *
     * @return array{audit_score: int|null, audit_score_diff: int, issues_count: int, error_404_count: int, top_pages: array<int, array{title:string,url:string,score:int}>, issues: array<int, array{label:string,severity:string,count:int}>, frequency: string, generated_at: string}
     */
    private function collect_metrics( array $settings ): array {
        $audit_results = $this->get_audit_results();
        $audit_score   = $this->extract_audit_score( $audit_results );
        $last_score    = (int) get_option( self::LAST_SCORE_OPTION, 0 );
        $diff          = ( null === $audit_score || 0 === $last_score ) ? 0 : ( $audit_score - $last_score );
        $last_sent     = (int) get_option( self::LAST_SENT_OPTION, 0 );

        return array(
            'audit_score'      => $audit_score,
            'audit_score_diff' => $diff,
            'issues_count'     => $this->count_issues( $audit_results ),
            'error_404_count'  => empty( $settings['include_404_count'] ) ? 0 : Database::count_404s_since( $last_sent ),
            'top_pages'        => empty( $settings['include_top_pages'] ) ? array() : $this->get_top_pages( self::TOP_PAGES_LIMIT ),
            'issues'           => $this->get_top_issues( $audit_results, self::TOP_ISSUES_LIMIT ),
            'frequency'        => isset( $settings['frequency'] ) ? (string) $settings['frequency'] : 'weekly',
            'generated_at'     => date_i18n( (string) get_option( 'date_format', 'F j, Y' ) ),
        );
    }

    /**
     * Read the latest site-audit result option.
     *
     * @since 1.0.0
     *
     * @return array
     */
    private function get_audit_results(): array {
        $results = get_option( 'statute_seo_site_audit_results', array() );
        return is_array( $results ) ? $results : array();
    }

    /**
     * Extract the dashboard-equivalent average SEO score.
     *
     * The audit-results option stores two distinct scores: `health_score`
     * (penalty-based, drops fast with issues) and `avg_post_score` (mean of
     * individual `_statute_seo_score` post-meta values). The dashboard's
     * AUTHORITY ring surfaces the *average* score, so the email mirrors that
     * choice to avoid the confusing "dashboard says 55, email says 0" gap.
     *
     * @since 1.0.0
     *
     * @param array $audit_results Output of get_audit_results().
     *
     * @return int|null Score or null when no audit has run.
     */
    private function extract_audit_score( array $audit_results ) {
        if ( ! isset( $audit_results['avg_post_score'] ) ) {
            return null;
        }
        return (int) $audit_results['avg_post_score'];
    }

    /**
     * Count audit findings across severity buckets.
     *
     * @since 1.0.0
     *
     * @param array $audit_results Output of get_audit_results().
     *
     * @return int
     */
    private function count_issues( array $audit_results ): int {
        $issues = isset( $audit_results['issues'] ) && is_array( $audit_results['issues'] ) ? $audit_results['issues'] : array();
        $total  = 0;
        foreach ( array( 'critical', 'warning', 'info' ) as $bucket ) {
            if ( isset( $issues[ $bucket ] ) && is_array( $issues[ $bucket ] ) ) {
                $total += count( $issues[ $bucket ] );
            }
        }
        return $total;
    }

    /**
     * Query the top N posts by stored SEO score.
     *
     * Looks at every tracked post type, so landing pages and other tracked
     * types appear next to posts and pages.
     *
     * @since 1.0.0
     *
     * @param int $limit Maximum rows to return.
     *
     * @return array<int, array{title:string,url:string,score:int}>
     */
    private function get_top_pages( int $limit ): array {
        $query = new WP_Query(
            array(
                'post_type'      => TrackedPostTypes::get(),
                'post_status'    => 'publish',
                'posts_per_page' => max( 1, $limit ),
                'orderby'        => 'meta_value_num',
                'order'          => 'DESC',
                'no_found_rows'  => true,
                'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to order + filter on _statute_seo_score.
                    array(
                        'key'     => '_statute_seo_score',
                        'value'   => 0,
                        'compare' => '>',
                        'type'    => 'NUMERIC',
                    ),
                ),
            )
        );

        $rows = array();
        foreach ( $query->posts as $post ) {
            $score  = (int) get_post_meta( $post->ID, '_statute_seo_score', true );
            $rows[] = array(
                'title' => (string) get_the_title( $post ),
                'url'   => (string) get_permalink( $post ),
                'score' => $score,
            );
        }
        return $rows;
    }

    /**
     * Flatten audit issues into a single ordered list capped at $limit entries.
     *
     * Order: critical first, then warning, then info — matching the visual
     * priority used in the template.
     *
     * @since 1.0.0
     *
     * @param array $audit_results Output of get_audit_results().
     * @param int   $limit         Maximum entries returned.
     *
     * @return array<int, array{label:string,severity:string,count:int}>
     */
    private function get_top_issues( array $audit_results, int $limit ): array {
        $issues = isset( $audit_results['issues'] ) && is_array( $audit_results['issues'] ) ? $audit_results['issues'] : array();
        $flat   = array();
        foreach ( array( 'critical', 'warning', 'info' ) as $severity ) {
            if ( empty( $issues[ $severity ] ) || ! is_array( $issues[ $severity ] ) ) {
                continue;
            }
            foreach ( $issues[ $severity ] as $entry ) {
                $label = '';
                if ( is_array( $entry ) ) {
                    $label = isset( $entry['title'] ) ? (string) $entry['title'] : ( isset( $entry['message'] ) ? (string) $entry['message'] : '' );
                }
                if ( '' === $label ) {
                    continue;
                }
                $posts  = isset( $entry['posts'] ) && is_array( $entry['posts'] ) ? count( $entry['posts'] ) : 1;
                $flat[] = array(
                    'label'    => $label,
                    'severity' => $severity,
                    'count'    => $posts,
                );
                if ( count( $flat ) >= $limit ) {
                    return $flat;
                }
            }
        }
        return $flat;
    }
}
