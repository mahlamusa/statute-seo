<?php
/**
 * Weekly / monthly SEO summary body. Slots between the shared email-header
 * and email-footer templates and renders the per-report content only.
 *
 * Visual language mirrors the Statute SEO dashboard's primary surfaces:
 *  - score number in JetBrains Mono (tabular-nums), 64px, semantic colour
 *    band — green (>=75) / gold (50-74) / red (<50),
 *  - inset panels at #ecebe5 (--surface-2) with #d8d4c8 border / 10px radius
 *    matching the dashboard's .stat-cell,
 *  - row cards on white #ffffff (.issue / list rows),
 *  - deep-navy CTA #002147 with gold #d4af37 text — the dashboard's
 *    .btn--accent signature treatment.
 *
 * Hooks `statute_seo_email_report_before_body` and `_after_body` let add-ons
 * inject extra report sections without forking this file.
 *
 * Variables provided by EmailRenderer::get_report_body():
 *
 * @var array  $report          Metric payload (see EmailReportJob::collect_metrics()).
 * @var array  $settings        email_reports settings group (include_* toggles).
 * @var string $dashboard_url   Admin dashboard URL for the CTA.
 *
 * @package StatuteSeo\Email
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$statute_seo_show_audit_score = ! empty( $settings['include_audit_score'] );
$statute_seo_show_404         = ! empty( $settings['include_404_count'] );
$statute_seo_show_top_pages   = ! empty( $settings['include_top_pages'] );

$statute_seo_audit_score  = isset( $report['audit_score'] ) ? $report['audit_score'] : null;
$statute_seo_score_diff   = isset( $report['audit_score_diff'] ) ? (int) $report['audit_score_diff'] : 0;
$statute_seo_issues_count = isset( $report['issues_count'] ) ? (int) $report['issues_count'] : 0;
$statute_seo_error_404    = isset( $report['error_404_count'] ) ? (int) $report['error_404_count'] : 0;
$statute_seo_top_pages    = isset( $report['top_pages'] ) && is_array( $report['top_pages'] ) ? $report['top_pages'] : array();
$statute_seo_top_issues   = isset( $report['issues'] ) && is_array( $report['issues'] ) ? $report['issues'] : array();

// Score colour bands match the dashboard ring component.
$statute_seo_score_color = '#2d6a4f';
if ( null !== $statute_seo_audit_score ) {
    if ( $statute_seo_audit_score < 50 ) {
        $statute_seo_score_color = '#8b1a1a';
    } elseif ( $statute_seo_audit_score < 75 ) {
        $statute_seo_score_color = '#d4af37';
    }
}
$statute_seo_score_pct = null !== $statute_seo_audit_score ? max( 0, min( 100, (int) $statute_seo_audit_score ) ) : 0;

$statute_seo_diff_label = '';
$statute_seo_diff_color = '#708090';
$statute_seo_diff_bg    = '#ecebe5';
if ( $statute_seo_score_diff > 0 ) {
    $statute_seo_diff_label = '▲ ' . $statute_seo_score_diff;
    $statute_seo_diff_color = '#2d6a4f';
    $statute_seo_diff_bg    = '#d4e3d6';
} elseif ( $statute_seo_score_diff < 0 ) {
    $statute_seo_diff_label = '▼ ' . abs( $statute_seo_score_diff );
    $statute_seo_diff_color = '#8b1a1a';
    $statute_seo_diff_bg    = '#f1d5cf';
}

$statute_seo_severity_palette = array(
    'critical' => array(
        'badge_bg' => '#f1d5cf',
        'badge_fg' => '#8b1a1a',
        'dot'      => '#8b1a1a',
        'label'    => __( 'Critical', 'statute-seo' ),
    ),
    'warning'  => array(
        'badge_bg' => '#f3e6b8',
        'badge_fg' => '#8a6a00',
        'dot'      => '#d4af37',
        'label'    => __( 'Warning', 'statute-seo' ),
    ),
    'info'     => array(
        'badge_bg' => '#d6dbe4',
        'badge_fg' => '#1a3a6e',
        'dot'      => '#1a3a6e',
        'label'    => __( 'Info', 'statute-seo' ),
    ),
);

// Reusable inline CSS fragments to keep the template scannable.
$statute_seo_mono_font  = "'JetBrains Mono','SF Mono',ui-monospace,Consolas,Menlo,monospace";
$statute_seo_serif_font = "'Playfair Display',Georgia,'Times New Roman',serif";

do_action( 'statute_seo_email_report_before_body', $report, $settings );
?>

<?php if ( $statute_seo_show_audit_score && null !== $statute_seo_audit_score ) : ?>
<!-- Authority Score panel — mirrors the dashboard hero ring + value pairing -->
<tr>
    <td class="hero-pad" style="padding:20px 36px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="panel-inset" style="background-color:#ecebe5;border:1px solid #d8d4c8;border-radius:10px;">
            <tr>
                <td style="padding:24px 26px 12px;">
                    <div class="muted" style="font-size:11px;letter-spacing:0.20em;text-transform:uppercase;color:#708090;font-weight:700;line-height:1;">
                        <?php esc_html_e( 'Authority Score', 'statute-seo' ); ?>
                    </div>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:12px;">
                        <tr>
                            <td style="vertical-align:baseline;">
                                <span class="score-num" style="font-family:<?php echo esc_attr( $statute_seo_mono_font ); ?>;font-size:64px;font-weight:600;color:<?php echo esc_attr( $statute_seo_score_color ); ?>;letter-spacing:-0.03em;line-height:1;font-variant-numeric:tabular-nums;">
                                    <?php echo esc_html( (string) (int) $statute_seo_audit_score ); ?>
                                </span>
                                <span class="muted" style="font-family:<?php echo esc_attr( $statute_seo_mono_font ); ?>;font-size:18px;color:#708090;font-weight:500;letter-spacing:-0.02em;">/100</span>
                            </td>
                            <td align="right" style="vertical-align:baseline;">
                                <?php if ( '' !== $statute_seo_diff_label ) : ?>
                                <span style="display:inline-block;font-family:<?php echo esc_attr( $statute_seo_mono_font ); ?>;font-size:12px;font-weight:600;padding:5px 11px;border-radius:9999px;background-color:<?php echo esc_attr( $statute_seo_diff_bg ); ?>;color:<?php echo esc_attr( $statute_seo_diff_color ); ?>;letter-spacing:0.01em;">
                                    <?php echo esc_html( $statute_seo_diff_label ); ?>
                                </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td style="padding:0 26px 22px;">
                    <div style="height:6px;background-color:#ffffff;border:1px solid #d8d4c8;border-radius:9999px;overflow:hidden;">
                        <div style="height:6px;width:<?php echo esc_attr( (string) $statute_seo_score_pct ); ?>%;background-color:<?php echo esc_attr( $statute_seo_score_color ); ?>;border-radius:9999px;"></div>
                    </div>
                </td>
            </tr>
        </table>
    </td>
</tr>
<?php endif; ?>

<!-- KPI tiles — mirror the dashboard's .stat-cell -->
<tr>
    <td class="section-pad" style="padding:8px 36px 8px;">
        <table role="presentation" class="stack" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td style="<?php echo $statute_seo_show_404 ? 'width:50%;' : 'width:100%;'; ?>padding:0 <?php echo $statute_seo_show_404 ? '6px 12px 0' : '0 12px 0'; ?>;vertical-align:top;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="panel-inset" style="background-color:#ecebe5;border:1px solid #d8d4c8;border-radius:10px;">
                        <tr>
                            <td style="padding:16px 18px;">
                                <div class="muted" style="font-size:11.5px;letter-spacing:0.18em;text-transform:uppercase;color:#708090;font-weight:700;line-height:1;">
                                    <?php esc_html_e( 'New issues', 'statute-seo' ); ?>
                                </div>
                                <div class="ink" style="font-family:<?php echo esc_attr( $statute_seo_mono_font ); ?>;font-size:28px;font-weight:600;color:#002147;margin-top:8px;letter-spacing:-0.03em;line-height:1.1;font-variant-numeric:tabular-nums;">
                                    <?php echo esc_html( (string) $statute_seo_issues_count ); ?>
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
                <?php if ( $statute_seo_show_404 ) : ?>
                <td style="width:50%;padding:0 0 12px 6px;vertical-align:top;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="panel-inset" style="background-color:#ecebe5;border:1px solid #d8d4c8;border-radius:10px;">
                        <tr>
                            <td style="padding:16px 18px;">
                                <div class="muted" style="font-size:11.5px;letter-spacing:0.18em;text-transform:uppercase;color:#708090;font-weight:700;line-height:1;">
                                    <?php esc_html_e( '404 errors', 'statute-seo' ); ?>
                                </div>
                                <div class="ink" style="font-family:<?php echo esc_attr( $statute_seo_mono_font ); ?>;font-size:28px;font-weight:600;color:#d4af37;margin-top:8px;letter-spacing:-0.03em;line-height:1.1;font-variant-numeric:tabular-nums;">
                                    <?php echo esc_html( (string) $statute_seo_error_404 ); ?>
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
                <?php endif; ?>
            </tr>
        </table>
    </td>
</tr>

<?php if ( $statute_seo_show_top_pages && ! empty( $statute_seo_top_pages ) ) : ?>
<!-- Top performing pages — dashboard's audit-list / .issue treatment -->
<tr>
    <td class="section-pad" style="padding:20px 36px 8px;">
        <div style="font-size:11px;letter-spacing:0.20em;text-transform:uppercase;color:#d4af37;font-weight:700;line-height:1;margin-bottom:14px;">
            <span style="display:inline-block;width:24px;height:1px;background-color:#d4af37;vertical-align:middle;margin-right:10px;"></span><?php esc_html_e( 'Top performing pages', 'statute-seo' ); ?>
        </div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#ffffff;border:1px solid #d8d4c8;border-radius:6px;overflow:hidden;">
            <?php
            $statute_seo_rank      = 0;
            $statute_seo_row_total = count( $statute_seo_top_pages );
            foreach ( $statute_seo_top_pages as $statute_seo_top_page ) :
                ++$statute_seo_rank;
                $statute_seo_page_title = isset( $statute_seo_top_page['title'] ) ? (string) $statute_seo_top_page['title'] : '';
                $statute_seo_page_url   = isset( $statute_seo_top_page['url'] ) ? (string) $statute_seo_top_page['url'] : '';
                $statute_seo_page_score = isset( $statute_seo_top_page['score'] ) ? (int) $statute_seo_top_page['score'] : 0;
                $statute_seo_row_border = $statute_seo_rank === $statute_seo_row_total ? '' : 'border-bottom:1px solid #d8d4c8;';

                // Match dashboard ring colour bands for the per-page score chip.
                $statute_seo_chip_bg = '#d4e3d6';
                $statute_seo_chip_fg = '#1f4d3a';
                if ( $statute_seo_page_score < 50 ) {
                    $statute_seo_chip_bg = '#f1d5cf';
                    $statute_seo_chip_fg = '#8b1a1a';
                } elseif ( $statute_seo_page_score < 75 ) {
                    $statute_seo_chip_bg = '#f3e6b8';
                    $statute_seo_chip_fg = '#8a6a00';
                }
                ?>
            <tr>
                <td class="divider" style="padding:14px 18px;<?php echo esc_attr( $statute_seo_row_border ); ?>">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td style="vertical-align:middle;width:34px;">
                                <span style="display:inline-block;width:28px;height:28px;line-height:28px;text-align:center;border-radius:9999px;background-color:#ecebe5;color:#708090;font-family:<?php echo esc_attr( $statute_seo_mono_font ); ?>;font-size:13px;font-weight:600;letter-spacing:-0.01em;font-variant-numeric:tabular-nums;">
                                    <?php echo esc_html( (string) $statute_seo_rank ); ?>
                                </span>
                            </td>
                            <td class="ink" style="vertical-align:middle;padding-left:12px;color:#002147;font-size:14.5px;line-height:1.4;">
                                <a class="row-link" href="<?php echo esc_url( $statute_seo_page_url ); ?>" style="color:#002147;text-decoration:none;font-weight:600;">
                                    <?php echo esc_html( $statute_seo_page_title ); ?>
                                </a>
                            </td>
                            <td align="right" style="vertical-align:middle;">
                                <span style="display:inline-block;font-family:<?php echo esc_attr( $statute_seo_mono_font ); ?>;padding:4px 12px;border-radius:9999px;background-color:<?php echo esc_attr( $statute_seo_chip_bg ); ?>;color:<?php echo esc_attr( $statute_seo_chip_fg ); ?>;font-size:12px;font-weight:600;letter-spacing:0.01em;font-variant-numeric:tabular-nums;">
                                    <?php echo esc_html( (string) $statute_seo_page_score ); ?>
                                </span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </td>
</tr>
<?php endif; ?>

<?php if ( ! empty( $statute_seo_top_issues ) ) : ?>
<!-- Issues to address — dashboard's .issue list -->
<tr>
    <td class="section-pad" style="padding:20px 36px 8px;">
        <div style="font-size:11px;letter-spacing:0.20em;text-transform:uppercase;color:#d4af37;font-weight:700;line-height:1;margin-bottom:14px;">
            <span style="display:inline-block;width:24px;height:1px;background-color:#d4af37;vertical-align:middle;margin-right:10px;"></span><?php esc_html_e( 'Issues to address', 'statute-seo' ); ?>
        </div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#ffffff;border:1px solid #d8d4c8;border-radius:6px;overflow:hidden;">
            <?php
            $statute_seo_issue_total = count( $statute_seo_top_issues );
            $statute_seo_issue_idx   = 0;
            foreach ( $statute_seo_top_issues as $statute_seo_issue ) :
                ++$statute_seo_issue_idx;
                $statute_seo_label      = isset( $statute_seo_issue['label'] ) ? (string) $statute_seo_issue['label'] : '';
                $statute_seo_severity   = isset( $statute_seo_issue['severity'] ) ? (string) $statute_seo_issue['severity'] : 'info';
                $statute_seo_count      = isset( $statute_seo_issue['count'] ) ? (int) $statute_seo_issue['count'] : 0;
                $statute_seo_palette    = $statute_seo_severity_palette[ $statute_seo_severity ] ?? $statute_seo_severity_palette['info'];
                $statute_seo_row_border = $statute_seo_issue_idx === $statute_seo_issue_total ? '' : 'border-bottom:1px solid #d8d4c8;';
                ?>
            <tr>
                <td class="divider" style="padding:14px 18px;<?php echo esc_attr( $statute_seo_row_border ); ?>">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td style="vertical-align:top;width:14px;padding-top:6px;">
                                <span style="display:inline-block;width:10px;height:10px;border-radius:9999px;background-color:<?php echo esc_attr( $statute_seo_palette['dot'] ); ?>;"></span>
                            </td>
                            <td style="vertical-align:top;padding-left:14px;">
                                <div class="ink" style="font-size:14.5px;font-weight:600;color:#002147;line-height:1.45;">
                                    <?php echo esc_html( $statute_seo_label ); ?>
                                </div>
                                <div class="muted" style="font-size:12.5px;color:#708090;margin-top:6px;line-height:1.5;">
                                    <span style="display:inline-block;padding:3px 10px;border-radius:9999px;background-color:<?php echo esc_attr( $statute_seo_palette['badge_bg'] ); ?>;color:<?php echo esc_attr( $statute_seo_palette['badge_fg'] ); ?>;font-weight:700;font-size:11px;letter-spacing:0.04em;text-transform:uppercase;">
                                        <?php echo esc_html( $statute_seo_palette['label'] ); ?>
                                    </span>
                                    <?php if ( $statute_seo_count > 1 ) : ?>
                                        &nbsp;<?php echo esc_html( sprintf( /* translators: %d: number of affected pages. */ _n( '%d page', '%d pages', $statute_seo_count, 'statute-seo' ), $statute_seo_count ) ); ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </td>
