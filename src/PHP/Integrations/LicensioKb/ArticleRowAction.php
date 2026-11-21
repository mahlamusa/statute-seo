<?php
/**
 * Edit SEO row action of the Licensio Knowledge Base Articles app.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\RoleManager\AiActionsCapability;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the Edit SEO row action on the KB Articles app.
 *
 * The drawer's routes need the Content Optimizer capability or
 * manage_options, so the action is declared with that rule's meta
 * capability and KB leaves it out for everyone else. The Posts list rule
 * (the user may edit that post) is the script handler's per-row visible
 * check, from the row's edit link that KB fills only for those rows. It does
 * not read the SEO cells, which KB fills only while their columns show.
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
            array(
                'label'      => __( 'Edit SEO', 'statute-seo' ),
                'capability' => AiActionsCapability::NAME,
            )
        );
    }
}
