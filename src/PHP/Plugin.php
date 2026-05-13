<?php
namespace StatuteSeo;

use StatuteSeo\Admin\BulkActions;
use StatuteSeo\Admin\ClassicEditorTrigger;
use StatuteSeo\Admin\PostListFilters;
use StatuteSeo\Admin\PostListTableColumns;
use StatuteSeo\Admin\TermListTableColumns;
use StatuteSeo\Admin\UserListTableColumns;
use StatuteSeo\Meta\MetaFields;
use StatuteSeo\REST\ContentController;
use StatuteSeo\REST\PostSettingsController;
use StatuteSeo\REST\TermSettingsController;
use StatuteSeo\REST\UserSettingsController;
use StatuteSeo\REST\DashboardController;
use StatuteSeo\REST\ImportExportController;
use StatuteSeo\REST\LogsController;
use StatuteSeo\REST\MigrationController;
use StatuteSeo\REST\RobotsTxtController;
use StatuteSeo\REST\RoleManagerController;
use StatuteSeo\REST\SettingsController;
use StatuteSeo\REST\ScheduledActionsController;
use StatuteSeo\REST\SiteAuditController;
use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\Connector;
use StatuteSeo\Services\MigrationService;
use StatuteSeo\Jobs\HourlyMaintenanceJob;
use StatuteSeo\Jobs\IndexNowBatchSubmitJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\MigratePluginDataJob;
use StatuteSeo\Jobs\RecordScoreSnapshotJob;
use StatuteSeo\Jobs\RetryHandler;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Jobs\SiteAuditBatchJob;
use StatuteSeo\Frontend\MetaOutput;
use StatuteSeo\Frontend\OpenGraphOutput;
use StatuteSeo\Frontend\TwitterCardOutput;
use StatuteSeo\Frontend\SchemaOutput;
use StatuteSeo\Frontend\RobotsOutput;
use StatuteSeo\Frontend\RobotsTxtEditor;
use StatuteSeo\Frontend\RssOutput;
use StatuteSeo\Frontend\Breadcrumbs;
use StatuteSeo\Frontend\LinkModifier;
use StatuteSeo\Frontend\LinkCounter;
use StatuteSeo\Frontend\AcfIntegration;
use StatuteSeo\Frontend\Amp;
use StatuteSeo\Frontend\BbPress;
use StatuteSeo\Frontend\BuddyPress;
use StatuteSeo\Frontend\WebStories;
use StatuteSeo\Frontend\WooCommerce;
use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Frontend\LocalSeo;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\Frontend\ImageSeo;
use StatuteSeo\Frontend\CategoryBase;
use StatuteSeo\Frontend\CrawlOptimization;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Frontend\IndexNowKeyFile;
use StatuteSeo\REST\InstantIndexingController;
use StatuteSeo\REST\Monitor404Controller;
use StatuteSeo\REST\ModulesController;
use StatuteSeo\REST\RealtimeController;
use StatuteSeo\Services\IndexNowService;
use StatuteSeo\Sitemap\SitemapRouter;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Utils\Logger;
use Throwable;
use WP_Post;

/**
 * Main plugin orchestrator.
 */
class Plugin {

    /**
     * Singleton instance.
     *
     * @var Plugin|null
     */
    private static $instance = null;

    /**
     * Post IDs to queue for audit after response is sent (shutdown).
     *
     * @var array<int>
     */
    private static $pending_audit_post_ids = array();

    /**
     * Statute Cloud connector (OAuth, webhook, API client).
     *
     * @since 1.0.0 Added as part of Phase B cloud connector.
     *
     * @var Connector
     */
    private Connector $cloud_connector;

    /**
     * Per-post on-site audit engine.
     *
     * @since 1.0.0 Replaced the deleted AuditService with the redesigned AuditEngine.
     *
     * @var AuditEngine
     */
    private $audit_service;

    /**
     * Migration from other SEO plugins.
     *
     * @var MigrationService
     */
    private $migration_service;

