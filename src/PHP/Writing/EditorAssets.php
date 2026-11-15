<?php
/**
 * Content AI scripts for the post editors.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\ViteManifest;
use StatuteSeo\Utils\AssetVersion;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the inline Content AI commands in the block editor, the classic editor and Elementor.
 *
 * The block editor gets the Content AI dropdown in the block toolbars; the
 * classic editor gets a Content AI button in TinyMCE (a small plugin TinyMCE
 * loads itself) and the panel it opens; the Elementor editor gets the script
 * behind the controls {@see ElementorIntegration} adds. They load only on the post edit
 * screens, for users who may use the writing features, and only when the
 * build exists. The scripts depend on the SEO drawer, which carries the
 * REST address, the nonce and the Statute Cloud context they read and hosts
 * the Connect and credits dialogs. Registered by {@see WritingModule} when
 * the Content AI writer module is on. Each script also gets the post
 * language ({@see PostLanguage}), which Translate starts with.
 *
 * @since 1.0.0
 */
class EditorAssets {

    /**
     * Script handle of the block editor commands.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BLOCK_HANDLE = 'statute-seo-writing-block-editor';

    /**
     * Script handle of the classic editor commands.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CLASSIC_HANDLE = 'statute-seo-writing-classic';

    /**
     * Script handle of the Elementor editor commands.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ELEMENTOR_HANDLE = 'statute-seo-writing-elementor';

    /**
     * Name of the TinyMCE plugin and of its button.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TINYMCE_PLUGIN = 'statute_content_ai';

    /**
     * Handle of the SEO drawer script both scripts depend on.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const DRAWER_HANDLE = 'statute-seo-drawer';

    /**
     * Build directory relative to the plugin directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const BUILD_DIR = 'assets/dist/';

    /**
     * Built TinyMCE plugin, relative to the build directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TINYMCE_SCRIPT = 'js/writing-tinymce.min.js';

    /**
     * Admin screens that edit a post.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const EDIT_SCREENS = array( 'post.php', 'post-new.php' );

    /**
     * Stylesheet enqueuer for built entries, created on first use.
     *
     * @since 1.0.0
     *
     * @var AdminStyles|null
     */
    private ?AdminStyles $styles = null;

    /**
     * Whether the classic editor script was enqueued on this request, so TinyMCE gets the button.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $classic = false;

    /**
     * Register the hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        // After the SEO drawer (priority 10 and 11): a queued script that depends on the drawer makes
        // `wp_script_is( 'statute-seo-drawer', 'enqueued' )` true, and the drawer would then skip loading.
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor' ), 20 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic' ), 20 );
        // After the SEO drawer, which the Elementor editor loads at priority 10.
        add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_elementor' ), 20 );
        add_filter( 'mce_external_plugins', array( $this, 'tinymce_plugins' ) );
        add_filter( 'mce_buttons', array( $this, 'tinymce_buttons' ) );
        add_filter( 'tiny_mce_before_init', array( $this, 'tinymce_settings' ) );
        add_filter( 'script_loader_tag', array( $this, 'module_type' ), 10, 2 );
    }

    /**
     * Enqueue the block toolbar commands in the post block editor.
     *
     * The hook also fires in the site editor and the widgets editor, which
     * have no post to write in, so the screen is checked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function enqueue_block_editor(): void {
        if ( ! $this->on_edit_screen() ) {
            return;
        }

        $this->enqueue(
            self::BLOCK_HANDLE,
            'js/writing-block-editor.min.js',
            array( self::DRAWER_HANDLE, 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-compose', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-rich-text' )
        );
    }

    /**
     * Enqueue the classic editor commands on a post screen that uses the classic editor.
     *
     * @since 1.0.0
     *
     * @param string $hook Current admin screen hook.
     *
     * @return void
     */
    public function enqueue_classic( $hook ): void {
        if ( ! in_array( $hook, self::EDIT_SCREENS, true ) || ! $this->on_edit_screen() ) {
            return;
        }
        $screen = get_current_screen();
        if ( $screen && $screen->is_block_editor() ) {
            return;
        }

        $this->classic = $this->enqueue( self::CLASSIC_HANDLE, 'js/writing-classic.min.js', array( self::DRAWER_HANDLE, 'wp-i18n' ) );
    }

