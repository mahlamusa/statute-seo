<?php
/**
 * Statute SEO email header — opens the HTML document and brand row.
 *
 * Visual language mirrors the Statute SEO dashboard:
 *  - page bg #f0f0f1 (wp-admin grey, what users see around the cards),
 *  - white card surface with #d8d4c8 border and 6px radius,
 *  - deep-navy ink #002147, slate #708090 muted, gold #d4af37 eyebrow,
 *  - Playfair Display serif headings, Inter body, JetBrains Mono numbers,
 *  - 15px / 1.65 line-height body for readability.
 *
 * Paired with {@see email-footer.php}. Any future transactional email assembles
 * its message by calling {@see EmailRenderer::get_header()}, rendering its
 * body, then {@see EmailRenderer::get_footer()}.
 *
 * Variables provided by EmailRenderer::get_header():
 *
 * @var string $email_title  Document <title> and screen-reader preheader text.
 * @var string $heading      Large heading printed in the brand row.
 * @var string $subheading   Smaller line under the heading.
 *
 * @package StatuteSeo\Email
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<!-- Lock to light so the email matches the dashboard regardless of the
    viewer's system preference. The dashboard itself has no dark mode. -->
<meta name="color-scheme" content="light only">
<meta name="supported-color-schemes" content="light">
<title><?php echo esc_html( $email_title ); ?></title>
<style>
    /* Typography: every element declares its full inline font-family stack
        (Playfair Display -> Georgia, Inter -> system sans, JetBrains Mono ->
        Consolas) so the email never makes an external Google Fonts request.
        Same self-hosted-fonts privacy stance the rebrand spec mandates for
        wp-admin (spec 038 §5). System fallbacks render the same hierarchy.

        Force the email to always render in light mode. Some clients (Apple
        Mail, Outlook) auto-invert colours under prefers-color-scheme: dark
        which breaks the dashboard-matched look; explicitly pinning each
        surface stops them. */
    [data-ogsc] .body-bg,
    [data-ogsb] .body-bg     { background-color: #f0f0f1 !important; }
    [data-ogsc] .card,
    [data-ogsb] .card        { background-color: #ffffff !important; color: #002147 !important; }
    [data-ogsc] .panel-inset,
    [data-ogsb] .panel-inset { background-color: #ecebe5 !important; }
    [data-ogsc] .ink,
    [data-ogsb] .ink         { color: #002147 !important; }
    [data-ogsc] .muted,
    [data-ogsb] .muted       { color: #708090 !important; }
    [data-ogsc] .row-link,
    [data-ogsb] .row-link    { color: #002147 !important; }
    [data-ogsc] .footer-text,
    [data-ogsb] .footer-text { color: #708090 !important; }

    @media (max-width: 520px) {
        .stack       { display: block !important; width: 100% !important; }
        .stack > td  { display: block !important; width: 100% !important; padding: 0 0 12px !important; }
        .hero-pad    { padding: 28px 24px !important; }
        .section-pad { padding: 24px !important; }
        .footer-pad  { padding: 24px !important; }
        .score-num   { font-size: 56px !important; }
        .heading-xl  { font-size: 26px !important; }
    }
    <?php
    /**
     * Hook for extra inline CSS injected into the <style> tag.
     *
     * Echoed inside the <style> element so handlers should write raw CSS,
     * not HTML. Useful for theming or per-email overrides without forking
     * the template.
     *
     * @since 1.0.0
     */
    do_action( 'statute_seo_email_styles' );
    ?>
</style>
</head>
<body class="body-bg ink" style="margin:0;padding:0;background-color:#f0f0f1;font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.65;color:#002147;-webkit-font-smoothing:antialiased;">
<div style="display:none;font-size:1px;color:#f0f0f1;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;">
    <?php echo esc_html( $email_title ); ?>
</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="body-bg" style="background-color:#f0f0f1;padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="640" cellpadding="0" cellspacing="0" border="0" class="card" style="background-color:#ffffff;border:1px solid #d8d4c8;border-radius:6px;overflow:hidden;max-width:640px;width:100%;box-shadow:0 1px 0 rgba(0,33,71,0.04);">

                <!-- Brand row: matches the dashboard's gold kicker + Playfair headline -->
                <tr>
                    <td class="hero-pad" style="padding:32px 36px 16px;">
                        <div style="font-size:11px;letter-spacing:0.20em;text-transform:uppercase;color:#d4af37;font-weight:700;line-height:1;">
                            <span style="display:inline-block;width:24px;height:1px;background-color:#d4af37;vertical-align:middle;margin-right:10px;"></span><span style="font-family:'Playfair Display',Georgia,serif;font-weight:500;letter-spacing:0;">&sect;</span>&nbsp;Statute&nbsp;SEO
                        </div>
                        <div class="heading-xl ink" style="font-family:'Playfair Display',Georgia,'Times New Roman',serif;font-size:32px;font-weight:500;letter-spacing:-0.018em;margin-top:14px;color:#002147;line-height:1.15;">
                            <?php echo esc_html( $heading ); ?>
                        </div>
                        <?php if ( '' !== $subheading ) : ?>
                            <div class="muted" style="font-size:13.5px;margin-top:8px;color:#708090;letter-spacing:0.01em;">
                                <?php echo esc_html( $subheading ); ?>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php
                /**
                 * Hook between the brand row and the body content.
                 *
                 * Use to inject a banner row (e.g. announcement bar) that
                 * appears in every Statute SEO email above the body.
                 *
                 * @since 1.0.0
                 *
                 * @param string $email_title <title> text + screen-reader preheader.
                 * @param string $heading     Large heading on the brand row.
                 * @param string $subheading  Smaller line under the heading.
                 */
                do_action( 'statute_seo_email_header', $email_title, $heading, $subheading );
                ?>
