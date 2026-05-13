<?php
namespace SeoMaestro;

use SeoMaestro\Services\ModuleRegistry;

/**
 * Admin menu and asset registration for SEO Maestro.
 *
 * @since 1.0.0 Replaced the legacy admin menu with the redesigned 5-screen
 *              shell: Dashboard, Site Auditor, Modules, Titles & Settings,
 *              Status & Tools. Role Manager is folded into Titles & Settings
 *              as the Permissions sub-section (no longer a separate page).
 */
class Admin {

    /**
     * Map admin page slug to mount ID and script handle/file.
     *
     * @since 1.0.0 Added seo-maestro-site-auditor and seo-maestro-modules
     *              entries for the redesigned 5-screen app shell.
     *
     * @var array<string, array{mount_id: string, handle: string, file: string}>
     */
    private $page_apps = array(
        'seo-maestro'              => array(
            'mount_id' => 'seo-maestro-dashboard',
            'handle'   => 'seo-maestro-dashboard',
            'file'     => 'dashboard.min.js',
        ),
        'seo-maestro-onboarding'   => array(
            'mount_id' => 'seo-maestro-onboarding',
            'handle'   => 'seo-maestro-onboarding',
            'file'     => 'onboarding.min.js',
        ),
        'seo-maestro-site-auditor' => array(
            'mount_id'  => 'seo-maestro-site-auditor',
            'handle'    => 'seo-maestro-site-auditor',
            'file'      => 'site-auditor.min.js',
            'css_files' => array( 'SiteAuditor.min.css' ),
        ),
        'seo-maestro-modules'      => array(
            'mount_id' => 'seo-maestro-modules',
            'handle'   => 'seo-maestro-modules',
            'file'     => 'modules.min.js',
        ),
        'seo-maestro-status-tools' => array(
            'mount_id'  => 'seo-maestro-status-tools',
            'handle'    => 'seo-maestro-status-tools',
            'file'      => 'status-tools.min.js',
            'css_files' => array( 'status-tools.min.css', 'SiteAuditor.min.css' ),
        ),
        'seo-maestro-settings'     => array(
            'mount_id' => 'seo-maestro-settings',
            'handle'   => 'seo-maestro-settings',
            'file'     => 'settings.min.js',
        ),
    );

    /**
     * Register admin_menu and admin_enqueue_scripts hooks.
     *
     * @since 1.0.0 Replaced the React PluginSidebar enqueue with the universal Vue drawer enqueue.
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 10 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_drawer' ), 11 );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_drawer' ) );
        add_filter( 'script_loader_tag', array( $this, 'script_module_type' ), 10, 3 );
        add_action( 'admin_init', array( $this, 'maybe_redirect_to_onboarding' ) );
    }

    /**
     * Register all admin menu pages.
     *
     * @since 1.0.0 Added Site Auditor and Modules as dedicated submenu pages,
     *              renamed Settings to "Titles & Settings", and reordered the
     *              submenu to match the redesigned 5-screen app shell.
     *
     * @return void
     */
    public function register_menu(): void {
        add_menu_page(
            __( 'SEO Maestro', 'seo-maestro' ),
            __( 'SEO Maestro', 'seo-maestro' ),
            'manage_options',
            'seo-maestro',
            array( $this, 'render_app' ),
            'dashicons-chart-line',
            25
        );

        add_submenu_page(
            'seo-maestro',
            __( 'Dashboard', 'seo-maestro' ),
            __( 'Dashboard', 'seo-maestro' ),
            'manage_options',
            'seo-maestro',
            array( $this, 'render_app' )
        );

        if ( ModuleRegistry::is_enabled( 'seo-analysis' ) ) {
            add_submenu_page(
                'seo-maestro',
                __( 'Site Auditor', 'seo-maestro' ),
                __( 'Site Auditor', 'seo-maestro' ),
                'manage_options',
                'seo-maestro-site-auditor',
                array( $this, 'render_app' )
            );
        }

        add_submenu_page(
            'seo-maestro',
            __( 'Modules', 'seo-maestro' ),
            __( 'Modules', 'seo-maestro' ),
            'manage_options',
            'seo-maestro-modules',
            array( $this, 'render_app' )
        );

        add_submenu_page(
            'seo-maestro',
            __( 'Titles & Settings', 'seo-maestro' ),
            __( 'Titles & Settings', 'seo-maestro' ),
            'manage_options',
            'seo-maestro-settings',
            array( $this, 'render_app' )
        );

        if ( ModuleRegistry::is_enabled( 'seo-analysis' ) ) {
            add_submenu_page(
                'seo-maestro',
                __( 'Status & Tools', 'seo-maestro' ),
                __( 'Status & Tools', 'seo-maestro' ),
                'seo_maestro_status_tools',
                'seo-maestro-status-tools',
                array( $this, 'render_app' )
            );
        }

        // Hidden onboarding page (no parent = not in sidebar menu).
        add_submenu_page(
            null,
            __( 'SEO Maestro Setup', 'seo-maestro' ),
            '',
            'manage_options',
            'seo-maestro-onboarding',
            array( $this, 'render_app' )
        );
    }

