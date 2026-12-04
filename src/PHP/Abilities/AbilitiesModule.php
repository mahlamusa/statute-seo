<?php
/**
 * AI Agent Access module.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use StatuteSeo\Abilities\Log\AbilityLogController;
use StatuteSeo\Abilities\Log\AbilityLogPresenter;
use StatuteSeo\Abilities\Log\AbilityLogPrivacyEraser;
use StatuteSeo\Abilities\Log\AbilityLogPrivacyExporter;
use StatuteSeo\Abilities\Log\AbilityLogPruneJob;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobPrivacyEraser;
use StatuteSeo\Abilities\Support\JobPrivacyExporter;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the `ai-agent-access` module: Statute SEO abilities for AI agents
 * through the WordPress Abilities API, exposed over MCP by the WordPress MCP
 * Adapter.
 *
 * The module is on by default. Switched on, it registers the `statute-seo`
 * ability category on `wp_abilities_api_categories_init` and the abilities
 * on `wp_abilities_api_init` through {@see AbilityRegistrar}. Core fires
 * those hooks the first time the abilities registry is used, so a page load
 * that never lists or runs an ability builds nothing. Switched off, no
 * Statute SEO ability is registered.
 *
 * The agent log stays either way: its REST route and the Logs > AI agent
 * tab, the personal data exporters and erasers of the log and of the jobs,
 * and the daily prune of old rows and expired jobs. Runs already logged must
 * stay visible, exportable and erasable, and the 90-day retention must hold
 * for them.
 *
 * @since 1.0.0
 */
class AbilitiesModule {

    /**
     * Module slug in {@see ModuleRegistry}.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SLUG = 'ai-agent-access';

    /**
     * Docs article on connecting an AI agent, linked from the module card.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DOCS_URL = 'https://statuteseo.com/docs/connect-an-ai-agent/';

    /**
     * Agent log.
     *
     * @since 1.0.0
     *
     * @var AbilityLogRepository
     */
    private AbilityLogRepository $log;

    /**
     * Job registry.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Registrar, built when the abilities registry first asks for it.
     *
     * @since 1.0.0
     *
     * @var AbilityRegistrar|null
     */
    private ?AbilityRegistrar $registrar = null;

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->log  = new AbilityLogRepository();
        $this->jobs = new JobRegistry();
    }

    /**
     * Register the hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'wp_privacy_personal_data_exporters', array( new AbilityLogPrivacyExporter( $this->log ), 'register' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( new AbilityLogPrivacyEraser( $this->log ), 'register' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( new JobPrivacyExporter( $this->jobs ), 'register' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( new JobPrivacyEraser( $this->jobs ), 'register' ) );
        add_action( 'rest_api_init', array( new AbilityLogController( $this->log, new AbilityLogPresenter() ), 'register_routes' ) );

        $prune = new AbilityLogPruneJob( $this->log, $this->jobs );
        JobDispatcher::register( $prune );
        // Action Scheduler is ready only on init.
        add_action(
            'init',
            static function () use ( $prune ) {
                JobDispatcher::recurring( $prune );
            }
        );

        if ( ModuleRegistry::is_enabled( self::SLUG ) ) {
            add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
            add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
        }
    }

    /**
     * Register the `statute-seo` ability category.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_category(): void {
        $this->registrar()->register_category();
    }

    /**
     * Register the abilities.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_abilities(): void {
        $this->registrar()->register();
    }

    /**
     * The registrar, built once.
     *
     * @since 1.0.0
     *
     * @return AbilityRegistrar Registrar.
     */
    private function registrar(): AbilityRegistrar {
        if ( null === $this->registrar ) {
            $this->registrar = new AbilityRegistrar(
                ProviderDirectory::plugin()->providers(),
                new AbilityRunner( new CreditGuard( new CloudRequirement( CloudContext::create() ) ), $this->log, $this->jobs ),
                $this->jobs
            );
        }

        return $this->registrar;
    }
}
