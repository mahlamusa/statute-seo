<?php
/**
 * Who may open the AI page.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\RoleManager\AiActionsCapability;

defined( 'ABSPATH' ) || exit;

/**
 * Capability the AI page (Statute SEO > AI) requires.
 *
 * Users with the Statute SEO settings capability open the whole page. Users
 * who may run the AI actions (the Content Optimizer capability or
 * manage_options, the rule of DrawerAccess::can_optimize) open it too, for
 * the AI tools they may use and, while the Content AI writer module is on,
 * their own Write and History tabs; the page hides the rest from them.
 *
 * @since 1.0.0
 */
final class AiPageAccess {

    /**
     * Capability the AI page requires from the current user.
     *
     * @since 1.0.0
     *
     * @return string statute_seo_settings, or the statute_seo_ai_actions meta capability for users without it.
     */
    public static function capability(): string {
        return current_user_can( 'statute_seo_settings' ) ? 'statute_seo_settings' : AiActionsCapability::NAME;
    }
}
