<?php
/**
 * EmailRenderer — shared header / footer chrome for all Statute SEO emails.
 *
 * @package StatuteSeo\Email
 * @since   1.0.0
 */

namespace StatuteSeo\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Composes the standard Statute SEO transactional-email chrome.
 *
 * Callers obtain the opening HTML via {@see get_header()}, render their
 * per-email body in between, then close the document with {@see get_footer()}.
 * The shared chrome stays in one place so future transactional emails
 * (alerts, weekly digests, broken-link reports) and external add-ons inherit
 * the same brand and footer controls without shipping their own template
 * files.
 *
 * Extension points (action / filter hooks):
 *
 *  - `statute_seo_email_styles`             (action) — extra CSS inside <style>.
 *                                            No args.
 *  - `statute_seo_email_header`             (action) — runs after the brand row, before body.
 *                                            Args: ($email_title, $heading, $subheading).
 *  - `statute_seo_email_footer`             (action) — runs before the footer row.
 *                                            Args: ($site_name, $site_url, $unsubscribe_url).
 *  - `statute_seo_email_footer_text`        (filter) — string filter for the footer line.
 *                                            Args: ($footer_text, $site_name, $site_url).
 *  - `statute_seo_email_report_before_body` (action) — runs at top of report body.
 *                                            Args: ($report, $settings).
 *  - `statute_seo_email_report_after_body`  (action) — runs at bottom of report body.
 *                                            Args: ($report, $settings).
 *  - `statute_seo_email_report_subject`     (filter) — overrides the email subject (fires in EmailReportJob::dispatch_email).
 *                                            Args: ($subject, $report, $settings).
 *
 * @since 1.0.0
 */
class EmailRenderer {

    /**
     * Render the shared email header (opening HTML through brand row).
     *
     * @since 1.0.0
     *
     * @param string $email_title <title> tag and screen-reader preheader text.
     * @param string $heading     Large heading printed in the brand row.
     * @param string $subheading  Optional smaller line under the heading.
     *
     * @return string HTML fragment that opens the document.
     */
    public static function get_header( string $email_title, string $heading, string $subheading = '' ): string {
        // Re-bind to a local array so static analysers see the parameters
        // used — the actual reads happen inside the included template via
        // PHP's variable-scope inheritance on include(), which PHPCS cannot
        // follow.
        $template_scope = array(
            'email_title' => $email_title,
            'heading'     => $heading,
            'subheading'  => $subheading,
        );
        unset( $template_scope );

        ob_start();
        include __DIR__ . '/templates/email-header.php';
        return (string) ob_get_clean();
    }

    /**
     * Render the shared email footer (footer row + closing HTML).
     *
     * @since 1.0.0
     *
     * @param string $site_name       Display name of the site.
     * @param string $site_url        Canonical site URL.
     * @param string $unsubscribe_url Per-recipient unsubscribe URL ('' to hide).
     * @param string $footer_text     Optional pre-rendered footer line.
     *
     * @return string HTML fragment that closes the document.
     */
    public static function get_footer( string $site_name, string $site_url, string $unsubscribe_url = '', string $footer_text = '' ): string {
        $footer_text = (string) apply_filters( 'statute_seo_email_footer_text', $footer_text, $site_name, $site_url );

        // See get_header().
        $template_scope = array(
            'site_name'       => $site_name,
            'site_url'        => $site_url,
            'unsubscribe_url' => $unsubscribe_url,
            'footer_text'     => $footer_text,
        );
        unset( $template_scope );

        ob_start();
        include __DIR__ . '/templates/email-footer.php';
        return (string) ob_get_clean();
    }

    /**
     * Render the email-report body partial in isolation.
     *
     * Body-only output; concatenate with {@see get_header()} and
     * {@see get_footer()} to produce a complete email document.
     *
     * @since 1.0.0
     *
     * @param array  $report        Metric payload (see EmailReportJob::collect_metrics()).
     * @param array  $settings      email_reports settings group.
     * @param string $dashboard_url URL for the "View Full Dashboard" CTA.
     *
     * @return string HTML fragment.
     */
    public static function get_report_body( array $report, array $settings, string $dashboard_url ): string {
        // See get_header().
        $template_scope = array(
            'report'        => $report,
            'settings'      => $settings,
            'dashboard_url' => $dashboard_url,
        );
        unset( $template_scope );

        ob_start();
        include __DIR__ . '/templates/weekly-report-body.php';
        return (string) ob_get_clean();
    }
}
