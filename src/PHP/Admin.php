<?php
namespace SeoMaestro;

use SeoMaestro\Services\ModuleRegistry;

/**
 * Admin menu and asset registration for SEO Maestro.
 */
class Admin {

    /**
     * Map admin page slug to mount ID and script handle/file.
     *
     * @var array<string, array{mount_id: string, handle: string, file: string}>
     */
    private $page_apps = array(
        'seo-maestro'                  => array(
            'mount_id' => 'seo-maestro-dashboard',
            'handle'   => 'seo-maestro-dashboard',
            'file'     => 'dashboard.min.js',
        ),
        'seo-maestro-onboarding'       => array(
            'mount_id' => 'seo-maestro-onboarding',
            'handle'   => 'seo-maestro-onboarding',
            'file'     => 'onboarding.min.js',
        ),
        'seo-maestro-status-tools'     => array(
            'mount_id' => 'seo-maestro-status-tools',
            'handle'   => 'seo-maestro-status-tools',
            'file'     => 'status-tools.min.js',
            'css_file' => 'SiteAuditor.min.css',
        ),
        'seo-maestro-role-manager'     => array(
            'mount_id' => 'seo-maestro-role-manager',
            'handle'   => 'seo-maestro-role-manager',
            'file'     => 'role-manager.min.js',
        ),
        'seo-maestro-settings'         => array(
            'mount_id' => 'seo-maestro-settings',
            'handle'   => 'seo-maestro-settings',
            'file'     => 'settings.min.js',
        ),
        'seo-maestro-instant-indexing' => array(
            'mount_id' => 'seo-maestro-instant-indexing',
            'handle'   => 'seo-maestro-instant-indexing',
            'file'     => 'instant-indexing.min.js',
        ),
        'seo-maestro-404-monitor'      => array(
            'mount_id' => 'seo-maestro-404-monitor',
            'handle'   => 'seo-maestro-404-monitor',
            'file'     => 'monitor-404.min.js',
        ),
    );