    /**
     * Get the plugin singleton.
     *
     * @return Plugin
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Bootstrap services and meta registration.
     */
    public function boot(): void {
        $this->initialize_services();
        MetaFields::register();
        $this->run_module_migrations();
    }

    /**
     * Slugs of modules added after release that should be auto-enabled for
     * existing installs (those with any module already enabled).
     *
     * Append new slugs here when you add a module that ships an admin submenu;
     * the marker option `statute_seo_module_migrations` records which slugs
     * have been processed so each migration runs at most once.
     *
     * @var array<int, string>
     */
    private const MODULE_MIGRATIONS = array( 'seo-analysis' );

    /**
     * One-shot migrations for modules that were added after release.
     *
     * Without this, an existing install that introduces a new module slug
     * (e.g. `seo-analysis` for the Status & Tools page) would silently lose
     * access to its admin submenu until the user finds it in the Modules UI.
     *
     * @return void
     */
    private function run_module_migrations(): void {
        $migrated = get_option( 'statute_seo_module_migrations', array() );
        if ( ! is_array( $migrated ) ) {
            $migrated = array();
        }

        $pending = array_diff( self::MODULE_MIGRATIONS, $migrated );
        if ( empty( $pending ) ) {
            return;
        }

        $existing_install = ! empty( ModuleRegistry::get_enabled() );

        foreach ( $pending as $slug ) {
            if ( $existing_install && ! ModuleRegistry::is_enabled( $slug ) ) {
                ModuleRegistry::toggle( $slug, true );
            }
            $migrated[] = $slug;
        }

        // Autoload so subsequent requests skip the DB hit when checking the marker.
        update_option( 'statute_seo_module_migrations', $migrated, true );
    }

