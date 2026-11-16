<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use WP_Term;

defined( 'ABSPATH' ) || exit;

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
        add_filter( 'category_link', array( $this, 'strip_category_base_from_link' ), 10, 2 );
        add_action( 'created_category', array( $this, 'flush_rewrite_rules' ) );
        add_action( 'delete_category', array( $this, 'flush_rewrite_rules' ) );
        add_action( 'edited_category', array( $this, 'flush_rewrite_rules' ) );
        add_action( 'template_redirect', array( $this, 'redirect_old_category_urls' ) );
    }

    /**
     * Rewrite category rules to remove /category/ prefix.
     *
     * @since 1.0.0
     *
     * @param array $rules Existing category rewrite rules.
     *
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
            $slug = $this->get_category_path( $category );

            $new_rules[ '(' . $slug . ')/feed/(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
            $new_rules[ '(' . $slug . ')/(feed|rdf|rss|rss2|atom)/?$' ]      = 'index.php?category_name=$matches[1]&feed=$matches[2]';
            $new_rules[ '(' . $slug . ')/page/?([0-9]{1,})/?$' ]             = 'index.php?category_name=$matches[1]&paged=$matches[2]';
            $new_rules[ '(' . $slug . ')/?$' ]                               = 'index.php?category_name=$matches[1]';
        }

        return array_merge( $new_rules, $rules );
    }

    /**
     * Build category links without the category base.
     *
     * Links match the stripped rewrite rules, so menus, sitemaps and
     * canonicals point at /parent/child/ instead of /category/parent/child/.
     * Plain permalinks keep the query string link.
     *
     * @since 1.0.0
     *
     * @param string $link    Category link built by WordPress.
     * @param int    $term_id Category term ID.
     *
     * @return string Category link without the base.
     */
    public function strip_category_base_from_link( $link, $term_id ) {
        if ( '' === (string) get_option( 'permalink_structure' ) ) {
            return $link;
        }

        $category = get_category( $term_id );
        if ( ! $category instanceof WP_Term ) {
            return $link;
        }

        return home_url( user_trailingslashit( $this->get_category_path( $category ), 'category' ) );
    }

    /**
     * Redirect old /category/slug URLs to /slug.
     *
     * The old rules still resolve, so the redirect runs on category archives
     * as well as on 404s.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function redirect_old_category_urls() {
        if ( ! is_category() && ! is_404() ) {
            return;
        }

        $request = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $target  = $this->get_redirect_target( $request );

        if ( '' !== $target ) {
            wp_safe_redirect( $target, 301 );
            exit;
        }
    }

    /**
     * Get the stripped URL an old category base request redirects to.
     *
     * @since 1.0.0
     *
     * @param string $request Request URI, including any subdirectory WordPress is installed in.
     *
     * @return string Redirect URL, or empty when the request does not start with the category base.
     */
    public function get_redirect_target( $request ) {
        $base = trim( (string) get_option( 'category_base' ), '/' );
        if ( '' === $base ) {
            $base = 'category';
        }

        $home_path = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
        if ( '' !== $home_path && 0 === strpos( $request, $home_path . '/' ) ) {
            $request = substr( $request, strlen( $home_path ) );
        }

        if ( preg_match( '#^/?' . preg_quote( $base, '#' ) . '/(.+)$#i', $request, $matches ) ) {
            return home_url( '/' . $matches[1] );
        }

        return '';
    }

    /**
     * Flush rewrite rules when categories change.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function flush_rewrite_rules() {
        flush_rewrite_rules();
    }

    /**
     * Get the slug path of a category, including its parents.
     *
     * @since 1.0.0
     *
     * @param WP_Term $category Category term.
     *
     * @return string Slug path such as parent/child, without slashes at either end.
     */
    private function get_category_path( $category ) {
        if ( ! $category->parent ) {
            return $category->slug;
        }

        $path = get_category_parents( $category->term_id, false, '/', true );
        if ( is_wp_error( $path ) ) {
            return $category->slug;
        }

        return rtrim( $path, '/' );
    }
}
