<?php
/**
 * Licensio Knowledge Base integration.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\TrackedPostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Plugs Statute SEO into the Licensio Knowledge Base extension API.
 *
 * The integration is active only when Licensio Knowledge Base ships its
 * extension API (the LICENSIO_KB_EXTENSIONS_API constant) and KB articles are
 * tracked by Statute SEO. It registers the SEO columns, filter, bulk actions
 * and row actions on the KB registry when the API asks for them.
 *
 * @since 1.0.0
 */
final class LicensioKbIntegration {

    /**
     * Post type of KB articles.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const POST_TYPE = 'licensio_article';

    /**
     * Constant Licensio Knowledge Base defines when it ships the extension API.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const API_CONSTANT = 'LICENSIO_KB_EXTENSIONS_API';

    /**
     * Register hooks.
     *
     * The KB plugin may load after Statute SEO, and the tracked post types
     * are known only after init, so the hook is always added and the active
     * check runs when KB fires it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'licensio_kb_register_extensions', array( $this, 'register_extensions' ) );
    }

    /**
     * Whether the integration is active on this request.
     *
     * Call it on or after init, once post types are registered.
     *
     * @since 1.0.0
     *
     * @return bool True when the KB extension API exists and KB articles are tracked.
     */
    public static function is_active(): bool {
        if ( ! defined( self::API_CONSTANT ) || (int) constant( self::API_CONSTANT ) < 1 ) {
            return false;
        }

        return in_array( self::POST_TYPE, TrackedPostTypes::get(), true );
    }

    /**
     * Register the Statute SEO extensions on the KB registry.
     *
     * Declares the SEO columns, the SEO filter, the bulk actions and the Edit SEO row action of the Articles app.
     *
     * The Categories and Tags apps get the SEO column and the Edit SEO row
     * action.
     *
     * @since 1.0.0
     *
     * @param object $registry The Licensio_KB_Extensions registry.
     *
     * @return void
     */
    public function register_extensions( $registry ): void {
        if ( ! self::is_active() ) {
            return;
        }

        ( new TermColumns() )->register( $registry );
        ( new TermRowAction() )->register( $registry );
        ( new ArticleColumns() )->register( $registry );
        ( new ArticleSeoFilter() )->register( $registry );
        ( new ArticleBulkActions() )->register( $registry );
        ( new ArticleRowAction() )->register( $registry );
    }
}