    /**
     * Register admin_menu and admin_enqueue_scripts hooks.
     */
    public function register_hooks(): void {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 10 );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_panel' ) );
        add_filter( 'script_loader_tag', array( $this, 'script_module_type' ), 10, 3 );
        add_action( 'admin_init', array( $this, 'maybe_redirect_to_onboarding' ) );
    }

    /**
     * Register all admin menu pages.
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
                __( 'Status & Tools', 'seo-maestro' ),
                __( 'Status & Tools', 'seo-maestro' ),
                'seo_maestro_status_tools',
                'seo-maestro-status-tools',
                array( $this, 'render_app' )
            );
        }

        if ( ModuleRegistry::is_enabled( 'role-manager' ) ) {
            add_submenu_page(
                'seo-maestro',
                __( 'Role Manager', 'seo-maestro' ),
                __( 'Role Manager', 'seo-maestro' ),
                'seo_maestro_role_manager',
                'seo-maestro-role-manager',
                array( $this, 'render_app' )
            );
        }

        if ( ModuleRegistry::is_enabled( 'instant-indexing' ) ) {
            add_submenu_page(
                'seo-maestro',
                __( 'Instant Indexing', 'seo-maestro' ),
                __( 'Instant Indexing', 'seo-maestro' ),
                'seo_maestro_settings',
                'seo-maestro-instant-indexing',
                array( $this, 'render_app' )
            );
        }

        if ( ModuleRegistry::is_enabled( '404-monitor' ) ) {
            add_submenu_page(
                'seo-maestro',
                __( '404 Monitor', 'seo-maestro' ),
                __( '404 Monitor', 'seo-maestro' ),
                'seo_maestro_status_tools',
                'seo-maestro-404-monitor',
                array( $this, 'render_app' )
            );
        }

        add_submenu_page(
            'seo-maestro',
            __( 'Settings', 'seo-maestro' ),
            __( 'Settings', 'seo-maestro' ),
            'manage_options',
            'seo-maestro-settings',
            array( $this, 'render_app' )
        );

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
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
        $apps = $this->page_apps;
        $info = isset( $apps[ $page ] ) ? $apps[ $page ] : $apps['seo-maestro'];
        $id   = $info['mount_id'];
        echo '<div id="' . esc_attr( $id ) . '" class="seo-maestro-app-container"></div>';
    }

    /**
     * Enqueue the Vue app script for the current plugin admin page only.
     *
     * @param string $hook Current admin screen hook.
     */
    public function enqueue_assets( $hook ): void {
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
            array(),
            SEO_MAESTRO_VERSION,
            true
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

        // Load page-specific CSS.
        $css_file = isset( $info['css_file'] ) ? $info['css_file'] : str_replace( '.min.js', '.min.css', $info['file'] );
        $css_path = SEO_MAESTRO_DIR . '/assets/dist/css/' . $css_file;
        if ( file_exists( $css_path ) ) {
            wp_enqueue_style(
                $handle . '-styles',
                SEO_MAESTRO_URL . 'assets/dist/css/' . $css_file,
                array( 'seo-maestro-design-system' ),
                SEO_MAESTRO_VERSION
            );
        }

        $config_data = array(
            'nonce'      => wp_create_nonce( 'wp_rest' ),
            'restUrl'    => rest_url( 'seo-maestro/v1/' ),
            'homeUrl'    => home_url(),
            'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
            'adminUrl'   => admin_url(),
            'version'    => SEO_MAESTRO_VERSION,
            'settings'   => Settings::get_all(),
            'pluginsUrl' => plugins_url() . '/',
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
     * Enqueue Block Editor SEO panel script and localize enabled post types.
     * Only on post edit screens (post.php, post-new.php) so the Document sidebar panel loads.
     */
    public function enqueue_editor_panel(): void {
        global $pagenow;
        if ( ! in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
            return;
        }

        $script_path = SEO_MAESTRO_DIR . '/assets/dist/js/editor-seo-panel.min.js';
        if ( ! file_exists( $script_path ) ) {
            return;
        }

        // Load built CSS (includes design-system + editor-seo-panel)
        $editor_css = SEO_MAESTRO_DIR . '/assets/dist/css/index.min.css';
        if ( file_exists( $editor_css ) ) {
            wp_enqueue_style(
                'seo-maestro-editor-panel-styles',
                SEO_MAESTRO_URL . 'assets/dist/css/index.min.css',
                array( 'wp-edit-post' ),
                SEO_MAESTRO_VERSION
            );
        }

        wp_enqueue_script(
            'seo-maestro-editor-panel',
            SEO_MAESTRO_URL . 'assets/dist/js/editor-seo-panel.min.js',
            array( 'wp-element', 'wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-components', 'wp-core-data', 'wp-i18n' ),
            SEO_MAESTRO_VERSION,
            true
        );

        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }

        wp_localize_script(
            'seo-maestro-editor-panel',
            'seoMaestroEditor',
            array(
                'postTypes' => array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) ),
                'restUrl'   => rest_url( 'seo-maestro/v1/' ),
                'nonce'     => wp_create_nonce( 'wp_rest' ),
                'homeUrl'   => home_url( '/' ),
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
     * Add type="module" to the app script so ESM (import/export) is accepted.
     *
     * @param string $tag    Script tag.
     * @param string $handle Handle.
     * @param string $src    Source URL.
     * @return string
     */
    public function script_module_type( string $tag, string $handle, string $src ): string {
        $app_handles = array_column( $this->page_apps, 'handle' );
        if ( ! in_array( $handle, $app_handles, true ) ) {
            return $tag;
        }
        if ( strpos( $tag, 'type="module"' ) !== false || strpos( $tag, "type='module'" ) !== false ) {
            return $tag;
        }
        return str_replace( '<script ', '<script type="module" ', $tag );
    }
}
