<?php
namespace StatuteSeo;

use StatuteSeo\Admin\CloudScriptData;
use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\ViteManifest;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Writing\ImageHouseStyle;
use StatuteSeo\Writing\WritingModule;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Utils\AssetVersion;
use StatuteSeo\Audit\Criteria\SeoTitleLength;

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu and asset registration for Statute SEO.
 *
 * @since 1.0.0
 */
class Admin {

    /**
     * Map admin page slug to mount ID and script handle/file.
     *
     * `deps` lists script handles the page needs on top of `wp-i18n`.
     *
     * @since 1.0.0
     *
     * @var array<string, array{mount_id: string, handle: string, file: string, deps?: string[]}>
     */
    private $page_apps = array(
        'statute-seo'                => array(
            'mount_id' => 'statute-seo-dashboard',
            'handle'   => 'statute-seo-dashboard',
            'file'     => 'dashboard.min.js',
        ),
        'statute-seo-ai'             => array(
            'mount_id' => 'statute-seo-ai',
            'handle'   => 'statute-seo-ai',
            'file'     => 'ai.min.js',
        ),
        'statute-seo-onboarding'     => array(
            'mount_id' => 'statute-seo-onboarding',
            'handle'   => 'statute-seo-onboarding',
            'file'     => 'onboarding.min.js',
        ),
        'statute-seo-site-auditor'   => array(
            'mount_id' => 'statute-seo-site-auditor',
            'handle'   => 'statute-seo-site-auditor',
            'file'     => 'site-auditor.min.js',
        ),
        'statute-seo-modules'        => array(
            'mount_id' => 'statute-seo-modules',
            'handle'   => 'statute-seo-modules',
            'file'     => 'modules.min.js',
        ),
        'statute-seo-status-tools'   => array(
            'mount_id' => 'statute-seo-status-tools',
            'handle'   => 'statute-seo-status-tools',
            'file'     => 'status-tools.min.js',
        ),
        'statute-seo-settings'       => array(
            'mount_id' => 'statute-seo-settings',
            'handle'   => 'statute-seo-settings',
            'file'     => 'settings.min.js',
        ),
        'statute-seo-search-console' => array(
            'mount_id' => 'statute-seo-search-console',
            'handle'   => 'statute-seo-search-console',
            'file'     => 'search-console.min.js',
        ),
        'statute-seo-redirections'   => array(
            'mount_id' => 'statute-seo-redirections',
            'handle'   => 'statute-seo-redirections',
            'file'     => 'redirections.min.js',
            // The screen reads extensions from the global wp.hooks instance.
            'deps'     => array( 'wp-hooks' ),
        ),
    );

    /**
     * Stylesheet enqueuer for built entries, created on first use.
     *
     * @since 1.0.0
     *
     * @var AdminStyles|null
     */
    private $styles = null;

