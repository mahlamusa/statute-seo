<?php
namespace StatuteSeo;

use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\BulkActions;
use StatuteSeo\Admin\MediaAltFilter;
use StatuteSeo\Admin\MediaAltTextScript;
use StatuteSeo\Admin\MediaBulkActions;
use StatuteSeo\Admin\ScriptTranslationPath;
use StatuteSeo\Admin\ViteManifest;
use StatuteSeo\ImageAlt\ImageAltTool;
use StatuteSeo\Admin\ClassicEditorTrigger;
use StatuteSeo\Admin\PostListFilters;
use StatuteSeo\Admin\PostListTableColumns;
use StatuteSeo\Admin\TermListTableColumns;
use StatuteSeo\Admin\UserListTableColumns;
use StatuteSeo\Meta\MetaFields;
use StatuteSeo\Meta\RobotsFlagsMigration;
use StatuteSeo\REST\ContentController;
use StatuteSeo\REST\OptimizeController;
use StatuteSeo\REST\CloudAuditController;
use StatuteSeo\REST\CloudContextController;
use StatuteSeo\REST\OgImageController;
use StatuteSeo\REST\PostSettingsController;
use StatuteSeo\REST\TermSettingsController;
use StatuteSeo\REST\UserSettingsController;
use StatuteSeo\REST\DashboardController;
use StatuteSeo\REST\ImportExportController;
use StatuteSeo\REST\LazyChecksController;
use StatuteSeo\REST\LogsController;
use StatuteSeo\REST\MigrationController;
use StatuteSeo\REST\BrokenLinksController;
use StatuteSeo\REST\BulkMetaController;
use StatuteSeo\REST\ContentAiController;
use StatuteSeo\REST\KeywordResearchController;
use StatuteSeo\REST\ContentBriefController;
use StatuteSeo\REST\RankTrackingController;
use StatuteSeo\REST\InternalLinksController;
use StatuteSeo\REST\FaqController;
use StatuteSeo\REST\GscController;
use StatuteSeo\REST\RedirectionsController;
use StatuteSeo\REST\RobotsTxtController;
use StatuteSeo\REST\RoleManagerController;
use StatuteSeo\REST\SettingsController;
use StatuteSeo\REST\ScheduledActionsController;
use StatuteSeo\REST\SiteAuditController;
use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\BulkMeta\BulkMetaTool;
use StatuteSeo\BulkMeta\GenerateMetaOnPublish;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CloudAuditRun;
use StatuteSeo\Cloud\CloudAuditTool;
use StatuteSeo\Cloud\Connector;
use StatuteSeo\Cloud\Faq\FaqTool;
use StatuteSeo\Cloud\Jobs\FaqJobHandler;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Cloud\Hub\HubCredentials;
use StatuteSeo\Cloud\Hub\HubSigner;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Cloud\OgImage\OgImageTool;
use StatuteSeo\Email\UnsubscribeHandler;
use StatuteSeo\InternalLinks\InternalLinksTool;
use StatuteSeo\Services\BrokenLinkService;
use StatuteSeo\Services\GscService;
use StatuteSeo\Services\KeywordResearch\KeywordResearchTool;
use StatuteSeo\Services\ContentBrief\ContentBriefTool;
use StatuteSeo\Services\RankTracking\RankTrackingTool;
use StatuteSeo\Services\MigrationService;
use StatuteSeo\Jobs\BrokenLinkCheckPostJob;
use StatuteSeo\Jobs\BrokenLinkScanJob;
use StatuteSeo\Jobs\GscSyncJob;
use StatuteSeo\Jobs\HubHeartbeatJob;
use StatuteSeo\Jobs\RedirectHitsPruneJob;
use StatuteSeo\Jobs\EmailReportJob;
use StatuteSeo\Jobs\EmailReportRetryJob;
use StatuteSeo\Jobs\GenerateMetaOnPublishJob;
use StatuteSeo\Jobs\HourlyMaintenanceJob;
use StatuteSeo\Jobs\ImageAltContentJob;
use StatuteSeo\Jobs\IndexNowBatchSubmitJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\MigratePluginDataJob;
use StatuteSeo\Jobs\OptimizeUnappliedJob;
use StatuteSeo\Jobs\RecordScoreSnapshotJob;
use StatuteSeo\Jobs\RetryHandler;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Jobs\SiteAuditBatchJob;
use StatuteSeo\Frontend\MetaOutput;
use StatuteSeo\Frontend\OpenGraphOutput;
use StatuteSeo\Frontend\TwitterCardOutput;
use StatuteSeo\Frontend\SchemaOutput;
use StatuteSeo\Frontend\FaqContentReader;
use StatuteSeo\Frontend\FaqSchema;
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
use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Frontend\ImageSeo;
use StatuteSeo\Frontend\CategoryBase;
use StatuteSeo\Frontend\CrawlOptimization;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Frontend\IndexNowKeyFile;
use StatuteSeo\Multilingual\MultilingualService;
use StatuteSeo\REST\InstantIndexingController;
use StatuteSeo\REST\Monitor404Controller;
use StatuteSeo\REST\ModulesController;
use StatuteSeo\Services\IndexNowService;
use StatuteSeo\Sitemap\SitemapRouter;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Utils\Logger;
use StatuteSeoPro\REST\ProRedirectionsController;
use Throwable;
use WP_Post;

