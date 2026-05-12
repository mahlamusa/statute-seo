<?php
namespace SeoMaestro\Frontend;

/**
 * Robots.txt editor.
 *
 * Owns the user-editable replacement for the `/robots.txt` virtual response.
 * When a physical `robots.txt` file is present on disk, WordPress short-circuits
 * its own handler and the `robots_txt` filter never runs — in that case the
 * editor is read-only and the saved option has no effect.
 *
 * @since 1.0.0
 */
class RobotsTxtEditor {

    /**
     * Option key that stores the user-edited robots.txt body.
     */
    const OPTION_KEY = 'seo_maestro_robots_txt_content';

    /**
     * Register the `robots_txt` filter override.
     *
     * Runs after SitemapRouter's priority-10 hook so we see the
     * sitemap-appended default output; when a user has saved custom
     * content we replace that output wholesale.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 20, 2 );
    }

    /**
     * Replace the default robots.txt body with the user's saved content.
     *
     * @since 1.0.0
     *
     * @param string $output    Default output assembled by WordPress and earlier filters.
     * @param int    $is_public Truthy when the site is publicly indexable.
     *
     * @return string
     */
    public function filter_robots_txt( $output, $is_public ) {
        if ( empty( $is_public ) ) {
            return $output;
        }
        if ( self::physical_file_exists() ) {
            return $output;
        }
        $custom = self::get_content();
        if ( '' === $custom ) {
            return $output;
        }
        return $custom;
    }

    /**
     * Get the currently saved custom robots.txt content.
     *
     * @since 1.0.0
     *
     * @return string Empty string when the user has not saved anything yet.
     */
    public static function get_content(): string {
        $content = get_option( self::OPTION_KEY, '' );
        return is_string( $content ) ? $content : '';
    }

    /**
     * Save user-edited robots.txt content.
     *
     * Normalises line endings and strips control characters that have no
     * place in a robots.txt file. Empty input clears the override.
     *
     * @since 1.0.0
     *
     * @param string $content Raw textarea content.
     *
     * @return string The sanitised value that was stored.
     */
    public static function save_content( $content ): string {
        $content = (string) $content;
        $content = str_replace( array( "\r\n", "\r" ), "\n", $content );
        $content = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $content );
        $content = trim( (string) $content );
        update_option( self::OPTION_KEY, $content, false );
        return $content;
    }

    /**
     * Build a suggested default robots.txt body.
     *
     * Mirrors what WordPress would emit, plus a Sitemap directive when our
     * sitemap module is active and a `Llms-Txt:` directive when the LLM
     * feature is serving `/llms.txt`. Used as the editor placeholder and
     * as the seed value when the user opens the editor for the first time.
     *
     * @since 1.0.0 Added conditional `Llms-Txt:` directive.
     *
     * @return string
     */
    public static function get_default_content(): string {
        $public = (int) get_option( 'blog_public' );

        $lines   = array();
        $lines[] = '# ' . __( 'SEO Maestro will generate robots.txt automatically.', 'seo-maestro' );
        $lines[] = 'User-Agent: *';
        if ( 0 === $public ) {
            $lines[] = 'Disallow: /';
        } else {
            $lines[] = 'Disallow: /wp-admin/';
            $lines[] = 'Allow: /wp-admin/admin-ajax.php';
        }

        if ( ! $public ) {
            return implode( "\n", $lines );
        }

        $sitemap_url = self::get_sitemap_url();
        if ( '' !== $sitemap_url ) {
            $lines[] = '';
            $lines[] = 'Sitemap: ' . $sitemap_url;
        }

        if ( LlmsTxtOutput::is_available() ) {
            $lines[] = '';
            $lines[] = '# LLM';
            $lines[] = 'Llms-Txt: ' . LlmsTxtOutput::get_llms_url();
        }

        return implode( "\n", $lines );
    }

    /**
     * Whether a physical `robots.txt` file is present at the site root.
     *
     * WordPress only renders a virtual robots.txt when no real file shadows
     * it; if one exists the editor is locked because changes would have no
     * effect until the file is removed.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function physical_file_exists(): bool {
        $path = trailingslashit( ABSPATH ) . 'robots.txt';
        return file_exists( $path );
    }

    /**
     * Site-facing robots.txt URL.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_robots_url(): string {
        return home_url( '/robots.txt' );
    }

    /**
     * URL to Settings → Reading where blog_public is toggled.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_reading_settings_url(): string {
        return admin_url( 'options-reading.php' );
    }

    /**
     * Full status payload consumed by the editor UI.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public static function get_status(): array {
        $content = self::get_content();
        return array(
            'content'              => $content,
            'default_content'      => self::get_default_content(),
            'has_custom_content'   => '' !== $content,
            'physical_file_exists' => self::physical_file_exists(),
            'is_public'            => 1 === (int) get_option( 'blog_public' ),
            'robots_url'           => self::get_robots_url(),
            'reading_settings_url' => self::get_reading_settings_url(),
        );
    }

    /**
     * Resolve the active sitemap index URL.
     *
     * Defers to the SitemapRouter convention (`/sitemap_index.xml`) so the
     * suggested default content matches what the front end actually serves.
     *
     * @since 1.0.0
     *
     * @return string Empty string when no sitemap is being served.
     */
    private static function get_sitemap_url(): string {
        return home_url( '/sitemap_index.xml' );
    }
}
