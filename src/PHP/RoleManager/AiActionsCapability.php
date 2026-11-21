<?php
/**
 * Capability to run the AI bulk actions and open the SEO drawer.
 *
 * @package StatuteSeo\RoleManager
 * @since   1.0.0
 */

namespace StatuteSeo\RoleManager;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the statute_seo_ai_actions meta capability to the AI bulk actions rule.
 *
 * A user may run the AI bulk actions (Optimize SEO, Generate SEO titles and
 * descriptions), and open the SEO drawer, with the Content Optimizer
 * capability or manage_options.
 * Other plugins' screens, such as the Licensio Knowledge Base apps, take one
 * capability name per action, so the rule is a meta capability here: it maps
 * to statute_seo_optimizer for users who have it and to manage_options for
 * everyone else.
 *
 * @since 1.0.0
 */
final class AiActionsCapability {

    /**
     * The meta capability.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NAME = 'statute_seo_ai_actions';

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'map_meta_cap', array( $this, 'map' ), 10, 3 );
    }

    /**
     * Map the meta capability to the primitive capability the user needs.
     *
     * @since 1.0.0
     *
     * @param string[] $caps    Primitive capabilities required so far.
     * @param string   $cap     The capability being checked.
     * @param int      $user_id The user being checked.
     *
     * @return string[] The primitive capabilities required.
     */
    public function map( $caps, $cap, $user_id ): array {
        if ( self::NAME !== $cap ) {
            return (array) $caps;
        }

        return user_can( (int) $user_id, 'statute_seo_optimizer' ) ? array( 'statute_seo_optimizer' ) : array( 'manage_options' );
    }
}