    /**
     * Register action and filter hooks.
     */
    public function register_hooks(): void {
        if ( is_admin() ) {
            $admin = new Admin();
            $admin->register_hooks();

            $list_table_columns = new PostListTableColumns();
            $list_table_columns->register_hooks();
            $list_table_filters = new PostListFilters();
            $list_table_filters->register_hooks();
            $term_list_columns = new TermListTableColumns();
            $term_list_columns->register_hooks();
            $user_list_columns = new UserListTableColumns();
            $user_list_columns->register_hooks();
            $classic_trigger = new ClassicEditorTrigger();
            $classic_trigger->register_hooks();
            $bulk_actions = new BulkActions();
            $bulk_actions->register_hooks();
        }

        // Frontend meta output (runs on frontend, not just admin).
        $meta_output = new MetaOutput();
        $meta_output->register_hooks();

        $og_output = new OpenGraphOutput();
        $og_output->register_hooks();

        $twitter_output = new TwitterCardOutput();
        $twitter_output->register_hooks();

        $schema_output = new SchemaOutput();
        $schema_output->register_hooks();

        $robots_output = new RobotsOutput();
        $robots_output->register_hooks();

        $rss_output = new RssOutput();
        $rss_output->register_hooks();

        $breadcrumbs = new Breadcrumbs();
        $breadcrumbs->register_hooks();

        $link_modifier = new LinkModifier();
        $link_modifier->register_hooks();

        $category_base = new CategoryBase();
        $category_base->register_hooks();

        $crawl_optimization = new CrawlOptimization();
        $crawl_optimization->register_hooks();

        if ( ModuleRegistry::is_enabled( 'image-seo' ) ) {
            $image_seo = new ImageSeo();
            $image_seo->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( 'link-counter' ) ) {
            $link_counter = new LinkCounter();
            $link_counter->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( 'acf' ) ) {
            $acf_integration = new AcfIntegration();
            $acf_integration->register_hooks();
        }

        // Despite the name, Amp is also responsible for firing the central
        // `statute_seo_head` action on every `wp_head` — gating it would
        // silence all SEO output, not just AMP-specific tags.
        $amp = new Amp();
        $amp->register_hooks();

        if ( ModuleRegistry::is_enabled( 'bbpress' ) ) {
            $bbpress = new BbPress();
            $bbpress->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( 'buddypress' ) ) {
            $buddypress = new BuddyPress();
            $buddypress->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( 'web-stories' ) ) {
            $web_stories = new WebStories();
            $web_stories->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( 'woocommerce' ) ) {
            $woocommerce = new WooCommerce();
            $woocommerce->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( 'rich-snippet' ) ) {
            $rich_snippet = new RichSnippet();
            $rich_snippet->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( 'local-seo' ) ) {
            $local_seo = new LocalSeo();
            $local_seo->register_hooks();
        }

        if ( ModuleRegistry::is_enabled( '404-monitor' ) ) {
            $monitor_404 = new Monitor404();
            $monitor_404->register_hooks();
        }

        // LLM txt output (runs on frontend, not just admin).
        $llms_txt_output = new LlmsTxtOutput();
        $llms_txt_output->register_hooks();

        // IndexNow key file (runs on frontend, not just admin).
        if ( ModuleRegistry::is_enabled( 'instant-indexing' ) ) {
            $indexnow_key_file = new IndexNowKeyFile();
            $indexnow_key_file->register_hooks();
        }

        // XML Sitemap (runs on frontend, not just admin).
        if ( ModuleRegistry::is_enabled( 'sitemap' ) ) {
            $sitemap_router = new SitemapRouter();
            $sitemap_router->register_hooks();
        }

        // User-editable robots.txt body. Runs unconditionally so the editor's
        // saved content takes effect even when the sitemap module is off.
        $robots_txt_editor = new RobotsTxtEditor();
        $robots_txt_editor->register_hooks();

        add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
        add_action( 'save_post', array( $this, 'on_post_save' ), 20, 2 );

        // Cloud connector (OAuth, webhook receiver, admin REST routes).
        $this->cloud_connector->register_hooks();

        // Background job handlers — every job's hook is bound by JobDispatcher::register().
        JobDispatcher::register( new RunAuditJob() );
        JobDispatcher::register( new SiteAuditBatchJob() );
        JobDispatcher::register( new MigratePluginDataJob() );
        JobDispatcher::register( new IndexNowBatchSubmitJob() );
        JobDispatcher::register( new RecordScoreSnapshotJob() );
        JobDispatcher::register( new HourlyMaintenanceJob() );
        ( new RetryHandler() )->register();

        // IndexNow auto-submit on post status transition.
        add_action( 'transition_post_status', array( $this, 'on_post_status_transition' ), 10, 3 );
    }

    /**
     * Register REST API controllers.
     */
    public function register_rest_routes(): void {
        $controllers = array(
            new SettingsController(),
            new ContentController(),
            new PostSettingsController(),
            new TermSettingsController(),
            new UserSettingsController(),
            new MigrationController(),
            new DashboardController(),
            new LogsController(),
            new RoleManagerController(),
            new SiteAuditController(),
            new ScheduledActionsController(),
            new InstantIndexingController(),
            new Monitor404Controller(),
            new ModulesController(),
            new RealtimeController(),
            new RobotsTxtController(),
            new ImportExportController(),
        );
        foreach ( $controllers as $controller ) {
            if ( method_exists( $controller, 'register_routes' ) ) {
                $controller->register_routes();
            }
        }
    }

    /**
     * Instantiate service classes.
     *
     * @since 1.0.0 Replaced OpenAIService with Cloud\Connector.
     *
     * @return void
     */
    private function initialize_services(): void {
        $this->cloud_connector   = new Connector();
        $this->audit_service     = new AuditEngine();
        $this->migration_service = new MigrationService();
    }

    /**
     * Get the Statute Cloud API client.
     *
     * @since 1.0.0 Added as part of Phase B cloud connector.
     *
     * @return ApiClient The cloud API client.
     */
    public function get_cloud_api(): ApiClient {
        return $this->cloud_connector->get_api_client();
    }

