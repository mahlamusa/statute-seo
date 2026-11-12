<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

/**
 * Strip /category/ base from category URLs when setting is enabled.
 *
 * @since 1.0.0
 */
class CategoryBase {

    /**
     * Register WordPress hooks.
     *
     * Runs on plugins_loaded, before translations may load, so the setting is
     * read from the stored option: the merged settings build the translated
     * settings schema. The setting defaults to off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks() {
        if ( ! Settings::get_raw( 'general', 'strip_category_base', false ) ) {
            return;
        }

        add_filter( 'category_rewrite_rules', array( $this, 'strip_category_rewrite_rules' ) );
        add_action( 'created_category', array( $this, 'flush_rewrite_rules' ) );
        add_action( 'delete_category', array( $this, 'flush_rewrite_rules' ) );
        add_action( 'edited_category', array( $this, 'flush_rewrite_rules' ) );
        add_action( 'template_redirect', array( $this, 'redirect_old_category_urls' ) );
    }

    /**
     * Rewrite category rules to remove /category/ prefix.
     *
     * @param array $rules Existing category rewrite rules.
     * @return array Modified rewrite rules.
     */
    public function strip_category_rewrite_rules( $rules ) {
        $new_rules = array();

        $categories = get_categories(
            array(
                'hide_empty' => false,
            )
        );

        foreach ( $categories as $category ) {
            $slug = $category->slug;

            // Handle hierarchical categories.
            if ( $category->parent ) {
                $slug = get_category_parents( $category->term_id, false, '/', true );
                if ( is_wp_error( $slug ) ) {
                    $slug = $category->slug;
                }
                $slug = rtrim( $slug, '/' );
            }

            $new_rules[ '(' . $slug . ')/feed/(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
            $new_rules[ '(' . $slug . ')/(feed|rdf|rss|rss2|atom)/?$' ]      = 'index.php?category_name=$matches[1]&feed=$matches[2]';
            $new_rules[ '(' . $slug . ')/page/?([0-9]{1,})/?$' ]             = 'index.php?category_name=$matches[1]&paged=$matches[2]';
            $new_rules[ '(' . $slug . ')/?$' ]                               = 'index.php?category_name=$matches[1]';
        }

        return array_merge( $new_rules, $rules );
    }

    /**
     * Redirect old /category/slug URLs to /slug.
     *
     * @return void
     */
    public function redirect_old_category_urls() {
        if ( ! is_404() ) {
            return;
        }

        $request = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $base    = get_option( 'category_base' );
        if ( ! $base ) {
            $base = 'category';
        }

        if ( preg_match( '#^/?' . preg_quote( $base, '#' ) . '/(.+)$#i', $request, $matches ) ) {
            $redirect_url = home_url( '/' . $matches[1] );
            wp_safe_redirect( $redirect_url, 301 );
            exit;
        }
    }

    /**
     * Flush rewrite rules when categories change.
     *
     * @return void
     */
    public function flush_rewrite_rules() {
        flush_rewrite_rules();
    }
}