/**
 * Main plugin orchestrator.
 *
 * @since 1.0.0
 * @since 1.0.0 Database schema upgrade gate and Statute SEO Pro redirections controller delegation.
 * @since 1.0.0 Registers the robots flags migration.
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
     * @since 1.0.0
     *
     * @var Connector
     */
    private Connector $cloud_connector;

    /**
     * Hub heartbeat client (enrollment + telemetry).
     *
     * @since 1.0.0
     *
     * @var HubClient
     */
    private HubClient $hub_client;

    /**
     * Per-post on-site audit engine.
     *
     * @since 1.0.0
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
     *
     * Upgrades the custom tables first when the stored schema version is
     * behind, so an update without reactivation still gets new columns.
     *
     * @since 1.0.0
     * @since 1.0.0 Runs the database schema upgrade gate.
     *
     * @return void
     */
    public function boot(): void {
        Database::maybe_upgrade();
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
     *
     * @since 1.0.0 Registers the robots flags migration.
     *
     * @return void
     */
    public function register_hooks(): void {
        ( new TextDomain( dirname( STATUTE_SEO_BASENAME ) . '/languages' ) )->register_hooks();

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
            ( new MediaBulkActions() )->register_hooks();
            ( new MediaAltFilter() )->register_hooks();
            $media_styles = new AdminStyles( new ViteManifest( STATUTE_SEO_DIR . '/assets/dist/manifest.json' ), STATUTE_SEO_DIR, STATUTE_SEO_URL );
            ( new MediaAltTextScript( $media_styles ) )->register_hooks();
            ( new ScriptTranslationPath( STATUTE_SEO_URL ) )->register_hooks();
            ( new ImageAltTool() )->register_hooks();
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

        // FAQPage for FAQ sections in post content; follows the content, so no module gate.
        ( new FaqSchema( new FaqContentReader() ) )->register_hooks();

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

        if ( ModuleRegistry::is_enabled( 'redirections' ) ) {
            $redirections = new RedirectionService();
            $redirections->register_hooks();
            add_action( 'post_updated', array( $redirections, 'on_post_updated' ), 10, 3 );
            add_action( 'before_delete_post', array( $redirections, 'on_before_delete_post' ), 10, 1 );
        }

        // Multilingual hreflang + sitemap xhtml:link. Always-on; the service
        // detects active translation plugins (WPML/Polylang/MultilingualPress/
        // qTranslate-XT/Bogo/TranslatePress/Weglot/GTranslate/Linguise) at
        // request time and no-ops when none are present.
        $multilingual = new MultilingualService();
        $multilingual->register_hooks();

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

        // Social image generator: AI tools list entry (site-wide defaults card).
        add_filter( AiToolRegistry::FILTER, array( OgImageTool::class, 'register' ) );

        // Flush rewrite rules once after a settings/module save that affects
        // sitemap routing. Runs late on init so the SitemapRouter above has
        // already registered (or skipped) its rule against the freshly-saved
        // module state, persisting the correct rule set in one pass.
        add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );

        add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
        add_action( 'save_post', array( $this, 'on_post_save' ), 20, 2 );

        // Bulk SEO titles and descriptions: the AI page tool and the generate on publish setting.
        ( new BulkMetaTool() )->register_hooks();
        ( new GenerateMetaOnPublish() )->register_hooks();

        // Cloud connector (OAuth, webhook receiver, admin REST routes).
        $this->cloud_connector->register_hooks();

        // Keyword research AI tool (registry entry and failed-run handling).
        ( new KeywordResearchTool() )->register_hooks();

        // Content brief AI tool (registry entry and failed-brief handling).
        ( new ContentBriefTool() )->register_hooks();

        // Rank tracking AI tool (registry entry).
        ( new RankTrackingTool() )->register_hooks();

        // Internal link suggestions: AI tools list entry and failed-job marker.
        add_filter( AiToolRegistry::FILTER, array( InternalLinksTool::class, 'register' ) );
        add_action( 'statute_seo_cloud_job_failed', array( InternalLinksHandler::class, 'failed' ), 10, 3 );

        // FAQ generator: AI tools list entry, and the post's FAQ status marked failed when its job fails.
        add_filter( AiToolRegistry::FILTER, array( FaqTool::class, 'register' ) );
        FaqJobHandler::register_hooks();

        // Cloud audit: AI tools list entry and failed-run marker for the Site Auditor.
        add_filter( AiToolRegistry::FILTER, array( CloudAuditTool::class, 'register' ) );
        add_action( 'statute_seo_cloud_job_failed', array( CloudAuditRun::class, 'on_job_failed' ), 10, 3 );

        // Background job handlers — every job's hook is bound by JobDispatcher::register().
        JobDispatcher::register( new RunAuditJob() );
        JobDispatcher::register( new GenerateMetaOnPublishJob() );
        JobDispatcher::register( new ImageAltContentJob() );
        JobDispatcher::register( new OptimizeUnappliedJob() );
        JobDispatcher::register( new SiteAuditBatchJob() );
        JobDispatcher::register( new MigratePluginDataJob() );
        JobDispatcher::register( new IndexNowBatchSubmitJob() );
        JobDispatcher::register( new RecordScoreSnapshotJob() );
        JobDispatcher::register( new HourlyMaintenanceJob() );
        JobDispatcher::register( new EmailReportJob() );
        JobDispatcher::register( new EmailReportRetryJob() );
        JobDispatcher::register( new BrokenLinkCheckPostJob() );
        JobDispatcher::register( new BrokenLinkScanJob() );
        JobDispatcher::register( new GscSyncJob( new GscService( $this->get_cloud_api() ) ) );
        JobDispatcher::register( new RedirectHitsPruneJob() );
        JobDispatcher::register( new HubHeartbeatJob( $this->hub_client ) );
        ( new RetryHandler() )->register();

        // Action Scheduler data store is not fully initialized until the 'init'
        // hook. Scheduling these jobs directly on plugins_loaded will trigger
        // a doing_it_wrong notice. We defer their scheduling until 'init'.
        // This also prevents early textdomain loading triggered by Settings::get().
        add_action( 'init', array( $this, 'schedule_recurring_jobs' ) );

        // Drop broken-link rows when a post is deleted so the editor and
        // SiteAuditor widget don't surface orphaned entries.
        add_action( 'delete_post', array( $this, 'on_post_deleted' ) );

        // Finalize the GSC OAuth flow when Connect bounces the browser back.
        add_action( 'admin_init', array( $this, 'maybe_handle_gsc_oauth_return' ) );

        // Fold robots flags saved by earlier builds into the directives list.
        ( new RobotsFlagsMigration() )->register();

        // Public unsubscribe endpoint for email-report recipients.
        ( new UnsubscribeHandler() )->register_hooks();

        // React to email_reports settings changes (enable/disable + reschedule).
        // Cover both first-write (add_option) and updates (update_option) so a
        // fresh install that toggles email_reports on for the first time still
        // schedules the recurring action.
        add_action( 'update_option_' . Settings::OPTION_KEY, array( $this, 'on_settings_update' ), 10, 2 );
        add_action( 'add_option_' . Settings::OPTION_KEY, array( $this, 'on_settings_add' ), 10, 2 );

        // IndexNow auto-submit on post status transition.
        add_action( 'transition_post_status', array( $this, 'on_post_status_transition' ), 10, 3 );
    }

    /**
     * Schedule recurring jobs that depend on Action Scheduler being fully initialized.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function schedule_recurring_jobs(): void {
        // Ensure the daily broken-link scan is scheduled whenever the feature
        // is enabled. JobDispatcher::recurring is idempotent (no-op if already
        // scheduled), so this is safe to call on every boot and means fresh
        // installs pick up the default-on schedule without waiting for the
        // user to save settings.
        if ( (bool) Settings::get( 'broken_links', 'enabled', true ) ) {
            JobDispatcher::recurring( new BrokenLinkScanJob() );
        }

        if ( ModuleRegistry::is_enabled( 'redirections' ) && (bool) Settings::get( 'redirections', 'log_hits', true ) ) {
            JobDispatcher::recurring( new RedirectHitsPruneJob() );
        }

        // Schedule the daily Search Console cache pre-warm whenever the user
        // is connected. Same idempotency reasoning as above.
        $gsc = new GscService( $this->get_cloud_api() );
        if ( $gsc->is_connected() ) {
            JobDispatcher::recurring( new GscSyncJob( $gsc ) );
        }

        // Schedule the daily hub heartbeat only when the cloud account is connected.
        $store = new CredentialStore();
        if ( $store->is_connected() ) {
            JobDispatcher::recurring( new HubHeartbeatJob( $this->hub_client ) );
        }
    }

    /**
     * Register REST API controllers.
     *
     * @since 1.0.0
     * @since 1.0.0 Registers the Statute SEO Pro redirections controller in place of the free one when present.
     *
     * @return void
     */
    public function register_rest_routes(): void {
        $redirections_controller = self::redirections_controller_class();

        $controllers = array(
            new SettingsController(),
            new ContentController(),
            new OptimizeController(),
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
            new RobotsTxtController(),
            new ImportExportController(),
            new BrokenLinksController(),
            new GscController(),
            new $redirections_controller(),
            new ContentAiController(),
            new InternalLinksController(),
            new FaqController(),
            new LazyChecksController(),
            new CloudContextController(),
            new KeywordResearchController(),
            new RankTrackingController(),
            new BulkMetaController(),
            new OgImageController(),
            new CloudAuditController(),
            new ContentBriefController(),
        );
        foreach ( $controllers as $controller ) {
            if ( method_exists( $controller, 'register_routes' ) ) {
                $controller->register_routes();
            }
        }
    }

    /**
     * Resolve the redirections controller class.
     *
     * When Statute SEO Pro is active its ProRedirectionsController extends
     * the free RedirectionsController, registers every free route plus the
     * Pro endpoints, and overrides create/update with regex validation.
     * Registering the free controller as well would shadow those overrides
     * (whichever registers first serves the route), so the free controller
     * steps aside entirely.
     *
     * @since 1.0.0
     *
     * @return string Fully-qualified controller class name.
     */
    private static function redirections_controller_class(): string {
        if ( class_exists( ProRedirectionsController::class ) ) {
            return ProRedirectionsController::class;
        }

        return RedirectionsController::class;
    }

    /**
     * Instantiate service classes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function initialize_services(): void {
        $this->cloud_connector   = new Connector();
        $this->audit_service     = new AuditEngine();
        $this->migration_service = new MigrationService();

        $store            = new CredentialStore();
        $this->hub_client = new HubClient( $store, new HubCredentials(), new HubSigner(), new OAuthClient( $store ) );
    }

    /**
     * Flush rewrite rules once when a save flagged sitemap routing as changed.
     *
     * {@see Settings::update_from_nested()} sets the
     * `statute_seo_flush_rewrite_rules` flag whenever a save touches the
     * sitemap settings group or the module-enable list. This consumes the flag
     * on the next init (priority 99, after SitemapRouter has registered its
     * rule against the new state) so a newly enabled sitemap resolves
     * immediately instead of only after a plugin reactivation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_flush_rewrite_rules(): void {
        if ( ! get_option( 'statute_seo_flush_rewrite_rules' ) ) {
            return;
        }

        delete_option( 'statute_seo_flush_rewrite_rules' );
        flush_rewrite_rules( false );
    }

    /**
     * Get the Statute Cloud API client.
     *
     * @since 1.0.0
     *
     * @return ApiClient The cloud API client.
     */
    public function get_cloud_api(): ApiClient {
        return $this->cloud_connector->get_api_client();
    }

    /**
     * Get the on-site audit engine.
     *
     * @since 1.0.0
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
     * @since 1.0.0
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

        // T4.1 Cache invalidation: clear old audit data so list tables don't show
        // stale scores before the async job completes.
        delete_post_meta( $post_id, '_statute_seo_audit_data' );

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
     * @since 1.0.0
     *
     * @return void
     */
    public static function flush_pending_post_actions(): void {
        $audit_ids                    = self::$pending_audit_post_ids;
        self::$pending_audit_post_ids = array();

        $audit_ids                = array_unique( array_map( 'intval', $audit_ids ) );
        $broken_links_enabled     = (bool) Settings::get( 'broken_links', 'enabled', true );
        $broken_links_debounce_ts = time() - HOUR_IN_SECONDS;
        // Fetch all last_checked timestamps up front so a bulk save (e.g.
        // 200-row publish) doesn't issue 200 MAX(last_checked) queries on
        // shutdown.
        $last_checked_map = $broken_links_enabled
            ? Database::last_checked_for_posts( $audit_ids )
            : array();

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

            if ( ! $broken_links_enabled ) {
                continue;
            }

            $last_checked = $last_checked_map[ $post_id ] ?? null;
            if ( null !== $last_checked && strtotime( $last_checked . ' UTC' ) > $broken_links_debounce_ts ) {
                Logger::log( 'broken_links', 'skipped_recent', array( 'post_id' => $post_id ) );
                continue;
            }

            try {
                JobDispatcher::async_unchecked( new BrokenLinkCheckPostJob( $post_id ) );
                Logger::log( 'broken_links', 'save_post', array( 'post_id' => $post_id ) );
            } catch ( Throwable $e ) {
                Logger::log(
                    'broken_links',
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
     * Drop broken-link rows when a post is permanently deleted.
     *
     * @since 1.0.0
     *
     * @param int $post_id Deleted post ID.
     *
     * @return void
     */
    public function on_post_deleted( $post_id ): void {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 ) {
            return;
        }
        ( new BrokenLinkService() )->cleanup_for_post( $post_id );
    }

    /**
     * Detect Connect's OAuth-return query var and finalize the GSC connection.
     *
     * Fires on `admin_init`. When the browser lands on any admin page with
     * `?statute_gsc=1&session=...`, exchange the session token with Connect,
     * persist the connection handle, and redirect to a clean URL on the
     * Search Console page so a refresh doesn't replay the exchange.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_handle_gsc_oauth_return(): void {
        if ( empty( $_GET[ GscService::RETURN_QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- callback dance; verified via session token below.
            return;
        }
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'statute_seo_settings' ) ) {
            return;
        }

        $session = isset( $_GET['session'] ) ? sanitize_text_field( wp_unslash( $_GET['session'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- session itself is the verification primitive.
        if ( '' === $session ) {
            return;
        }

        $service = new GscService( $this->get_cloud_api() );
        $result  = $service->handle_oauth_return( $session );

        $target = admin_url( 'admin.php?page=statute-seo-search-console' );
        if ( is_wp_error( $result ) ) {
            $target = add_query_arg( 'gsc_error', rawurlencode( $result->get_error_message() ), $target );
        } else {
            $target = add_query_arg( 'gsc_connected', '1', $target );
        }

        wp_safe_redirect( $target );
        exit;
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

    /**
     * React to writes against the plugin's main settings option.
     *
     * Currently only the email_reports group needs side-effects on save —
     * specifically, enabling or rescheduling the Action Scheduler recurring
     * job that drives summary emails. Changes to other groups are ignored.
     *
     * @since 1.0.0
     *
     * @param mixed $old_value Previous option value (may be array or empty string).
     * @param mixed $new_value Updated option value.
     *
     * @return void
     */
    public function on_settings_update( $old_value, $new_value ): void {
        $old_group = is_array( $old_value ) && isset( $old_value['email_reports'] ) && is_array( $old_value['email_reports'] )
            ? $old_value['email_reports']
            : array();
        $new_group = is_array( $new_value ) && isset( $new_value['email_reports'] ) && is_array( $new_value['email_reports'] )
            ? $new_value['email_reports']
            : array();

        if ( $this->email_reports_schedule_dirty( $old_group, $new_group ) ) {
            $this->reschedule_email_report( $new_group );
        }

        $old_broken = is_array( $old_value ) && isset( $old_value['broken_links'] ) && is_array( $old_value['broken_links'] )
            ? $old_value['broken_links']
            : array();
        $new_broken = is_array( $new_value ) && isset( $new_value['broken_links'] ) && is_array( $new_value['broken_links'] )
            ? $new_value['broken_links']
            : array();
        if ( (bool) ( $old_broken['enabled'] ?? false ) !== (bool) ( $new_broken['enabled'] ?? false ) ) {
            $this->reschedule_broken_link_scan( (bool) ( $new_broken['enabled'] ?? false ) );
        }

        $old_redirections = is_array( $old_value ) && isset( $old_value['redirections'] ) ? $old_value['redirections'] : array();
        $new_redirections = is_array( $new_value ) && isset( $new_value['redirections'] ) ? $new_value['redirections'] : array();
        if ( $old_redirections !== $new_redirections ) {
            RedirectionService::clear_cache();
        }
    }

    /**
     * React to the first creation of the plugin settings option.
     *
     * `update_option` does not fire when an option is first written via
     * `add_option`; this companion handler ensures the email-reports schedule
     * is wired up on fresh installs that toggle the feature on before any
     * other settings save.
     *
     * @since 1.0.0
     *
     * @param string $option Option name (unused — bound by hook name).
     * @param mixed  $value  Newly created option value.
     *
     * @return void
     */
    public function on_settings_add( $option, $value ): void {
        unset( $option );
        $email_group = is_array( $value ) && isset( $value['email_reports'] ) && is_array( $value['email_reports'] )
            ? $value['email_reports']
            : array();
        if ( ! empty( $email_group['enabled'] ) ) {
            $this->reschedule_email_report( $email_group );
        }

        $broken_group = is_array( $value ) && isset( $value['broken_links'] ) && is_array( $value['broken_links'] )
            ? $value['broken_links']
            : array();
        if ( ! empty( $broken_group['enabled'] ) ) {
            $this->reschedule_broken_link_scan( true );
        }
    }

    /**
     * Schedule or unschedule the daily broken-link scan based on the toggle.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether the broken-links feature is on.
     *
     * @return void
     */
    private function reschedule_broken_link_scan( bool $enabled ): void {
        $job = new BrokenLinkScanJob();
        JobDispatcher::unschedule_all_for_hook( $job );

        if ( ! $enabled ) {
            return;
        }

        JobDispatcher::recurring( $job );
    }

    /**
     * Unschedule any pending email-report action and reschedule per settings.
     *
     * @since 1.0.0
     *
     * @param array $settings Updated email_reports settings group.
     *
     * @return void
     */
    private function reschedule_email_report( array $settings ): void {
        $job = new EmailReportJob();
        JobDispatcher::unschedule_all_for_hook( $job );

        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        JobDispatcher::recurring( $job, $this->compute_email_report_first_run( $settings ) );
    }

    /**
     * Whether any schedule-relevant field in email_reports changed.
     *
     * @since 1.0.0
     *
     * @param array $old     Previous email_reports values.
     * @param array $updated Updated email_reports values.
     *
     * @return bool
     */
    private function email_reports_schedule_dirty( array $old, array $updated ): bool {
        $watch = array( 'enabled', 'frequency', 'send_day_of_week', 'send_hour' );
        foreach ( $watch as $key ) {
            $a = $old[ $key ] ?? null;
            $b = $updated[ $key ] ?? null;
            if ( $a !== $b ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Compute the unix timestamp of the next email-report send.
     *
     * Lands on the configured ISO day-of-week (1=Mon..7=Sun) at the configured
     * hour in the site's timezone. If the candidate time today has already
     * passed, the schedule rolls forward by 7 days.
     *
     * @since 1.0.0
     *
     * @param array $settings email_reports settings group.
     *
     * @return int Unix timestamp suitable for as_schedule_recurring_action().
     */
    private function compute_email_report_first_run( array $settings ): int {
        $target_dow  = max( 1, min( 7, (int) ( $settings['send_day_of_week'] ?? 1 ) ) );
        $target_hour = max( 0, min( 23, (int) ( $settings['send_hour'] ?? 9 ) ) );

        try {
            $tz        = wp_timezone();
            $now       = new \DateTimeImmutable( 'now', $tz );
            $candidate = $now->setTime( $target_hour, 0, 0 );
        } catch ( \Exception $e ) {
            return time() + HOUR_IN_SECONDS;
        }

        $current_dow = (int) $candidate->format( 'N' );
        $days_ahead  = ( $target_dow - $current_dow + 7 ) % 7;
        if ( 0 === $days_ahead && $candidate <= $now ) {
            $days_ahead = 7;
        }
        return $candidate->modify( "+{$days_ahead} days" )->getTimestamp();
    }
}
