<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Utils\SiteRoot;

/**
 * Robots.txt editor.
 *
 * Owns the user-editable body of the `/robots.txt` virtual response. The
 * saved content takes the place of the base block WordPress core builds;
 * lines other plugins add through the `robots_txt` filter (WooCommerce, the
 * sitemap and llms.txt directives) are still added to it.
 * When a physical `robots.txt` file is present on disk, WordPress short-circuits
 * its own handler and the `robots_txt` filter never runs — in that case the
 * editor is read-only and the saved option has no effect.
 *
 * @since 1.0.0
 */
class RobotsTxtEditor {

    /**
     * Option key that stores the user-edited robots.txt body.
     *
     * @since 1.0.0
     */
    const OPTION_KEY = 'statute_seo_robots_txt_content';

    /**
     * Whether the saved content is skipped while the suggestion is built.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private static $bypass = false;

    /**
     * Register the `robots_txt` filters.
     *
     * The saved content goes in first, in place of the core base block, so
     * every other `robots_txt` filter adds its lines to it as it would to the
     * core output. A last pass drops the lines that the saved content already
     * has, such as the Sitemap line kept from the suggestion.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 0, 2 );
        add_filter( 'robots_txt', array( $this, 'remove_duplicate_lines' ), PHP_INT_MAX, 2 );
    }

    /**
     * Replace the core base robots.txt block with the user's saved content.
     *
     * User-agent lines are written the way core writes them (`User-agent: *`),
     * whatever case the saved content uses, so filters that look for that
     * exact line (WooCommerce) add their rules to the saved group instead of
     * starting a second one.
     *
     * @since 1.0.0
     *
     * @param string $output    Base output assembled by WordPress core.
     * @param int    $is_public Truthy when the site is publicly indexable.
     *
     * @return string
     */
    public function filter_robots_txt( $output, $is_public ) {
        if ( ! self::applies( $is_public ) ) {
            return $output;
        }
        return preg_replace( '/^[ \t]*user-agent[ \t]*:[ \t]*(.*?)[ \t]*$/mi', 'User-agent: $1', self::get_content() ) . "\n";
    }

    /**
     * Drop lines that repeat a line of the same group.
     *
     * Only runs when saved content is in use. Rule lines are compared within
     * their user-agent group, so the same Disallow line under two different
     * user agents is kept. Blank lines are kept, with runs of them collapsed
     * to one.
     *
     * @since 1.0.0
     *
     * @param string $output    Final robots.txt output.
     * @param int    $is_public Truthy when the site is publicly indexable.
     *
     * @return string
     */
    public function remove_duplicate_lines( $output, $is_public ) {
        if ( ! self::applies( $is_public ) ) {
            return $output;
        }

        $group     = '';
        $in_agents = false;
        $seen      = array();
        $lines     = array();
        foreach ( preg_split( '/\r\n|\r|\n/', (string) $output ) as $line ) {
            $trimmed = trim( $line );
            if ( '' === $trimmed ) {
                $lines[] = '';
                continue;
            }
            if ( preg_match( '/^user-agent\s*:/i', $trimmed ) ) {
                if ( ! $in_agents ) {
                    $group     = '';
                    $in_agents = true;
                }
                $group  .= strtolower( $trimmed ) . "\n";
                $lines[] = $line;
                continue;
            }
            $in_agents = false;
            $key       = $group . $trimmed;
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $lines[]      = $line;
        }

        return trim( (string) preg_replace( '/\n{3,}/', "\n\n", implode( "\n", $lines ) ) ) . "\n";
    }

    /**
     * Whether the saved content is served for this robots.txt request.
     *
     * @since 1.0.0
     *
     * @param int $is_public Truthy when the site is publicly indexable.
     *
     * @return bool
     */
    private static function applies( $is_public ): bool {
        return ! self::$bypass && ! empty( $is_public ) && ! self::physical_file_exists() && '' !== self::get_content();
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
     * Runs the core base block through the `robots_txt` filters with the
     * saved content skipped, so the suggestion holds the lines other plugins
     * add (WooCommerce, the sitemap and llms.txt directives). Used as the
     * editor placeholder and as the seed value when the user opens the
     * editor for the first time.
     *
     * @since 1.0.0
     *
     * @return string Suggested robots.txt content.
     */
    public static function get_default_content(): string {
        $public = (bool) get_option( 'blog_public' );
        $base   = "User-agent: *\n";
        $base  .= 'Disallow: ' . wp_parse_url( admin_url(), PHP_URL_PATH ) . "\n";
        $base  .= 'Allow: ' . wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH ) . "\n";

        self::$bypass = true;
        /** This filter is documented in wp-includes/functions.php */
        $output       = (string) apply_filters( 'robots_txt', $base, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core robots.txt filter, applied to preview what core and other plugins add.
        self::$bypass = false;

        $output = str_replace( array( "\r\n", "\r" ), "\n", $output );
        $output = trim( (string) preg_replace( '/\n{3,}/', "\n\n", $output ) );

        return '# ' . __( 'Statute SEO will generate robots.txt automatically.', 'statute-seo' ) . "\n" . $output;
    }

    /**
     * Whether a physical `robots.txt` file is present at the site root.
     *
     * WordPress only renders a virtual robots.txt when no real file shadows
     * it; if one exists the editor is locked because changes would have no
     * effect until the file is removed. The site root is the folder the home
     * URL serves, which is not ABSPATH when WordPress lives in a subdirectory.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function physical_file_exists(): bool {
        $path = SiteRoot::path() . 'robots.txt';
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
}
