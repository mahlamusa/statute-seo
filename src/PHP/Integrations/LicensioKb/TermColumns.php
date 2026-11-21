<?php
/**
 * SEO column of the Licensio Knowledge Base Categories and Tags apps.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the SEO column, with its Edit SEO button, on the KB Categories
 * and Tags apps whose taxonomy has Statute SEO.
 *
 * The term apps have no column picker and show only columns declared
 * visible by default, so the column is.
 *
 * @since 1.0.0
 */
final class TermColumns {

    /**
     * SEO column key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEY = 'statute-seo/seo';

    /**
     * Declare the column on each term screen with Statute SEO.
     *
     * @since 1.0.0
     *
     * @param object $registry The KB extension registry.
     *
     * @return void
     */
    public function register( $registry ): void {
        foreach ( TermScreens::with_seo() as $screen ) {
            $registry->add_column(
                $screen,
                self::KEY,
                array(
                    'label'           => __( 'SEO', 'statute-seo' ),
                    'default_visible' => true,
                )
            );
        }
    }
}
