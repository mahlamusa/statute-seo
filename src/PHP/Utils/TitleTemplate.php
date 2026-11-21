<?php
namespace StatuteSeo\Utils;

use StatuteSeo\Frontend\ProtectedPost;
use StatuteSeo\Meta\PrimaryTerm;
use StatuteSeo\Settings;
use WP_Post;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Shared resolver for the global SEO title/description templates.
 *
 * Reads the post-type-specific template from the `titles` settings group
 * ({@see \StatuteSeo\Settings}) — schema defaults kick in when the admin
 * hasn't customised the template — and resolves the placeholders against a
 * post, a term or an author; without one only the site variables resolve.
 * Used by:
 *
 * - {@see \StatuteSeo\Admin\PostListTableColumns} for the SEO Title/Desc
 *   cells when a post has no custom meta.
 * - {@see \StatuteSeo\REST\PostSettingsController} to surface the resolved
 *   values to the SEO drawer as placeholder defaults.
 * - The meta description, Open Graph and Twitter Card output, against the
 *   queried post, term or author (see {@see self::queried_context()}).
 * - The schema, llms.txt and content audit, against a post.
 *
 * Centralising the lookup means the drawer placeholder, the list-table cell,
 * and any future consumer all see the same value the frontend will emit when
 * no per-post meta exists.
 *
 * @since 1.0.0
 */
final class TitleTemplate {

    /**
     * Resolve the SEO title template for a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post to resolve against.
     *
     * @return string Resolved title with placeholders substituted. Never empty
     *                — falls back to the post title when the template would
     *                produce an empty string.
     */
    public static function resolve_title( WP_Post $post ): string {
        $template = self::title_template_for_post_type( $post->post_type );
        $resolved = self::replace_placeholders( $template, self::title_vars( $post, $template ) );
        return self::trim_separators( $resolved );
    }

    /**
     * Resolve the meta description template for a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post to resolve against.
     *
     * @return string Resolved description with placeholders substituted.
     */
    public static function resolve_description( WP_Post $post ): string {
        $template = self::description_template_for_post_type( $post->post_type );
        return self::replace_placeholders( $template, self::description_vars( $post, $template ) );
    }

    /**
     * Resolve an arbitrary title template string against a post, term or author.
     *
     * Substitutes the title placeholders (%title%/%sep%/%sitename%) using the
     * same vars the global title template uses, then trims dangling separators.
     * On a term or author %title% is the term name or the author name.
     * Without a context (for example a front page that shows the latest
     * posts) only the site variables resolve: %sitename%, %site_name%,
     * %sep%, %tagline% and %sitedesc%.
     * Strings without a `%` placeholder pass through untouched, so a literal
     * per-post title is never altered by separator trimming.
     *
     * @since 1.0.0
     *
     * @param string                       $template Template or literal string.
     * @param WP_Post|WP_Term|WP_User|null $context  Post, term or author to resolve against, or null when there is
     *                                              no such context (e.g. a search or date archive).
     *
     * @return string Resolved string. Only the site variables resolve when there is no context.
     */
    public static function resolve_title_template( string $template, $context = null ): string {
        if ( false === strpos( $template, '%' ) ) {
            return $template;
        }
        if ( $context instanceof WP_Post ) {
            return self::trim_separators( self::replace_placeholders( $template, self::title_vars( $context, $template ) ) );
        }
        if ( $context instanceof WP_Term || $context instanceof WP_User ) {
            return self::trim_separators( self::replace_placeholders( $template, self::archive_vars( $context ) ) );
        }
        return self::trim_separators( self::replace_placeholders( $template, self::site_vars() ) );
    }

    /**
     * Resolve an arbitrary description template string against a post, term or author.
     *
     * Without a context (for example a front page that shows the latest
     * posts) only the site variables resolve: %sitename%, %site_name%,
     * %sep%, %tagline% and %sitedesc%. Strings without a `%` placeholder
     * pass through untouched.
     *
     * @since 1.0.0
     *
     * @param string                       $template Template or literal string.
     * @param WP_Post|WP_Term|WP_User|null $context  Post, term or author to resolve against, or null when there is
     *                                              no such context (e.g. a search or date archive).
     *
     * @return string Resolved string. Only the site variables resolve when there is no context.
     */
    public static function resolve_description_template( string $template, $context = null ): string {
        if ( false === strpos( $template, '%' ) ) {
            return $template;
        }
        if ( $context instanceof WP_Post ) {
            return self::replace_placeholders( $template, self::description_vars( $context, $template ) );
        }
        if ( $context instanceof WP_Term || $context instanceof WP_User ) {
            return self::replace_placeholders( $template, self::archive_vars( $context ) );
        }
        return self::replace_placeholders( $template, self::site_vars() );
    }

