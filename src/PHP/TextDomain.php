<?php
/**
 * Plugin text domain loader.
 *
 * @package StatuteSeo
 * @since   1.0.0
 */

namespace StatuteSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the PHP translations that ship in the plugin languages directory.
 *
 * WordPress loads language packs from wp-content/languages on its own. From
 * WordPress 6.7 it also finds the .mo files bundled with the plugin through
 * the Domain Path header, but the plugin supports versions before that, which
 * only find them once load_plugin_textdomain() registers the directory.
 * Script translations are registered per handle with wp_set_script_translations().
 *
 * @since 1.0.0
 */
final class TextDomain {

    /**
     * Languages directory relative to the plugins directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $relative_path;

    /**
     * Create the loader for one plugin install.
     *
     * @since 1.0.0
     *
     * @param string $relative_path Languages directory relative to the plugins directory, e.g. `statute-seo/languages`.
     */
    public function __construct( string $relative_path ) {
        $this->relative_path = $relative_path;
    }

    /**
     * Load the text domain on init.
     *
     * Priority 0 runs it before init callbacks at the default priority
     * translate their strings.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'init', array( $this, 'load' ), 0 );
    }

    /**
     * Register the plugin languages directory for the text domain.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function load(): void {
        load_plugin_textdomain( 'statute-seo', false, $this->relative_path );
    }
}
