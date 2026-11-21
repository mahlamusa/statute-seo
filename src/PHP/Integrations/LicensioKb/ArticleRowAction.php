<?php
/**
 * Edit SEO row action of the Licensio Knowledge Base Articles app.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the Edit SEO row action on the KB Articles app.
 *
 * The action keeps KB's default capability for the Articles app, so everyone
 * who can use the app sees it. KB has no per-row visibility, so the Posts
 * list rule (the user may edit that post) is applied by the script's handler,
 * from the row's edit link that KB fills only for those rows.
 *
 * @since 1.0.0
 */
final class ArticleRowAction {

    /**
     * Row action key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEY = 'statute-seo/edit';

    /**
     * Add the row action to the KB registry.
     *
     * @since 1.0.0
     *
     * @param object $registry The Licensio_KB_Extensions registry.
     *
     * @return void
     */
    public function register( $registry ): void {
        $registry->add_row_action(
            'articles',
            self::KEY,
            array( 'label' => __( 'Edit SEO', 'statute-seo' ) )
        );
    }
}