    /**
     * Register admin_menu and admin_enqueue_scripts hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 10 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_drawer' ), 11 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list_table_scores' ), 12 );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_drawer' ) );
        // The Elementor editor prints its own page, without admin_enqueue_scripts.
        add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_drawer' ) );
        add_filter( 'script_loader_tag', array( $this, 'script_module_type' ), 10, 3 );
        add_action( 'admin_init', array( $this, 'maybe_redirect_to_onboarding' ) );
    }

    /**
     * Register all admin menu pages.
     *
     * The Dashboard and Site Auditor pages need the capabilities the Role
     * Manager assigns to them, so a role given those capabilities can open
     * them without manage_options. Users with manage_options always open both
     * pages, as their REST endpoints allow. When a user lacks the Dashboard
     * capability WordPress points the top-level menu at the first page the
     * user can open.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_menu(): void {
        $dashboard_cap    = $this->page_capability( 'statute_seo_dashboard' );
        $site_auditor_cap = $this->page_capability( 'statute_seo_site_auditor' );

        add_menu_page(
            __( 'Statute SEO', 'statute-seo' ),
            __( 'Statute SEO', 'statute-seo' ),
            $dashboard_cap,
            'statute-seo',
            array( $this, 'render_app' ),
            $this->get_menu_icon(),
            25
        );

        add_submenu_page(
            'statute-seo',
            __( 'Dashboard', 'statute-seo' ),
            __( 'Dashboard', 'statute-seo' ),
            $dashboard_cap,
            'statute-seo',
            array( $this, 'render_app' )
        );

        // Always listed for the settings capability: the AI page is where the
        // site connects to Statute Cloud, so it must not depend on a module or
        // on the connection.
        add_submenu_page(
            'statute-seo',
            __( 'AI', 'statute-seo' ),
            __( 'AI', 'statute-seo' ),
            $this->ai_page_capability(),
            'statute-seo-ai',
            array( $this, 'render_app' )
        );

        if ( ModuleRegistry::is_enabled( 'seo-analysis' ) ) {
            add_submenu_page(
                'statute-seo',
                __( 'Site Auditor', 'statute-seo' ),
                __( 'Site Auditor', 'statute-seo' ),
                $site_auditor_cap,
                'statute-seo-site-auditor',
                array( $this, 'render_app' )
            );
        }

        add_submenu_page(
            'statute-seo',
            __( 'Modules', 'statute-seo' ),
            __( 'Modules', 'statute-seo' ),
            'manage_options',
            'statute-seo-modules',
            array( $this, 'render_app' )
        );

        add_submenu_page(
            'statute-seo',
            __( 'Search Console', 'statute-seo' ),
            __( 'Search Console', 'statute-seo' ),
            'manage_options',
            'statute-seo-search-console',
            array( $this, 'render_app' )
        );

        if ( ModuleRegistry::is_enabled( 'redirections' ) ) {
            add_submenu_page(
                'statute-seo',
                __( 'Redirections', 'statute-seo' ),
                __( 'Redirections', 'statute-seo' ),
                'manage_options',
                'statute-seo-redirections',
                array( $this, 'render_app' )
            );
        }

        add_submenu_page(
            'statute-seo',
            __( 'Status & Tools', 'statute-seo' ),
            __( 'Status & Tools', 'statute-seo' ),
            'statute_seo_status_tools',
            'statute-seo-status-tools',
            array( $this, 'render_app' )
        );

        add_submenu_page(
            'statute-seo',
            __( 'Settings', 'statute-seo' ),
            __( 'Settings', 'statute-seo' ),
            'manage_options',
            'statute-seo-settings',
            array( $this, 'render_app' )
        );

        // Hidden onboarding page: an empty parent keeps it out of the sidebar
        // menu. Null would reach plugin_basename() and log PHP deprecations.
        $onboarding_hook = add_submenu_page(
            '',
            __( 'Statute SEO Setup', 'statute-seo' ),
            '',
            'manage_options',
            'statute-seo-onboarding',
            array( $this, 'render_app' )
        );
        if ( is_string( $onboarding_hook ) ) {
            add_action( 'load-' . $onboarding_hook, array( $this, 'set_onboarding_title' ) );
        }
    }

    /**
     * Give the hidden setup wizard page its admin title.
     *
     * A page registered without a parent has no menu entry, so WordPress finds
     * no title for it and hands null to the admin header, which logs a PHP
     * deprecation notice. Setting the title global first avoids that.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function set_onboarding_title(): void {
        global $title;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads the admin page title from this global.
        $title = __( 'Statute SEO Setup', 'statute-seo' );
    }

    /**
     * Capability the AI page requires from the current user.
     *
     * Users with the Statute SEO settings capability open the whole page.
     * While the Content AI writer module is on, users who may write with
     * Content AI (editors and authors by default) open it too, for their own
     * Write and History tabs; the page hides the rest from them.
     *
     * @since 1.0.0
     *
     * @return string statute_seo_settings, or statute_seo_optimizer for a Content AI writer without the settings capability.
     */
    private function ai_page_capability(): string {
        if ( current_user_can( 'statute_seo_settings' ) || ! ModuleRegistry::is_enabled( WritingModule::SLUG ) ) {
            return 'statute_seo_settings';
        }

        return 'statute_seo_optimizer';
    }

