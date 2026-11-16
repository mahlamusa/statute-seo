<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * BuddyPress SEO integration.
 */
class BuddyPress {

    /**
     * Register hooks.
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_robots_directives', array( $this, 'filter_robots_directives' ) );
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_schema_graph' ) );
    }

    /**
     * Filter robots directives for BuddyPress pages.
     *
     * @param array $directives Robots directives.
     * @return array
     */
    public function filter_robots_directives( array $directives ): array {
        if ( ! $this->is_buddypress() ) {
            return $directives;
        }

        if ( bp_is_user() && Settings::get( 'buddypress', 'noindex_members', false ) ) {
            $directives['index'] = 'noindex';
        } elseif ( ( bp_is_group() || bp_is_group_home() ) && Settings::get( 'buddypress', 'noindex_groups', false ) ) {
            $directives['index'] = 'noindex';
        } elseif ( bp_is_activity_component() && Settings::get( 'buddypress', 'noindex_activity', true ) ) {
            $directives['index'] = 'noindex';
        }

        return $directives;
    }

    /**
     * Add schema graph items for BuddyPress pages.
     *
     * @param array $graph Schema graph items.
     * @return array
     */
    public function add_schema_graph( array $graph ): array {
        if ( ! $this->is_buddypress() ) {
            return $graph;
        }

        if ( bp_is_user() ) {
            $graph[] = $this->get_member_schema();
        } elseif ( bp_is_group() ) {
            $graph[] = $this->get_group_schema();
        }

        return $graph;
    }

    /**
     * Get ProfilePage schema for a member.
     *
     * @return array
     */
    private function get_member_schema(): array {
        $user_id  = bp_displayed_user_id();
        $userdata = get_userdata( $user_id );

        return array(
            '@type'      => 'ProfilePage',
            'mainEntity' => array(
                '@type'       => 'Person',
                'name'        => bp_get_displayed_user_fullname(),
                'url'         => bp_core_get_user_domain( $user_id ),
                'image'       => bp_core_fetch_avatar(
                    array(
                        'item_id' => $user_id,
                        'html'    => false,
                    )
                ),
                'description' => $userdata ? $userdata->description : '',
            ),
        );
    }

    /**
     * Get Group schema for a group.
     *
     * @return array
     */
    private function get_group_schema(): array {
        $group = groups_get_current_group();
        if ( ! $group ) {
            return array();
        }

        return array(
            '@type'       => 'Group',
            'name'        => $group->name,
            'description' => $group->description,
            'url'         => bp_get_group_permalink( $group ),
            'image'       => bp_core_fetch_avatar(
                array(
                    'item_id' => $group->id,
                    'object'  => 'group',
                    'html'    => false,
                )
            ),
        );
    }

    /**
     * Check if BuddyPress is active and we are on a BuddyPress page.
     *
     * @return bool
     */
    private function is_buddypress(): bool {
        return function_exists( 'is_buddypress' ) && is_buddypress();
    }
}