    /**
     * Get the object the current request's title and description templates resolve against.
     *
     * The queried post on a singular page or a static front page, the
     * queried term on a category, tag or taxonomy archive, and the queried
     * author on an author archive.
     *
     * @since 1.0.0
     *
     * @return WP_Post|WP_Term|WP_User|null The context object, or null on any other request.
     */
    public static function queried_context() {
        $queried = get_queried_object();
        if ( $queried instanceof WP_Term || $queried instanceof WP_User ) {
            return $queried;
        }
        if ( $queried instanceof WP_Post && ( is_singular() || is_front_page() ) ) {
            return $queried;
        }
        return null;
    }

    /**
     * Substitute %title% / %sitename% / %sep% / %excerpt% / %primary_category% in a template.
     *
     * Exposed publicly so callers can resolve ad-hoc templates without
     * re-reading settings (e.g. preview tooling in admin pages).
     *
     * @since 1.0.0
     *
     * @param string                $template Template string.
     * @param array<string, string> $vars     Map of placeholder => value (without the surrounding %s).
     *
     * @return string Template with placeholders replaced.
     */
    public static function replace_placeholders( string $template, array $vars ): string {
        if ( '' === $template ) {
            return '';
        }
        $search  = array();
        $replace = array();
        foreach ( $vars as $key => $value ) {
            $search[]  = '%' . $key . '%';
            $replace[] = (string) $value;
        }
        return str_replace( $search, $replace, $template );
    }

    /**
     * Get the site name that %sitename% resolves to.
     *
     * The website name from Titles & Meta, or the WordPress site title when
     * that is empty.
     *
     * @since 1.0.0
     *
     * @return string Site name.
     */
    public static function site_name(): string {
        $sitename = Settings::get( 'titles', 'website_name', '' );
        if ( ! is_string( $sitename ) || '' === $sitename ) {
            $sitename = (string) get_bloginfo( 'name', 'display' );
        }
        return $sitename;
    }

    /**
     * Get the raw title template for a post type.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     *
     * @return string
     */
    public static function get_title_template( string $post_type ): string {
        return self::title_template_for_post_type( $post_type );
    }

    /**
     * Get the raw description template for a post type.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     *
     * @return string
     */
    public static function get_description_template( string $post_type ): string {
        return self::description_template_for_post_type( $post_type );
    }

    /**
     * Look up the title template for a post type, falling back through the
     * settings schema defaults to the universal `%title% %sep% %sitename%`.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     *
     * @return string Non-empty template string.
     */
    private static function title_template_for_post_type( string $post_type ): string {
        $titles = Settings::get_group( 'titles' );
        $key    = $post_type . '_title_template';
        if ( isset( $titles[ $key ] ) && is_string( $titles[ $key ] ) && '' !== $titles[ $key ] ) {
            return $titles[ $key ];
        }
        if ( isset( $titles['post_title_template'] ) && is_string( $titles['post_title_template'] ) && '' !== $titles['post_title_template'] ) {
            return $titles['post_title_template'];
        }
        return '%title% %sep% %sitename%';
    }

    /**
     * Look up the description template for a post type, falling back through
     * the settings schema defaults to a plain `%excerpt%`.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     *
     * @return string Non-empty template string.
     */
    private static function description_template_for_post_type( string $post_type ): string {
        $titles = Settings::get_group( 'titles' );
        $key    = $post_type . '_description_template';
        if ( isset( $titles[ $key ] ) && is_string( $titles[ $key ] ) && '' !== $titles[ $key ] ) {
            return $titles[ $key ];
        }
        if ( isset( $titles['post_description_template'] ) && is_string( $titles['post_description_template'] ) && '' !== $titles['post_description_template'] ) {
            return $titles['post_description_template'];
        }
        return '%excerpt%';
    }

