<?php
/**
 * ReportTemplate — composes the periodic SEO summary email body.
 *
 * @package StatuteSeo\Email
 * @since   1.0.0
 */

namespace StatuteSeo\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless composer that stitches the shared {@see EmailRenderer} chrome
 * around the report-specific body partial.
 *
 * @since 1.0.0
 */
class ReportTemplate {

    /**
     * Render the full report email body for a single recipient.
     *
     * @since 1.0.0
     *
     * @param array  $report          Metric payload (see EmailReportJob::collect_metrics()).
     * @param array  $settings        email_reports settings group (controls include_* toggles).
     * @param string $unsubscribe_url Per-recipient unsubscribe URL.
     *
     * @return string Fully rendered HTML email body.
     */
    public static function render( array $report, array $settings, string $unsubscribe_url ): string {
        $site_name     = (string) get_bloginfo( 'name' );
        $site_url      = (string) home_url( '/' );
        $dashboard_url = (string) admin_url( 'admin.php?page=statute-seo' );

        $frequency     = isset( $report['frequency'] ) ? (string) $report['frequency'] : 'weekly';
        $report_date   = isset( $report['generated_at'] ) ? (string) $report['generated_at'] : '';
        $cadence_label = 'monthly' === $frequency
            ? __( 'Monthly Report', 'statute-seo' )
            : __( 'Weekly Report', 'statute-seo' );

        $host       = wp_parse_url( $site_url, PHP_URL_HOST );
        $host_label = is_string( $host ) && '' !== $host ? $host : $site_name;
        $subheading = '' !== $report_date ? $host_label . ' · ' . $report_date : $host_label;

        $email_title = sprintf( '%s — %s', $site_name, $cadence_label );

        $footer_text = sprintf(
            /* translators: %s: site domain. */
            __( 'You are receiving this email because you subscribed to Statute SEO reports for %s.', 'statute-seo' ),
            $host_label
        );

        return EmailRenderer::get_header( $email_title, $cadence_label, $subheading )
            . EmailRenderer::get_report_body( $report, $settings, $dashboard_url )
            . EmailRenderer::get_footer( $site_name, $site_url, $unsubscribe_url, $footer_text );
    }
}