    /**
     * Capability a Role Manager page requires from the current user.
     *
     * Users with manage_options keep the page even when the Role Manager took
     * its capability away from their role; everyone else needs the mapped
     * capability.
     *
     * @since 1.0.0
     *
     * @param string $mapped_cap Capability the Role Manager assigns for the page.
     *
     * @return string manage_options for site administrators, otherwise the mapped capability.
     */
    private function page_capability( string $mapped_cap ): string {
        return current_user_can( 'manage_options' ) ? 'manage_options' : $mapped_cap;
    }

    /**
     * Build the admin menu icon as a base64 SVG data URI.
     *
     * Inlining the logo SVG as a data URI lets WordPress core size it like
     * a dashicon (20px, via its `.wp-menu-image.svg` rule) instead of
     * rendering the image at its intrinsic dimensions.
     *
     * @since 1.0.0
     *
     * @return string Data URI for the menu icon, or a dashicon fallback.
     */
    private function get_menu_icon(): string {
        $icon_path = STATUTE_SEO_DIR . '/assets/images/logo/statute-seo-icon.svg';

        if ( ! is_readable( $icon_path ) ) {
            return 'dashicons-shield';
        }

        $svg = file_get_contents( $icon_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin asset, not a remote URL.

        if ( false === $svg ) {
            return 'dashicons-shield';
        }

        return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard WP menu icon embedding.
    }

    /**
     * Render Vue app mount point for the current admin page.
     */
    public function render_app(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only read of the admin page slug.
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
        $apps = $this->page_apps;
        $info = isset( $apps[ $page ] ) ? $apps[ $page ] : $apps['statute-seo'];
        $id   = $info['mount_id'];
        echo '<div id="' . esc_attr( $id ) . '" class="statute-seo-app-container"></div>';
    }

    /**
     * Enqueue the Vue app script for the current plugin admin page only.
     *
     * Fires statute_seo_admin_app_enqueued once the app script and its
     * statuteSeoConfig data are enqueued.
     *
     * @since 1.0.0
     *
     * @param string $hook Current admin screen hook.
     *
     * @return void
     */
    public function enqueue_assets( $hook ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP admin_enqueue_scripts signature.
        unset( $hook );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only read of the admin page slug.
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
        if ( ! isset( $this->page_apps[ $page ] ) ) {
            return;
        }

        $info   = $this->page_apps[ $page ];
        $handle = $info['handle'];
        $path   = STATUTE_SEO_DIR . '/assets/dist/js/' . $info['file'];

        if ( ! file_exists( $path ) ) {
            return;
        }

        wp_enqueue_script(
            $handle,
            STATUTE_SEO_URL . 'assets/dist/js/' . $info['file'],
            array_merge( array( 'wp-i18n' ), isset( $info['deps'] ) ? $info['deps'] : array() ),
            AssetVersion::of( 'assets/dist/js/' . $info['file'] ),
            true
        );

        // Register translations for this Vue app so @wordpress/i18n strings
        // pick up JSON translation files generated by `wp i18n make-json`.
        wp_set_script_translations(
            $handle,
            'statute-seo',
            STATUTE_SEO_DIR . '/languages'
        );

        // Always load the design system CSS (contains CSS variables + Ant Design base styles).
        $design_system_css = STATUTE_SEO_DIR . '/assets/dist/css/design-system.min.css';
        if ( file_exists( $design_system_css ) ) {
            wp_enqueue_style(
                'statute-seo-design-system',
                STATUTE_SEO_URL . 'assets/dist/css/design-system.min.css',
                array(),
                AssetVersion::of( 'assets/dist/css/design-system.min.css' )
            );
            wp_add_inline_style( 'statute-seo-design-system', $this->font_face_css() );
        }

        // The page CSS plus the CSS of every shared chunk the page imports
        // (the ant-design-vue reset chunk, the credits dialog, tool panels),
        // read from the Vite manifest.
        $this->styles()->enqueue_entry( 'js/' . $info['file'], array( 'statute-seo-design-system' ), array() );

        $current_user = wp_get_current_user();
        $config_data  = array(
            'nonce'            => wp_create_nonce( 'wp_rest' ),
            'restUrl'          => rest_url( 'statute-seo/v1/' ),
            'homeUrl'          => home_url(),
            'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
            'adminUrl'         => admin_url(),
            'version'          => STATUTE_SEO_VERSION,
            // Password fields are masked: roles without the settings capability
            // can open the Dashboard and Site Auditor pages.
            'settings'         => Settings::get_nested_values(),
            'pluginsUrl'       => plugins_url() . '/',
            'pluginUrl'        => STATUTE_SEO_URL,
            'currentUser'      => array(
                'name'                 => isset( $current_user->display_name ) ? (string) $current_user->display_name : '',
                // Voice profiles and custom templates need the Manage AI templates permission.
                'canManageAiTemplates' => current_user_can( 'statute_seo_ai_templates' ) || current_user_can( 'manage_options' ),
                // The AI page Overview (connection, credits, prices, AI settings) needs the settings permission.
                'canManageAi'          => current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' ),
            ),
            'trackedPostTypes' => $this->get_tracked_post_types(),
            'cloudConnected'   => ( new CredentialStore() )->is_connected(),
            'cloud'            => CloudScriptData::get(),
            // The AI page shows the Content AI History tab only when the writer module is on and the user may write.
            'canWrite'         => ModuleRegistry::is_enabled( WritingModule::SLUG ) && ( current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' ) ),
            'modules'          => array(
                'instantIndexing' => ModuleRegistry::is_enabled( 'instant-indexing' ),
                'monitor404'      => ModuleRegistry::is_enabled( '404-monitor' ),
                'roleManager'     => ModuleRegistry::is_enabled( 'role-manager' ),
                'redirections'    => ModuleRegistry::is_enabled( 'redirections' ),
                'contentWriter'   => ModuleRegistry::is_enabled( 'content-writer' ),
            ),
        );

        if ( 'statute-seo-onboarding' === $page ) {
            $post_type_options = array();
            foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
                $post_type_options[] = array(
                    'value' => $pt->name,
                    'label' => $pt->label,
                );
            }
            $config_data['postTypeOptions'] = $post_type_options;
        }

        wp_localize_script( $handle, 'statuteSeoConfig', $config_data );

        /**
         * Fires after a Statute SEO admin app script is enqueued.
         *
         * Lets another plugin load its own script on one Statute SEO screen
         * only, e.g. extensions for the Redirections screen when $page is
         * statute-seo-redirections. Make that script depend on $handle so it
         * prints after the app's statuteSeoConfig data.
         *
         * @since 1.0.0
         *
         * @param string $page   Admin page slug, e.g. statute-seo-redirections.
         * @param string $handle Script handle of the page app, e.g. statute-seo-redirections.
         */
        do_action( 'statute_seo_admin_app_enqueued', $page, $handle );
    }

    /**
     * The stylesheet enqueuer for this request.
     *
     * @since 1.0.0
     *
     * @return AdminStyles Enqueuer sharing one manifest read across every entry enqueued in this request.
     */
    private function styles(): AdminStyles {
        if ( null === $this->styles ) {
            $this->styles = new AdminStyles(
                new ViteManifest( STATUTE_SEO_DIR . '/assets/dist/manifest.json' ),
                STATUTE_SEO_DIR,
                STATUTE_SEO_URL
            );
        }

        return $this->styles;
    }

    /**
     * Screens where the universal SEO drawer is loaded.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const DRAWER_SCREENS = array( 'post.php', 'post-new.php', 'edit.php', 'edit-tags.php', 'term.php', 'users.php', 'user-edit.php', 'profile.php' );

    /**
     * Enqueue the universal SEO drawer Vue app on any screen that surfaces a
     * trigger button (post lists, term lists, user list, classic editor,
     * block editor) plus the block editor assets hook and the Elementor
     * editor, which WordPress serves from the post edit screen.
     *
     * @since 1.0.0
     *
     * @param string $hook Current admin screen hook (unused — gating uses $pagenow).
     *
     * @return void
     */
    public function enqueue_drawer( $hook = '' ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        global $pagenow;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only read of the admin page slug.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        // The Dashboard's "Pages, by score" table dispatches `statute-seo:open`
        // from its row chips, so the drawer must load there too. Other plugin
        // admin pages have their own Vue apps and don't need the drawer.
        if ( isset( $this->page_apps[ $page ] ) && 'statute-seo' !== $page ) {
            return;
        }

        $is_dashboard = ( 'statute-seo' === $page );
        if ( ! $is_dashboard && ! in_array( $pagenow, self::DRAWER_SCREENS, true ) ) {
            return;
        }

        $this->enqueue_drawer_bundle();
    }

    /**
     * Enqueue the universal SEO drawer Vue app, its styles and its data.
     *
     * Loads on any screen without checking where it is. Screens outside
     * the core ones gated by enqueue_drawer(), such as the Licensio
     * Knowledge Base apps, call it directly.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function enqueue_drawer_bundle(): void {
        $script_path = STATUTE_SEO_DIR . '/assets/dist/js/statute-seo-drawer.min.js';
        if ( ! file_exists( $script_path ) ) {
            return;
        }

        // The block editor fires both enqueue_block_editor_assets and
        // admin_enqueue_scripts on one screen; enqueue the drawer once so its
        // inline styles and localized data are not printed twice.
        if ( wp_script_is( 'statute-seo-drawer', 'enqueued' ) ) {
            return;
        }

        // Vite extracts the drawer's <style> blocks into `main.min.css` and the
        // styles of shared components (the credits dialog, tool panels) into
        // chunk CSS files listed in the manifest. We do NOT enqueue the shared
        // `_plugin-vue_export-helper.min.css` here — it carries ant-design-vue's
        // global reset (`html { font-family: sans-serif }`, `* { box-sizing:
        // border-box }`, etc.) that breaks WP admin styles wherever it's loaded.
        $css_deps = $this->styles()->enqueue_entry( 'js/statute-seo-drawer.min.js', array(), array( AdminStyles::SHARED_RESET_CSS ) );

        if ( $css_deps ) {
            // Style-only handle that prints the drawer's inline styles after
            // its CSS files.
            wp_register_style( 'statute-seo-drawer', false, $css_deps, STATUTE_SEO_VERSION );
            wp_enqueue_style( 'statute-seo-drawer' );
            wp_add_inline_style( 'statute-seo-drawer', $this->font_face_css() );
            // Chip CSS renders on every screen where ScoreChipRenderer emits
            // markup: post list, term list, user list, user-edit / profile,
            // plus the dashboard "Pages by score" rows that reuse the same
            // class names. Without this the chip falls back to browser
            // defaults — spans render inline with no gap or padding.
            wp_add_inline_style( 'statute-seo-drawer', $this->list_chip_styles() );
        }

        // Make the WordPress media library (window.wp.media) available so the
        // drawer's Social tab image picker can open it on click.
        wp_enqueue_media();

        wp_enqueue_script(
            'statute-seo-drawer',
            STATUTE_SEO_URL . 'assets/dist/js/statute-seo-drawer.min.js',
            array( 'wp-i18n' ),
            AssetVersion::of( 'assets/dist/js/statute-seo-drawer.min.js' ),
            true
        );

        wp_set_script_translations(
            'statute-seo-drawer',
            'statute-seo',
            STATUTE_SEO_DIR . '/languages'
        );

        $post_types = TrackedPostTypes::get();

        $taxonomies = get_taxonomies( array( 'public' => true ), 'names' );

        $schema_options = array(
            array(
                'label' => __( 'None', 'statute-seo' ),
                'value' => '',
            ),
            array(
                'label' => 'Article',
                'value' => 'Article',
            ),
            array(
                'label' => 'NewsArticle',
                'value' => 'NewsArticle',
            ),
            array(
                'label' => 'BlogPosting',
                'value' => 'BlogPosting',
            ),
            array(
                'label' => 'Product',
                'value' => 'Product',
            ),
            array(
                'label' => 'FAQPage',
                'value' => 'FAQPage',
            ),
            array(
                'label' => 'HowTo',
                'value' => 'HowTo',
            ),
            array(
                'label' => 'Recipe',
                'value' => 'Recipe',
            ),
            array(
                'label' => 'Event',
                'value' => 'Event',
            ),
            array(
                'label' => 'LocalBusiness',
                'value' => 'LocalBusiness',
            ),
            array(
                'label' => 'Person',
                'value' => 'Person',
            ),
            array(
                'label' => 'Organization',
                'value' => 'Organization',
            ),
            array(
                'label' => 'WebPage',
                'value' => 'WebPage',
            ),
        );

        wp_localize_script(
            'statute-seo-drawer',
            'statuteSeoDrawer',
            array(
                'restUrl'           => rest_url( 'statute-seo/v1/' ),
                'mediaUrl'          => rest_url( 'wp/v2/media' ),
                'nonce'             => wp_create_nonce( 'wp_rest' ),
                'allowedPostTypes'  => array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) ),
                'allowedTaxonomies' => array_values( $taxonomies ),
                'titleMin'          => SeoTitleLength::MIN_LENGTH,
                'titleMax'          => SeoTitleLength::MAX_LENGTH,
                'descriptionMax'    => 160,
                'schemaTypeOptions' => $schema_options,
                'homeUrl'           => home_url( '/' ),
                'siteName'          => get_bloginfo( 'name', 'display' ),
                'tagline'           => get_bloginfo( 'description', 'display' ),
                'separator'         => (string) Settings::get( 'titles', 'title_separator', '-' ),
                'cloud'             => CloudScriptData::get(),
                // The redirect routes need manage_options, so editors do not get the drawer's Redirects card.
                'canRedirect'       => ModuleRegistry::is_enabled( 'redirections' ) && current_user_can( 'manage_options' ),
                // The Write tab needs the module and the same capability the writing routes check.
                'canWrite'          => ModuleRegistry::is_enabled( 'content-writer' ) && ( current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' ) ),
                'canUploadFiles'    => current_user_can( 'upload_files' ),
                // The AI image tools start from the house style, which editors may not read from the settings.
                'imageStyle'        => ( new ImageHouseStyle() )->style(),
                'i18n'              => array(
                    'SEO settings'                       => __( 'SEO settings', 'statute-seo' ),
                    'General'                            => __( 'General', 'statute-seo' ),
                    'Social'                             => __( 'Social', 'statute-seo' ),
                    'Advanced'                           => __( 'Advanced', 'statute-seo' ),
                    'Schema'                             => __( 'Schema', 'statute-seo' ),
                    'AI'                                 => __( 'AI', 'statute-seo' ),
                    'Save'                               => __( 'Save', 'statute-seo' ),
                    'Close'                              => __( 'Close', 'statute-seo' ),
                    'Edit SEO'                           => __( 'Edit SEO', 'statute-seo' ),
                    'Post'                               => __( 'Post', 'statute-seo' ),
                    'Term'                               => __( 'Term', 'statute-seo' ),
                    'User'                               => __( 'User', 'statute-seo' ),
                    'SEO Title'                          => __( 'SEO Title', 'statute-seo' ),
                    'Meta Description'                   => __( 'Meta Description', 'statute-seo' ),
                    'Focus Keywords'                     => __( 'Focus Keywords', 'statute-seo' ),
                    'Facebook'                           => __( 'Facebook', 'statute-seo' ),
                    'Twitter'                            => __( 'Twitter', 'statute-seo' ),
                    'OG Title'                           => __( 'OG Title', 'statute-seo' ),
                    'OG Description'                     => __( 'OG Description', 'statute-seo' ),
                    'OG Image URL'                       => __( 'OG Image URL', 'statute-seo' ),
                    'Twitter Title'                      => __( 'Twitter Title', 'statute-seo' ),
                    'Twitter Description'                => __( 'Twitter Description', 'statute-seo' ),
                    'Twitter Image URL'                  => __( 'Twitter Image URL', 'statute-seo' ),
                    'Canonical URL'                      => __( 'Canonical URL', 'statute-seo' ),
                    'Defaults to permalink'              => __( 'Defaults to permalink', 'statute-seo' ),
                    'noindex — hide from search engines' => __( 'noindex — hide from search engines', 'statute-seo' ),
                    'nofollow — don\'t follow links on this page' => __( 'nofollow — don\'t follow links on this page', 'statute-seo' ),
                    'This page will not appear in search results.' => __( 'This page will not appear in search results.', 'statute-seo' ),
                    'Mark as pillar content'             => __( 'Mark as pillar content', 'statute-seo' ),
                    'Schema Type'                        => __( 'Schema Type', 'statute-seo' ),
                    'JSON-LD Preview'                    => __( 'JSON-LD Preview', 'statute-seo' ),
                    'Generate SEO copy'                  => __( 'Generate SEO copy', 'statute-seo' ),
                    'Apply to fields'                    => __( 'Apply to fields', 'statute-seo' ),
                    'Please enter a valid URL.'          => __( 'Please enter a valid URL.', 'statute-seo' ),
                    'SEO data saved'                     => __( 'SEO data saved', 'statute-seo' ),
                ),
            )
        );
    }

    /**
     * Enqueue the list-table score hydration entry on the Posts/Pages list.
     *
     * The Posts list table emits a placeholder span for every row's SEO Score
     * cell; this script batches the un-scored IDs into a single POST to
     * `/statute-seo/v1/checks/page` and rebuilds the {@see ScoreChipRenderer}
     * markup in place as the response arrives. Gated to `edit.php` for any
     * post type tracked via the optimization settings, so we don't bundle it
     * on screens that have no placeholders to hydrate.
     *
     * @since 1.0.0
     *
     * @param string $hook Current admin screen hook.
     *
     * @return void
     */
    public function enqueue_list_table_scores( string $hook ): void {
        if ( 'edit.php' !== $hook ) {
            return;
        }

        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || empty( $screen->post_type ) ) {
            return;
        }

        $tracked = $this->get_tracked_post_types();
        if ( ! in_array( $screen->post_type, $tracked, true ) ) {
            return;
        }

        $script_path = STATUTE_SEO_DIR . '/assets/dist/js/list-table-scores.min.js';
        if ( ! file_exists( $script_path ) ) {
            return;
        }

        wp_enqueue_script(
            'statute-seo-list-table-scores',
            STATUTE_SEO_URL . 'assets/dist/js/list-table-scores.min.js',
            array( 'wp-i18n' ),
            AssetVersion::of( 'assets/dist/js/list-table-scores.min.js' ),
            true
        );

        wp_set_script_translations(
            'statute-seo-list-table-scores',
            'statute-seo',
            STATUTE_SEO_DIR . '/languages'
        );

        wp_localize_script(
            'statute-seo-list-table-scores',
            'statuteSeoLazyChecks',
            array(
                'restUrl'    => rest_url( 'statute-seo/v1/' ),
                'nonce'      => wp_create_nonce( 'wp_rest' ),
                'batchSize'  => 40,
                // Only let the client poll bulk-status when a run is recorded for
                // this user, so idle list-table loads issue no extra request.
                'bulkActive' => (bool) get_transient( BulkProgress::TRANSIENT_PREFIX . get_current_user_id() ),
            )
        );
    }