    /**
     * Enqueue the Elementor commands in the Elementor editor.
     *
     * The hook is Elementor's own, so it fires only in its editor, which
     * WordPress serves from the post edit screen.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function enqueue_elementor(): void {
        if ( ! $this->on_edit_screen() ) {
            return;
        }

        $this->enqueue( self::ELEMENTOR_HANDLE, 'js/writing-elementor.min.js', array( self::DRAWER_HANDLE, 'wp-i18n' ) );
    }

    /**
     * Add the Content AI plugin to TinyMCE.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $plugins TinyMCE plugin URLs by name.
     *
     * @return array<string, string> Plugins.
     */
    public function tinymce_plugins( $plugins ): array {
        $plugins = is_array( $plugins ) ? $plugins : array();
        if ( $this->classic ) {
            $relative                        = self::BUILD_DIR . self::TINYMCE_SCRIPT;
            $plugins[ self::TINYMCE_PLUGIN ] = add_query_arg( 'ver', AssetVersion::of( $relative ), STATUTE_SEO_URL . $relative );
        }

        return $plugins;
    }

    /**
     * Add the Content AI button to the first TinyMCE toolbar row.
     *
     * @since 1.0.0
     *
     * @param string[] $buttons Buttons of the first row.
     *
     * @return string[] Buttons.
     */
    public function tinymce_buttons( $buttons ): array {
        $buttons = is_array( $buttons ) ? $buttons : array();
        if ( $this->classic ) {
            $buttons[] = self::TINYMCE_PLUGIN;
        }

        return $buttons;
    }

    /**
     * Give TinyMCE the translated label of the Content AI button.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $settings TinyMCE settings.
     *
     * @return array<string, mixed> Settings.
     */
    public function tinymce_settings( $settings ): array {
        $settings = is_array( $settings ) ? $settings : array();
        if ( $this->classic ) {
            $settings['statute_content_ai_label'] = __( 'Content AI', 'statute-seo' );
        }

        return $settings;
    }

    /**
     * Load the editor scripts as ES modules, since their builds import shared chunks.
     *
     * @since 1.0.0
     *
     * @param string $tag    Script tag.
     * @param string $handle Script handle.
     *
     * @return string Script tag.
     */
    public function module_type( $tag, $handle ): string {
        $tag = (string) $tag;
        if ( ! in_array( $handle, array( self::BLOCK_HANDLE, self::CLASSIC_HANDLE, self::ELEMENTOR_HANDLE ), true ) || false !== strpos( $tag, 'type="module"' ) ) {
            return $tag;
        }

        return str_replace( '<script ', '<script type="module" ', $tag );
    }

    /**
     * Whether this is a post edit screen and the user may use the writing features.
     *
     * @since 1.0.0
     *
     * @return bool True to load the commands.
     */
    private function on_edit_screen(): bool {
        global $pagenow;

        if ( ! in_array( $pagenow, self::EDIT_SCREENS, true ) ) {
            return false;
        }

        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Enqueue a built entry with its stylesheets, translations and the post language.
     *
     * @since 1.0.0
     *
     * @param string   $handle Script handle.
     * @param string   $entry  Built entry relative to the build directory, as the Vite manifest lists it.
     * @param string[] $deps   Script dependencies.
     *
     * @return bool True when the entry was enqueued; false when it is not built or the drawer is not loading.
     */
    private function enqueue( string $handle, string $entry, array $deps ): bool {
        $relative = self::BUILD_DIR . $entry;
        // Without the drawer the script would not print, and a TinyMCE button would do nothing.
        if ( ! wp_script_is( self::DRAWER_HANDLE, 'enqueued' ) || ! file_exists( STATUTE_SEO_DIR . '/' . $relative ) ) {
            return false;
        }

        // The editors are core screens, so ant-design-vue's global reset must not load here.
        if ( null === $this->styles ) {
            $this->styles = new AdminStyles( new ViteManifest( STATUTE_SEO_DIR . '/' . self::BUILD_DIR . 'manifest.json' ), STATUTE_SEO_DIR, STATUTE_SEO_URL );
        }
        $this->styles->enqueue_entry( $entry, array(), array( AdminStyles::SHARED_RESET_CSS ) );
        wp_enqueue_script( $handle, STATUTE_SEO_URL . $relative, $deps, AssetVersion::of( $relative ), true );
        wp_set_script_translations( $handle, 'statute-seo', STATUTE_SEO_DIR . '/languages' );
        $post = get_post();
        wp_localize_script(
            $handle,
            'statuteSeoContentAi',
            array( 'postLanguage' => ( new PostLanguage() )->code( $post ? (int) $post->ID : 0 ) )
        );

        return true;
    }
}
