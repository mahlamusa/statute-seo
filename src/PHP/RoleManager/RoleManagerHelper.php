<?php
namespace StatuteSeo\RoleManager;

defined( 'ABSPATH' ) || exit;

/**
 * Read/write role capabilities for the Role Manager UI.
 */
class RoleManagerHelper {

    /**
     * Get role slugs and display names.
     *
     * @return array<string, string> Role slug => display name.
     */
    public static function get_roles(): array {
        $wp_roles = wp_roles();
        if ( ! $wp_roles ) {
            return array();
        }
        return $wp_roles->get_names();
    }

    /**
     * Get current capabilities per role: role_slug => [ cap1, cap2, ... ].
     *
     * @return array<string, array<int, string>>
     */
    public static function get_roles_capabilities(): array {
        $caps   = CapabilityManager::get()->get_capabilities( true );
        $roles  = self::get_roles();
        $result = array();
        foreach ( array_keys( $roles ) as $slug ) {
            $role = get_role( $slug );
            if ( ! $role ) {
                $result[ $slug ] = array();
                continue;
            }
            $result[ $slug ] = array();
            foreach ( $caps as $cap ) {
                if ( $role->has_cap( $cap ) ) {
                    $result[ $slug ][] = $cap;
                }
            }
        }
        return $result;
    }

    /**
     * Set capabilities per role. $roles is role_slug => [ cap1, cap2 ].
     * Each role will have exactly the caps in the array; others are removed.
     *
     * @param array<string, array<int, string>> $roles Role slug => list of cap slugs.
     */
    public static function set_capabilities( array $roles ): void {
        $caps      = CapabilityManager::get()->get_capabilities( true );
        $all_roles = self::get_roles();
        foreach ( array_keys( $all_roles ) as $slug ) {
            $role = get_role( $slug );
            if ( ! $role ) {
                continue;
            }
            $wanted = isset( $roles[ $slug ] ) && is_array( $roles[ $slug ] ) ? array_flip( $roles[ $slug ] ) : array();
            foreach ( $caps as $cap ) {
                if ( isset( $wanted[ $cap ] ) ) {
                    $role->add_cap( $cap );
                } else {
                    $role->remove_cap( $cap );
                }
            }
        }
    }
}
