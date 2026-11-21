<?php
/**
 * Edit SEO row action of the Licensio Knowledge Base Categories and Tags apps.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the Edit SEO row action on the KB Categories and Tags apps whose
 * taxonomy has Statute SEO.
 *
 * It keeps KB's default capability for the term apps. The script handler's
 * per-row visible check hides it on terms the user may not edit, from the
 * SEO column's row data.
 *
 * @since 1.0.0
 */
final class TermRowAction {

    /**
     * Edit SEO row action key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEY = 'statute-seo/edit';

    /**
     * Declare the row action on each term screen with Statute SEO.
     *
     * @since 1.0.0
     *
     * @param object $registry The KB extension registry.
     *
     * @return void
     */
    public function register( $registry ): void {
        foreach ( TermScreens::with_seo() as $screen ) {
            $registry->add_row_action( $screen, self::KEY, array( 'label' => __( 'Edit SEO', 'statute-seo' ) ) );
        }
    }
}
