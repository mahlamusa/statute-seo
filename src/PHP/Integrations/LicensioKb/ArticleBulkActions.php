<?php
/**
 * SEO bulk actions of the Licensio Knowledge Base Articles app.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\RoleManager\AiActionsCapability;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the Optimize SEO, Generate SEO titles and descriptions and Run SEO
 * Audit bulk actions of the KB Articles app, the bulk actions the Posts list
 * has.
 *
 * As on the Posts list, the two AI actions are offered only to users who may
 * run them (the statute_seo_ai_actions meta capability), and Run SEO Audit to
 * everyone who may open the Articles app (KB's default capability). The
 * extension script runs them through the SEO drawer's dialogs and the bulk
 * audit route.
 *
 * @since 1.0.0
 */
final class ArticleBulkActions {

    /**
     * The KB screen the bulk actions are added to.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SCREEN = 'articles';

    /**
     * Optimize SEO bulk action key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTIMIZE = 'statute-seo/optimize';

    /**
     * Generate SEO titles and descriptions bulk action key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META = 'statute-seo/meta';

    /**
     * Run SEO Audit bulk action key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const AUDIT = 'statute-seo/audit';

    /**
     * Declare the bulk actions on the KB registry.
     *
     * @since 1.0.0
     *
     * @param object $registry The Licensio_KB_Extensions registry.
     *
     * @return void
     */
    public function register( $registry ): void {
        $registry->add_bulk_action(
            self::SCREEN,
            self::OPTIMIZE,
            array(
                'label'      => __( 'Optimize SEO', 'statute-seo' ),
                'capability' => AiActionsCapability::NAME,
            )
        );
        $registry->add_bulk_action(
            self::SCREEN,
            self::META,
            array(
                'label'      => __( 'Generate SEO titles and descriptions', 'statute-seo' ),
                'capability' => AiActionsCapability::NAME,
            )
        );
        $registry->add_bulk_action( self::SCREEN, self::AUDIT, array( 'label' => __( 'Run SEO Audit', 'statute-seo' ) ) );
    }
}
