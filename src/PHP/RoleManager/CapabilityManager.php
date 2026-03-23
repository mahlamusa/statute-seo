<?php
namespace SeoMaestro\RoleManager;

/**
 * Registers SEO Maestro capabilities and assigns default caps to roles on install.
 */
class CapabilityManager {

    /**
     * Registered capabilities: cap_slug => label.
     *
     * @var array<string, string>
     */
    protected $capabilities = array();

    /**
     * Singleton instance.
     *
     * @var CapabilityManager|null
     */
    private static $instance = null;

    /**
     * Get singleton. Registers capabilities (no role writes in constructor).
     *
     * @return CapabilityManager
     */
    public static function get(): CapabilityManager {
        if ( null === self::$instance ) {
            self::$instance = new self();
            self::$instance->register_capabilities();
        }
        return self::$instance;
    }

    /**
     * Register all SEO Maestro capability slugs and labels.
     */
    protected function register_capabilities(): void {
        $this->capabilities = array(
            'seo_maestro_dashboard'    => __( 'Dashboard', 'seo-maestro' ),
            'seo_maestro_optimizer'    => __( 'Content Optimizer', 'seo-maestro' ),
            'seo_maestro_site_auditor' => __( 'Site Auditor', 'seo-maestro' ),
            'seo_maestro_status_tools' => __( 'Status & Tools', 'seo-maestro' ),
            'seo_maestro_role_manager' => __( 'Role Manager', 'seo-maestro' ),
            'seo_maestro_settings'     => __( 'Settings', 'seo-maestro' ),
        );
    }

    /**
     * Get all registered capabilities.
     *
     * @param bool $keys_only If true, return only cap slugs.
     * @return array<string, string>|array<int, string>
     */
    public function get_capabilities( bool $keys_only = false ) {
        return $keys_only ? array_keys( $this->capabilities ) : $this->capabilities;
    }

    /**
     * Assign default capabilities to roles on install.
     */
    public function create_capabilities(): void {
        $wp_roles = wp_roles();
        if ( ! $wp_roles ) {
            return;
        }
        $all_caps = $this->get_capabilities( true );
        foreach ( $wp_roles->roles as $slug => $role ) {
            $role_obj = get_role( $slug );
            if ( ! $role_obj ) {
                continue;
            }
            $caps_for_role = $this->get_default_capabilities_for_role( $slug );
            foreach ( $caps_for_role as $cap ) {
                $role_obj->add_cap( $cap );
            }
        }
    }

    /**
     * Default capabilities per role. Administrator gets all; editor/author get subsets.
     *
     * @param string $role_slug Role slug.
     * @return array<string>
     */
    protected function get_default_capabilities_for_role( string $role_slug ): array {
        $all = $this->get_capabilities( true );
        if ( 'administrator' === $role_slug ) {
            return $all;
        }
        if ( 'editor' === $role_slug ) {
            return array(
                'seo_maestro_dashboard',
                'seo_maestro_optimizer',
                'seo_maestro_site_auditor',
                'seo_maestro_status_tools',
            );
        }
        if ( 'author' === $role_slug ) {
            return array(
                'seo_maestro_dashboard',
                'seo_maestro_optimizer',
            );
        }
        return array();
    }

    /**
     * Remove all SEO Maestro capabilities from all roles (uninstall).
     */
    public function remove_capabilities(): void {
        $caps     = $this->get_capabilities( true );
        $wp_roles = wp_roles();
        if ( ! $wp_roles ) {
            return;
        }
        foreach ( $wp_roles->roles as $slug => $role ) {
            $role_obj = get_role( $slug );
            if ( ! $role_obj ) {
                continue;
            }
            foreach ( $caps as $cap ) {
                $role_obj->remove_cap( $cap );
            }
        }
    }

    /**
     * Reset to default capabilities (remove then create).
     */
    public function reset_capabilities(): void {
        $this->remove_capabilities();
        $this->create_capabilities();
    }
}