    /**
     * Render Vue app mount point for the current admin page.
     */
    public function render_app(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only read of the admin page slug.
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
        $apps = $this->page_apps;
        $info = isset( $apps[ $page ] ) ? $apps[ $page ] : $apps['seo-maestro'];
        $id   = $info['mount_id'];
        echo '<div id="' . esc_attr( $id ) . '" class="seo-maestro-app-container"></div>';
    }

    /**
     * Enqueue the Vue app script for the current plugin admin page only.
     *
     * @since 1.0.0 Added modules flags to seoMaestroConfig so Status & Tools
     *              can gate tabs. Added currentUser so the redesigned app
     *              shell rail footer can render the user's initials and name.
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
        $path   = SEO_MAESTRO_DIR . '/assets/dist/js/' . $info['file'];

        if ( ! file_exists( $path ) ) {
            return;
        }

        wp_enqueue_script(
            $handle,
            SEO_MAESTRO_URL . 'assets/dist/js/' . $info['file'],
            array( 'wp-i18n' ),
            SEO_MAESTRO_VERSION,
            true
        );

        // Register translations for this Vue app so @wordpress/i18n strings
        // pick up JSON translation files generated by `wp i18n make-json`.
        wp_set_script_translations(
            $handle,
            'seo-maestro',
            SEO_MAESTRO_DIR . '/languages'
        );

        // Always load the design system CSS (contains CSS variables + Ant Design base styles).
        $design_system_css = SEO_MAESTRO_DIR . '/assets/dist/css/design-system.min.css';
        if ( file_exists( $design_system_css ) ) {
            wp_enqueue_style(
                'seo-maestro-design-system',
                SEO_MAESTRO_URL . 'assets/dist/css/design-system.min.css',
                array(),
                SEO_MAESTRO_VERSION
            );
        }

        // Vite may produce a shared CSS chunk when multiple entries import
        // common files (ant-design-vue reset, etc.). When emitted, enqueue it
        // before per-page CSS. Since the PR 1 redesign, design-system.min.css
        // typically absorbs the ant-design reset, so this chunk is optional.
        $shared_handle = 'seo-maestro-design-system';
        $shared_css    = SEO_MAESTRO_DIR . '/assets/dist/css/_plugin-vue_export-helper.min.css';
        if ( file_exists( $shared_css ) ) {
            wp_enqueue_style(
                'seo-maestro-shared',
                SEO_MAESTRO_URL . 'assets/dist/css/_plugin-vue_export-helper.min.css',
                array( 'seo-maestro-design-system' ),
                SEO_MAESTRO_VERSION
            );
            $shared_handle = 'seo-maestro-shared';
        }

        // Load page-specific CSS. Pages may opt in to multiple chunks via
        // `css_files`; otherwise default to one file named after the JS bundle.
        if ( isset( $info['css_files'] ) && is_array( $info['css_files'] ) ) {
            $css_files = $info['css_files'];
        } elseif ( isset( $info['css_file'] ) ) {
            $css_files = array( $info['css_file'] );
        } else {
            $css_files = array( str_replace( '.min.js', '.min.css', $info['file'] ) );
        }

        foreach ( $css_files as $idx => $css_file ) {
            $css_path = SEO_MAESTRO_DIR . '/assets/dist/css/' . $css_file;
            if ( ! file_exists( $css_path ) ) {
                continue;
            }
            wp_enqueue_style(
                $handle . '-styles-' . $idx,
                SEO_MAESTRO_URL . 'assets/dist/css/' . $css_file,
                array( $shared_handle ),
                SEO_MAESTRO_VERSION
            );
        }

        $current_user = wp_get_current_user();
        $config_data  = array(
            'nonce'            => wp_create_nonce( 'wp_rest' ),
            'restUrl'          => rest_url( 'seo-maestro/v1/' ),
            'homeUrl'          => home_url(),
            'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
            'adminUrl'         => admin_url(),
            'version'          => SEO_MAESTRO_VERSION,
            'settings'         => Settings::get_all(),
            'pluginsUrl'       => plugins_url() . '/',
            'currentUser'      => array(
                'name' => isset( $current_user->display_name ) ? (string) $current_user->display_name : '',
            ),
            'trackedPostTypes' => $this->get_tracked_post_types(),
            'modules'          => array(
                'instantIndexing' => ModuleRegistry::is_enabled( 'instant-indexing' ),
                'monitor404'      => ModuleRegistry::is_enabled( '404-monitor' ),
                'roleManager'     => ModuleRegistry::is_enabled( 'role-manager' ),
            ),
        );

        if ( 'seo-maestro-onboarding' === $page ) {
            $post_type_options = array();
            foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
                $post_type_options[] = array(
                    'value' => $pt->name,
                    'label' => $pt->label,
                );
            }
            $config_data['postTypeOptions'] = $post_type_options;
        }

        wp_localize_script( $handle, 'seoMaestroConfig', $config_data );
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
     * block editor) plus the block editor assets hook.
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

        // The Dashboard's "Pages, by score" table dispatches `seo-maestro:open`
        // from its row chips, so the drawer must load there too. Other plugin
        // admin pages have their own Vue apps and don't need the drawer.
        if ( isset( $this->page_apps[ $page ] ) && 'seo-maestro' !== $page ) {
            return;
        }

        $is_dashboard = ( 'seo-maestro' === $page );
        if ( ! $is_dashboard && ! in_array( $pagenow, self::DRAWER_SCREENS, true ) ) {
            return;
        }

        $script_path = SEO_MAESTRO_DIR . '/assets/dist/js/seo-drawer.min.js';
        if ( ! file_exists( $script_path ) ) {
            return;
        }

        // Vite extracts the drawer's <style> blocks into `main.min.css`. We do
        // NOT enqueue the shared `_plugin-vue_export-helper.min.css` here —
        // it carries ant-design-vue's global reset (`html { font-family:
        // sans-serif }`, `* { box-sizing: border-box }`, etc.) that breaks WP
        // admin styles wherever it's loaded.
        $drawer_css = SEO_MAESTRO_DIR . '/assets/dist/css/main.min.css';
        if ( file_exists( $drawer_css ) ) {
            wp_enqueue_style(
                'seo-maestro-drawer',
                SEO_MAESTRO_URL . 'assets/dist/css/main.min.css',
                array(),
                SEO_MAESTRO_VERSION
            );
            // Chip CSS only renders on post list tables; skip elsewhere.
            if ( 'edit.php' === $pagenow ) {
                wp_add_inline_style( 'seo-maestro-drawer', $this->list_chip_styles() );
            }
        }

        wp_enqueue_script(
            'seo-maestro-drawer',
            SEO_MAESTRO_URL . 'assets/dist/js/seo-drawer.min.js',
            array( 'wp-i18n' ),
            SEO_MAESTRO_VERSION,
            true
        );

        wp_set_script_translations(
            'seo-maestro-drawer',
            'seo-maestro',
            SEO_MAESTRO_DIR . '/languages'
        );

        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }

        $taxonomies = get_taxonomies( array( 'public' => true ), 'names' );

        $schema_options = array(
            array(
                'label' => __( 'None', 'seo-maestro' ),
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
            'seo-maestro-drawer',
            'seoMaestroDrawer',
            array(
                'restUrl'           => rest_url( 'seo-maestro/v1/' ),
                'nonce'             => wp_create_nonce( 'wp_rest' ),
                'allowedPostTypes'  => array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) ),
                'allowedTaxonomies' => array_values( $taxonomies ),
                'titleMax'          => 60,
                'descriptionMax'    => 160,
                'schemaTypeOptions' => $schema_options,
                'homeUrl'           => home_url( '/' ),
                'siteName'          => get_bloginfo( 'name', 'display' ),
                'i18n'              => array(
                    'SEO settings'                       => __( 'SEO settings', 'seo-maestro' ),
                    'General'                            => __( 'General', 'seo-maestro' ),
                    'Social'                             => __( 'Social', 'seo-maestro' ),
                    'Advanced'                           => __( 'Advanced', 'seo-maestro' ),
                    'Schema'                             => __( 'Schema', 'seo-maestro' ),
                    'AI'                                 => __( 'AI', 'seo-maestro' ),
                    'Save'                               => __( 'Save', 'seo-maestro' ),
                    'Close'                              => __( 'Close', 'seo-maestro' ),
                    'Edit SEO'                           => __( 'Edit SEO', 'seo-maestro' ),
                    'Post'                               => __( 'Post', 'seo-maestro' ),
                    'Term'                               => __( 'Term', 'seo-maestro' ),
                    'User'                               => __( 'User', 'seo-maestro' ),
                    'SEO Title'                          => __( 'SEO Title', 'seo-maestro' ),
                    'Meta Description'                   => __( 'Meta Description', 'seo-maestro' ),
                    'Focus Keywords'                     => __( 'Focus Keywords', 'seo-maestro' ),
                    'Facebook'                           => __( 'Facebook', 'seo-maestro' ),
                    'Twitter'                            => __( 'Twitter', 'seo-maestro' ),
                    'OG Title'                           => __( 'OG Title', 'seo-maestro' ),
                    'OG Description'                     => __( 'OG Description', 'seo-maestro' ),
                    'OG Image URL'                       => __( 'OG Image URL', 'seo-maestro' ),
                    'Twitter Title'                      => __( 'Twitter Title', 'seo-maestro' ),
                    'Twitter Description'                => __( 'Twitter Description', 'seo-maestro' ),
                    'Twitter Image URL'                  => __( 'Twitter Image URL', 'seo-maestro' ),
                    'Canonical URL'                      => __( 'Canonical URL', 'seo-maestro' ),
                    'Defaults to permalink'              => __( 'Defaults to permalink', 'seo-maestro' ),
                    'noindex — hide from search engines' => __( 'noindex — hide from search engines', 'seo-maestro' ),
                    'nofollow — don\'t follow links on this page' => __( 'nofollow — don\'t follow links on this page', 'seo-maestro' ),
                    'This page will not appear in search results.' => __( 'This page will not appear in search results.', 'seo-maestro' ),
                    'H1 Tag'                             => __( 'H1 Tag', 'seo-maestro' ),
                    'Geo Target'                         => __( 'Geo Target', 'seo-maestro' ),
                    'Mark as pillar content'             => __( 'Mark as pillar content', 'seo-maestro' ),
                    'Schema Type'                        => __( 'Schema Type', 'seo-maestro' ),
                    'JSON-LD Preview'                    => __( 'JSON-LD Preview', 'seo-maestro' ),
                    'Generate SEO copy'                  => __( 'Generate SEO copy', 'seo-maestro' ),
                    'Apply to fields'                    => __( 'Apply to fields', 'seo-maestro' ),
                    'Please enter a valid URL.'          => __( 'Please enter a valid URL.', 'seo-maestro' ),
                    'SEO data saved'                     => __( 'SEO data saved', 'seo-maestro' ),
                ),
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

        if ( get_option( 'seo_maestro_onboarding_complete' ) ) {
            return;
        }

        if ( wp_doing_ajax() ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only read of the admin page slug.
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';

        // Already on onboarding page.
        if ( 'seo-maestro-onboarding' === $page ) {
            return;
        }

        // Only redirect when visiting an SEO Maestro page.
        if ( empty( $page ) || strpos( $page, 'seo-maestro' ) !== 0 ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=seo-maestro-onboarding' ) );
        exit;
    }

    /**
     * Inline CSS for the SEO score chip rendered in post list tables.
     *
     * Kept inline (rather than a separate enqueued file) because the markup is
     * server-rendered in {@see \SeoMaestro\Admin\PostListTableColumns::render_score}
     * and the rule set is tiny; an extra HTTP request would dwarf the payload.
     *
     * @since 1.0.0
     *
     * @return string Minified CSS.
     */
    /**
     * Return the configured tracked post type slugs, sanitised and validated
     * against the registered public post types. Mirrors the resolution used
     * by REST/DashboardController and PostListTableColumns so the Dashboard's
     * "Fix" buttons always land on a real, tracked post type.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function get_tracked_post_types(): array {
        $tracked = Settings::get_raw( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $tracked ) ) {
            $tracked = array( 'post', 'page' );
        }
        $allowed  = array_keys( get_post_types( array( 'public' => true ), 'names' ) );
        $resolved = array_values( array_intersect( array_map( 'sanitize_key', $tracked ), $allowed ) );
        return ! empty( $resolved ) ? $resolved : array( 'post', 'page' );
    }

    /**
     * Return inline CSS for the post-list SEO Score chip.
     *
     * Kept inline because the chip markup is server-rendered in
     * {@see \SeoMaestro\Admin\PostListTableColumns::render_score()} and the
     * rule set is tiny; an extra HTTP request would dwarf the payload.
     *
     * @since 1.0.0
     *
     * @return string Minified CSS.
     */
    private function list_chip_styles(): string {
        return <<<'CSS'
.seo-maestro-score-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 9px 3px 4px;
    border: 1px solid transparent;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    vertical-align: middle;
    background: transparent;
    cursor: pointer;
    transition: transform 0.1s ease, box-shadow 0.1s ease;
}
button.seo-maestro-score-chip:hover {
    transform: translateY(-1px);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
}
button.seo-maestro-score-chip:focus-visible {
    outline: 2px solid #2271b1;
    outline-offset: 2px;
}
.seo-maestro-score-chip__ring {
    display: inline-grid;
    place-items: center;
}
.seo-maestro-score-chip__num {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: -0.02em;
}
.seo-maestro-score-chip__lbl {
    font-size: 11.5px;
    font-weight: 500;
    opacity: 0.92;
}
CSS;
    }

    /**
     * Add type="module" to the app script so ESM (import/export) is accepted.
     *
     * @since 1.0.0 Added the universal drawer handle to the module-type list.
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
        $module_handles[] = 'seo-maestro-drawer';
        if ( ! in_array( $handle, $module_handles, true ) ) {
            return $tag;
        }
        if ( strpos( $tag, 'type="module"' ) !== false || strpos( $tag, "type='module'" ) !== false ) {
            return $tag;
        }
        return str_replace( '<script ', '<script type="module" ', $tag );
    }
}