    /**
     * Redirect first-time admins to the onboarding wizard.
     */
    public function maybe_redirect_to_onboarding(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( get_option( 'statute_seo_onboarding_complete' ) ) {
            return;
        }

        if ( wp_doing_ajax() ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only read of the admin page slug.
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';

        // Already on onboarding page.
        if ( 'statute-seo-onboarding' === $page ) {
            return;
        }

        // Only redirect when visiting an Statute SEO page.
        if ( empty( $page ) || strpos( $page, 'statute-seo' ) !== 0 ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=statute-seo-onboarding' ) );
        exit;
    }

    /**
     * Inline CSS for the SEO score chip rendered in post list tables.
     *
     * Kept inline (rather than a separate enqueued file) because the markup is
     * server-rendered in {@see \StatuteSeo\Admin\PostListTableColumns::render_score}
     * and the rule set is tiny; an extra HTTP request would dwarf the payload.
     *
     * @since 1.0.0
     *
     * @return string Minified CSS.
     */
    /**
     * Return the tracked post type slugs that are registered on this site, so
     * the Dashboard's "Fix" buttons always land on a real, tracked post type.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function get_tracked_post_types(): array {
        return TrackedPostTypes::get();
    }

    /**
     * Build the @font-face CSS block for self-hosted Statute SEO fonts.
     *
     * Emits @font-face declarations with absolute URLs resolved via
     * STATUTE_SEO_URL so the WOFF2 files load correctly regardless of CDN
     * rewrites or plugin install path. Injected via wp_add_inline_style()
     * onto the design-system + drawer stylesheet handles.
     *
     * Three families are bundled (Latin subset, weights per the design system):
     *   - Playfair Display 500/500-italic/600/700  — display headings
     *   - Inter 400/500/600/700                    — body text
     *   - JetBrains Mono 400/500/600               — numbers + code
     *
     * @since 1.0.0
     *
     * @return string Complete @font-face CSS, ready to inject.
     */
    private function font_face_css(): string {
        $base  = STATUTE_SEO_URL . 'assets/fonts/';
        $faces = array(
            array( 'Playfair Display', 500, 'normal', 'playfair-display-500.woff2' ),
            array( 'Playfair Display', 500, 'italic', 'playfair-display-500-italic.woff2' ),
            array( 'Playfair Display', 600, 'normal', 'playfair-display-600.woff2' ),
            array( 'Playfair Display', 700, 'normal', 'playfair-display-700.woff2' ),
            array( 'Inter', 400, 'normal', 'inter-400.woff2' ),
            array( 'Inter', 500, 'normal', 'inter-500.woff2' ),
            array( 'Inter', 600, 'normal', 'inter-600.woff2' ),
            array( 'Inter', 700, 'normal', 'inter-700.woff2' ),
            array( 'JetBrains Mono', 400, 'normal', 'jetbrains-mono-400.woff2' ),
            array( 'JetBrains Mono', 500, 'normal', 'jetbrains-mono-500.woff2' ),
            array( 'JetBrains Mono', 600, 'normal', 'jetbrains-mono-600.woff2' ),
        );

        $css = '';
        foreach ( $faces as $face ) {
            list( $family, $weight, $style, $file ) = $face;
            $css                                   .= sprintf(
                "@font-face{font-family:'%s';font-style:%s;font-weight:%d;font-display:swap;src:url(%s) format('woff2')}",
                $family,
                $style,
                $weight,
                esc_url_raw( $base . $file )
            );
        }

        return $css;
    }

    /**
     * Return inline CSS for the post-list SEO Score chip.
     *
     * Kept inline because the chip markup is server-rendered in
     * {@see \StatuteSeo\Admin\PostListTableColumns::render_score()} and the
     * rule set is tiny; an extra HTTP request would dwarf the payload.
     *
     * @since 1.0.0
     *
     * @return string Minified CSS.
     */
    private function list_chip_styles(): string {
        return <<<'CSS'
.statute-seo-score-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 10px 3px 5px;
    margin: 0;
    border: 1px solid transparent;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    vertical-align: middle;
    background: transparent;
    cursor: pointer;
    text-decoration: none;
    box-sizing: border-box;
    transition: transform 0.1s ease, box-shadow 0.1s ease;
}
button.statute-seo-score-chip:hover {
    transform: translateY(-1px);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
}
button.statute-seo-score-chip:focus-visible {
    outline: 2px solid #2271b1;
    outline-offset: 2px;
}
.statute-seo-score-chip__ring {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 18px;
    width: 18px;
    height: 18px;
    line-height: 0;
}
.statute-seo-score-chip__ring svg {
    display: block;
    width: 16px;
    height: 16px;
    overflow: visible;
}
.statute-seo-score-chip__num {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: -0.02em;
    min-width: 1.5em;
    text-align: right;
    font-variant-numeric: tabular-nums;
}
.statute-seo-score-chip__lbl {
    font-size: 11.5px;
    font-weight: 500;
    opacity: 0.92;
}
CSS;
    }

    /**
     * Add type="module" to the app script so ESM (import/export) is accepted.
     *
     * @since 1.0.0
     *
     * @param string $tag    Script tag.
     * @param string $handle Handle.
     * @param string $src    Source URL.
     *
     * @return string
     */
    public function script_module_type( string $tag, string $handle, string $src ): string {
        unset( $src );
        $module_handles   = array_column( $this->page_apps, 'handle' );
        $module_handles[] = 'statute-seo-drawer';
        $module_handles[] = 'statute-seo-list-table-scores';
        if ( ! in_array( $handle, $module_handles, true ) ) {
            return $tag;
        }
        if ( strpos( $tag, 'type="module"' ) !== false || strpos( $tag, "type='module'" ) !== false ) {
            return $tag;
        }
        return str_replace( '<script ', '<script type="module" ', $tag );
    }
}
