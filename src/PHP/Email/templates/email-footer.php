<?php
/**
 * Statute SEO email footer — closes the HTML document with a credit/unsubscribe row.
 *
 * Pair of {@see email-header.php}. Other emails and add-ons should append
 * content via the `statute_seo_email_footer` action and filter the footer
 * text via `statute_seo_email_footer_text` rather than forking this file.
 *
 * Variables provided by EmailRenderer::get_footer():
 *
 * @var string $site_name       Display name of the site (used in the footer row).
 * @var string $site_url        Canonical site URL.
 * @var string $unsubscribe_url Per-recipient unsubscribe link (may be empty for system mails).
 * @var string $footer_text     Pre-rendered footer line (already escaped-safe text or empty).
 *
 * @package StatuteSeo\Email
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
                <?php
                /**
                 * Hook just before the footer row. Fires inside the card,
                 * after body content. Add-ons can append additional sections
                 * (banners, related links) without forking the template.
                 *
                 * @since 1.0.0
                 *
                 * @param string $site_name       Site display name.
                 * @param string $site_url        Canonical site URL.
                 * @param string $unsubscribe_url Per-recipient unsubscribe URL ('' for system mails).
                 */
                do_action( 'statute_seo_email_footer', $site_name, $site_url, $unsubscribe_url );
                ?>
                <tr>
                    <td class="footer-pad" style="padding:32px 40px 36px;">
                        <div style="border-top:1px solid #d8d4c8;padding-top:24px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td class="footer-text" style="color:#708090;font-size:12.5px;line-height:1.65;text-align:center;">
                                        <?php if ( '' !== $footer_text ) : ?>
                                            <?php echo esc_html( $footer_text ); ?>
                                            <br>
                                        <?php endif; ?>
                                        <?php if ( '' !== $unsubscribe_url ) : ?>
                                            <a class="row-link" href="<?php echo esc_url( $unsubscribe_url ); ?>" style="color:#002147;text-decoration:underline;font-weight:600;">
                                                <?php esc_html_e( 'Unsubscribe', 'statute-seo' ); ?>
                                            </a>
                                            <span style="color:#c4bfb1;margin:0 8px;">·</span>
                                        <?php endif; ?>
                                        <a class="row-link" href="<?php echo esc_url( $site_url ); ?>" style="color:#002147;text-decoration:none;font-weight:600;">
                                            <?php echo esc_html( $site_name ); ?>
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
