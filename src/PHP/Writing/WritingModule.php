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
use StatuteSeo\REST\ChatController;
use StatuteSeo\REST\VoiceLearnController;
use StatuteSeo\REST\WritingController;
use StatuteSeo\REST\WritingHistoryController;
use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the `content-writer` module: its REST routes, editor scripts, history and chat privacy tools and job failure handling.
 *
 * The module is on by default. Switched off, the writing and chat routes and
 * the inline commands of the editors are not registered, so nothing can start
 * a run. The history and chat privacy exporters and erasers and the failed-job
 * handler stay on either way: runs and conversations already saved must
 * remain exportable and erasable, and a background job started before
 * the module was switched off must still settle. Voice profiles are not part
 * of the module because the existing AI tools read them.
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
        add_action( 'statute_seo_cloud_job_failed', array( WriteJobHandler::class, 'failed' ), 10, 2 );

        if ( ModuleRegistry::is_enabled( self::SLUG ) ) {
            add_action( 'rest_api_init', array( $this, 'register_routes' ) );
            ( new EditorAssets() )->register_hooks();
        }
    }

    /**
     * Register the writing, voice learning, history, chat and AI images routes.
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
        ( new ChatController( new ConversationRepository(), new ChatExchangeRequest() ) )->register_routes();
        ( new AiImagesController() )->register_routes();
    }
}