    /**
     * Build the placeholder map for title resolution.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post     Post to resolve against.
     * @param string  $template Template being resolved.
     *
     * @return array<string, string>
     */
    private static function title_vars( WP_Post $post, string $template ): array {
        $sitename = self::site_name();
        $sep      = Settings::get( 'titles', 'title_separator', '-' );
        $tagline  = get_bloginfo( 'description', 'display' );
        $title    = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'statute-seo' );
        return array(
            'title'            => $title,
            'sep'              => $sep,
            'sitename'         => $sitename,
            // Aliases for tokens users may have imported from other plugins
            // (e.g. SureRank's %site_name%, %tagline% syntax).
            'site_name'        => $sitename,
            'tagline'          => $tagline,
            'sitedesc'         => $tagline,
            'primary_category' => self::primary_category( $post, $template ),
        );
    }

    /**
     * Build the placeholder map for description resolution.
     *
     * Falls back to a trimmed post-content excerpt when the post itself has
     * no `post_excerpt` set, mirroring what WordPress core does for feed
     * descriptions. A password protected post gives an empty excerpt, so
     * its body never reaches a description.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post     Post to resolve against.
     * @param string  $template Template being resolved.
     *
     * @return array<string, string>
     */
    private static function description_vars( WP_Post $post, string $template ): array {
        $excerpt = ProtectedPost::excerpt( $post );
        if ( '' !== trim( $excerpt ) ) {
            $excerpt = wp_strip_all_tags( strip_shortcodes( $excerpt ) );
        } else {
            $excerpt = wp_trim_words( wp_strip_all_tags( strip_shortcodes( ProtectedPost::content( $post ) ) ), 30 );
        }
        $sitename = self::site_name();
        $tagline  = get_bloginfo( 'description', 'display' );
        return array(
            'excerpt'          => $excerpt,
            'title'            => $post->post_title,
            'sitename'         => $sitename,
            // Aliases for tokens users may have imported from other plugins.
            'site_name'        => $sitename,
            'tagline'          => $tagline,
            'sitedesc'         => $tagline,
            'primary_category' => self::primary_category( $post, $template ),
        );
    }

    /**
     * Build the placeholder map of the site variables.
     *
     * %sep%, %sitename%, %site_name%, %tagline% and %sitedesc%, which
     * resolve on any request.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    private static function site_vars(): array {
        $sitename = self::site_name();
        $tagline  = get_bloginfo( 'description', 'display' );
        return array(
            'sep'       => Settings::get( 'titles', 'title_separator', '-' ),
            'sitename'  => $sitename,
            'site_name' => $sitename,
            'tagline'   => $tagline,
            'sitedesc'  => $tagline,
        );
    }

    /**
     * Build the placeholder map for a term or author archive.
     *
     * %title% is the term name or the author name, %excerpt% is empty, a
     * term adds %term_title% and %term_description% and an author adds
     * %user_name%.
     *
     * @since 1.0.0
     *
     * @param WP_Term|WP_User $archive Term or author to resolve against.
     *
     * @return array<string, string>
     */
    private static function archive_vars( $archive ): array {
        $vars            = self::site_vars();
        $vars['excerpt'] = '';
        if ( $archive instanceof WP_Term ) {
            $vars['title']            = $archive->name;
            $vars['term_title']       = $archive->name;
            $vars['term_description'] = wp_strip_all_tags( (string) $archive->description );
        } else {
            $vars['title']     = $archive->display_name;
            $vars['user_name'] = $archive->display_name;
        }
        return $vars;
    }

    /**
     * Get the value of %primary_category% for a post.
     *
     * Looked up only when the template uses the variable, so templates
     * without it cost no category lookup.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post     Post to resolve against.
     * @param string  $template Template being resolved.
     *
     * @return string The primary category name, or an empty string when the template does not use it or the post has no categories.
     */
    private static function primary_category( WP_Post $post, string $template ): string {
        if ( false === strpos( $template, '%primary_category%' ) ) {
            return '';
        }

        return PrimaryTerm::category_name( $post );
    }

    /**
     * Collapse leading/trailing separator noise left behind by empty variables.
     *
     * For example, a template of `%title% %sep% %sitename%` with an empty
     * sitename would otherwise resolve to `Hello world  -  ` with the dangling
     * separator. We trim that down to a clean `Hello world`.
     *
     * @since 1.0.0
     *
     * @param string $value Resolved string.
     *
     * @return string
     */
    private static function trim_separators( string $value ): string {
        $sep   = (string) Settings::get( 'titles', 'title_separator', '-' );
        $value = preg_replace( '/\s+/', ' ', $value );
        if ( '' === $sep ) {
            return trim( $value );
        }
        $quoted = preg_quote( $sep, '/' );
        $value  = preg_replace( '/^(?:\s*' . $quoted . '\s*)+|(?:\s*' . $quoted . '\s*)+$/', '', (string) $value );
        return trim( (string) $value );
    }
}
