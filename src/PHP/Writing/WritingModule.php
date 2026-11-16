<?php
/**
 * Content AI writer module.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\REST\AiImagesController;
use StatuteSeo\REST\ArticleDraftController;
use StatuteSeo\REST\ChatController;
use StatuteSeo\REST\VoiceLearnController;
use StatuteSeo\REST\WritingController;
use StatuteSeo\REST\WritingHistoryController;
use StatuteSeo\REST\WritingTemplatesController;
use StatuteSeo\REST\WritingToolsController;
use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the `content-writer` module: its REST routes, editor scripts, Elementor controls, history and chat privacy tools, suggested privacy policy text, job failure handling, writing tools and the product screen.
 *
 * The module is on by default. Switched off, the writing and chat routes and
 * the inline commands of the editors (Elementor included) are not registered, so nothing can start
 * a run. The history and chat privacy exporters and erasers, the suggested
 * privacy policy text and the failed-job handler stay on either way: runs and
 * conversations already saved must remain exportable and erasable, and a background job started before
 * the module was switched off must still settle. Voice profiles are not part
 * of the module because the existing AI tools read them. The custom template
 * post type is registered either way, so templates survive the module being
 * switched off and still go into the settings export.
 *
 * @since 1.0.0
 */
class WritingModule {

    /**
     * Module slug in {@see ModuleRegistry}.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SLUG = 'content-writer';

    /**
     * Statute Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api Statute Cloud API client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Register the hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        $history       = new HistoryRepository();
        $conversations = new ConversationRepository();

        add_filter( 'wp_privacy_personal_data_exporters', array( new PrivacyExporter( $history ), 'register' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( new PrivacyEraser( $history ), 'register' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( new ChatPrivacyExporter( $conversations ), 'register' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( new ChatPrivacyEraser( $conversations ), 'register' ) );
        add_action( 'admin_init', array( new PrivacyPolicyContent(), 'register' ) );
        add_action( 'statute_seo_cloud_job_failed', array( WriteJobHandler::class, 'failed' ), 10, 2 );
        add_action( 'init', array( CustomTemplates::class, 'register_post_type' ) );
        ( new CustomTemplatesTransfer( $this->templates() ) )->register_hooks();

        if ( ModuleRegistry::is_enabled( self::SLUG ) ) {
            add_action( 'rest_api_init', array( $this, 'register_routes' ) );
            ( new EditorAssets() )->register_hooks();
            add_filter( 'statute_seo_writing_run_input', array( new ToolRunInput( new ToolCatalog( $this->api ), $this->templates() ), 'filter' ), 10, 2 );
            // After the drawer (priority 11): a script queued earlier that depends on the drawer makes the drawer look enqueued, so it would never load.
            add_action( 'admin_enqueue_scripts', array( new ProductEditorAssets(), 'enqueue' ), 20 );
            ( new ElementorIntegration() )->register_hooks();
        }
    }

    /**
     * Register the writing, voice learning, history, chat, article draft and AI images routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        $voices  = new VoiceProfiles( new VoiceProfileSanitizer() );
        $history = new HistoryRepository();
        $tickets = new TicketClient( $this->api );
        $posts   = new VoiceLearnPosts();

        ( new WritingController(
            $tickets,
            new WritingRunRequest( $voices ),
            new RunSanitizer(),
            $history,
            new WriteJobStatus( $history )
        ) )->register_routes();
        ( new VoiceLearnController( $tickets, new VoiceLearnRequest( $posts ), $posts ) )->register_routes();
        ( new WritingHistoryController( $history, new HistoryPresenter() ) )->register_routes();
        ( new ChatController( new ConversationRepository(), new ChatExchangeRequest(), $history ) )->register_routes();
        ( new ArticleDraftController( new ArticleDrafts() ) )->register_routes();
        ( new AiImagesController(
            new ImageGenerateRequest( new ImageContextBuilder( new ProductContext() ) ),
            new ImageSideloadRequest(),
            new ImageGenerator( $this->api, new RunSanitizer(), $history, new ImageHouseStyle(), new PostLanguage() ),
            new ImageSideloader( $this->api )
        ) )->register_routes();
        ( new WritingToolsController( new ToolCatalog( $this->api ), $this->templates(), new ProductContext() ) )->register_routes();
        ( new WritingTemplatesController( $this->templates() ) )->register_routes();
    }

    /**
     * The custom template store.
     *
     * @since 1.0.0
     *
     * @return CustomTemplates Store.
     */
    private function templates(): CustomTemplates {
        return new CustomTemplates( new CustomTemplateSanitizer( new VoiceProfiles( new VoiceProfileSanitizer() ) ) );
    }
}