    /**
     * Get the on-site audit engine.
     *
     * @since 1.0.0 Returns AuditEngine (replaces deleted AuditService).
     *
     * @return AuditEngine Audit engine instance.
     */
    public function get_audit_engine(): AuditEngine {
        return $this->audit_service;
    }

    /**
     * Backwards-compatible accessor for the audit engine.
     *
     * @since 1.0.0
     *
     * @return AuditEngine Audit engine instance.
     */
    public function get_audit_service(): AuditEngine {
        return $this->audit_service;
    }

    /**
     * Get migration service instance.
     *
     * @return MigrationService
     */
    public function get_migration_service() {
        return $this->migration_service;
    }

    /**
     * Queue on-site audit on post save (deferred to shutdown).
     *
     * @since 1.0.0 Removed optimize-on-save path; AI optimization now goes
     *              through Statute Cloud and cannot be triggered automatically
     *              on save without user consent and cloud credits.
     *
     * @param int          $post_id Post ID.
     * @param WP_Post|null $post    Post object (null if deleted).
     *
     * @return void
     */
    public function on_post_save( $post_id, $post ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post ) {
            return;
        }
        $types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $types ) ) {
            $types = array( 'post', 'page' );
        }
        if ( ! in_array( $post->post_type, $types, true ) ) {
            return;
        }

        // Defer audit to shutdown so the save response is sent first.
        self::$pending_audit_post_ids[] = $post_id;
        if ( ! has_action( 'shutdown', array( self::class, 'flush_pending_post_actions' ) ) ) {
            add_action( 'shutdown', array( self::class, 'flush_pending_post_actions' ), 0 );
        }
    }

    /**
     * Drain the pending audit batch collected during this request.
     *
     * Runs on the `shutdown` hook (registered lazily in `on_post_save`) so
     * the post-save response is already on its way to the browser before we
     * dispatch any background work.
     *
     * @since 1.0.0 Migrated to JobDispatcher; transient dedup removed (AS handles it).
     *
     * @return void
     */
    public static function flush_pending_post_actions(): void {
        $audit_ids                    = self::$pending_audit_post_ids;
        self::$pending_audit_post_ids = array();

        $audit_ids = array_unique( array_map( 'intval', $audit_ids ) );
        foreach ( $audit_ids as $post_id ) {
            if ( ! $post_id ) {
                continue;
            }
            try {
                // Distinct $post_id per iteration; dedup would never match.
                JobDispatcher::async_unchecked( new RunAuditJob( $post_id ) );
                Logger::log( 'audit_request', 'save_post', array( 'post_id' => $post_id ) );
            } catch ( Throwable $e ) {
                Logger::log(
                    'audit_request',
                    'error',
                    array(
                        'post_id' => $post_id,
                        'message' => $e->getMessage(),
                    )
                );
            }
        }
    }

    /**
     * Handle post status transitions for IndexNow auto-submit.
     *
     * @param string  $new_status New post status.
     * @param string  $old_status Old post status.
     * @param WP_Post $post       Post object.
     */
    public function on_post_status_transition( string $new_status, string $old_status, WP_Post $post ): void {
        if ( ! Settings::get( 'instant_indexing', 'enabled', true ) ) {
            return;
        }

        if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
            return;
        }

        $allowed_types = Settings::get( 'instant_indexing', 'auto_submit_post_types', array( 'post', 'page' ) );
        if ( ! is_array( $allowed_types ) || ! in_array( $post->post_type, $allowed_types, true ) ) {
            return;
        }

        $should_submit = false;

        // Published or updated while published.
        if ( 'publish' === $new_status ) {
            $should_submit = true;
        }

        // Unpublished (transitioned away from publish).
        if ( 'publish' === $old_status && 'publish' !== $new_status ) {
            $should_submit = true;
        }

        if ( ! $should_submit ) {
            return;
        }

        $url     = get_permalink( $post->ID );
        $service = new IndexNowService();
        $service->queue_url_for_submission( $url );
    }
}