</tr>
<?php endif; ?>

<!-- Navy + gold CTA — dashboard's .btn--accent signature treatment -->
<tr>
    <td class="section-pad" align="center" style="padding:28px 36px 12px;">
        <!--[if mso]>
        <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="<?php echo esc_url( $dashboard_url ); ?>" style="height:44px;v-text-anchor:middle;width:240px;" arcsize="10%" stroke="f" fillcolor="#002147">
            <w:anchorlock/>
            <center style="color:#d4af37;font-family:Inter,Arial,sans-serif;font-size:13.5px;font-weight:600;letter-spacing:0.02em;">
                <?php esc_html_e( 'View Full Dashboard', 'statute-seo' ); ?>
            </center>
        </v:roundrect>
        <![endif]-->
        <a href="<?php echo esc_url( $dashboard_url ); ?>" style="background-color:#002147;color:#d4af37;display:inline-block;font-size:13.5px;font-weight:600;line-height:44px;text-align:center;text-decoration:none;width:240px;border-radius:4px;letter-spacing:0.02em;mso-hide:all;">
            <?php esc_html_e( 'View Full Dashboard', 'statute-seo' ); ?>
        </a>
    </td>
</tr>

<?php
do_action( 'statute_seo_email_report_after_body', $report, $settings );
?>
