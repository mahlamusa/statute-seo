<?php
/**
 * Tests for the writing REST controller.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use StatuteSeo\REST\AiImagesController;
use StatuteSeo\REST\VoiceProfilesController;
use StatuteSeo\REST\WritingController;
use StatuteSeo\Writing\HistoryRepository;
use StatuteSeo\Writing\RunSanitizer;
use StatuteSeo\Writing\VoiceProfileSanitizer;
use StatuteSeo\Writing\VoiceProfiles;
use StatuteSeo\Writing\WriteJobStatus;
use StatuteSeo\Writing\WritingRunRequest;
use WP_Error;
use WP_REST_Request;

/**
 * Covers permissions, validation, error mapping and saving for the writing, voices and images routes.
 *
 * @covers \StatuteSeo\REST\WritingController
 * @covers \StatuteSeo\REST\VoiceProfilesController
 * @covers \StatuteSeo\REST\AiImagesController
 * @covers \StatuteSeo\Writing\WritingRunRequest
 */
class WritingControllerTest extends WritingTestCase {

    /**
     * Fake ticket client.
     *
     * @var FakeTicketClient
     */
    private FakeTicketClient $tickets;

    /**
     * In-memory runs table.
     *
     * @var FakeRunsDb
     */
    private FakeRunsDb $db;

    /**
     * Set up the fakes.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->tickets   = new FakeTicketClient();
        $this->db        = new FakeRunsDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'get_transient' )->justReturn( false );
    }

    /**
     * The controller under test.
     *
     * @return WritingController Controller.
     */
    private function controller(): WritingController {
        $history = new HistoryRepository();

        return new WritingController(
            $this->tickets,
            new WritingRunRequest( new VoiceProfiles( new VoiceProfileSanitizer() ) ),
            new RunSanitizer(),
            $history,
            new WriteJobStatus( $history )
        );
    }

    /**
     * A request with a JSON body.
     *
     * @param array<string, mixed> $body Body.
     *
     * @return WP_REST_Request Request.
     */
    private function request( array $body ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_json_params( $body );
        foreach ( $body as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return $request;
    }

    /**
     * Content Optimizers and administrators may write; others may not.
     *
     * @return void
     */
    public function test_permissions(): void {
        $this->assertFalse( $this->controller()->check_permission() );

        $this->caps = array( 'statute_seo_optimizer' );
        $this->assertTrue( $this->controller()->check_permission() );

        $this->caps = array( 'manage_options' );
        $this->assertTrue( $this->controller()->check_permission() );
    }

    /**
     * A valid request gets a ticket, and the ticket client receives the clean run for the current user.
     *
     * @return void
     */
    public function test_ticket(): void {
        $response = $this->controller()->ticket(
            $this->request(
                array(
                    'action'    => 'freeform',
                    'tier'      => 'premium',
                    'max_words' => 99999,
                    'input'     => array( 'prompt' => 'Write a haiku' ),
                )
            )
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'ticket-1', $response->get_data()['ticket'] );
        $call = $this->tickets->calls[0];
        $this->assertSame( 'create_ticket', $call['method'] );
        $this->assertSame( 3, $call['user_id'] );
        $this->assertSame( 4000, $call['run']['max_words'] );
        $this->assertSame( 'premium', $call['run']['tier'] );
        $this->assertSame( 'en', $call['run']['language'] );
    }

    /**
     * Requests without an action or input are refused before Statute Cloud is called.
     *
     * @return void
     */
    public function test_invalid_requests_never_reach_the_cloud(): void {
        $no_action = $this->controller()->ticket( $this->request( array( 'input' => array( 'prompt' => 'x' ) ) ) );
        $no_input  = $this->controller()->ticket( $this->request( array( 'action' => 'freeform' ) ) );

        $this->assertSame( 400, $no_action->get_status() );
        $this->assertSame( 'invalid_run', $no_action->get_data()['code'] );
        $this->assertSame( 400, $no_input->get_status() );
        $this->assertSame( array(), $this->tickets->calls );
    }

    /**
     * An unknown voice is a 404.
     *
     * @return void
     */
    public function test_unknown_voice(): void {
        $response = $this->controller()->ticket(
            $this->request(
                array(
                    'action'   => 'freeform',
                    'voice_id' => 'nope',
                    'input'    => array( 'prompt' => 'x' ),
                )
            )
        );

        $this->assertSame( 404, $response->get_status() );
    }

    /**
     * The chosen voice becomes the voice preferences of the run.
     *
     * @return void
     */
    public function test_chosen_voice_is_sent(): void {
        $profile = ( new VoiceProfiles( new VoiceProfileSanitizer() ) )->create(
            array(
                'name' => 'Brand',
                'tone' => 'warm',
            ),
            false
        );

        $this->controller()->ticket(
            $this->request(
                array(
                    'action'   => 'freeform',
                    'voice_id' => $profile['id'],
                    'input'    => array( 'prompt' => 'x' ),
                )
            )
        );

        $this->assertStringContainsString( 'Tone: warm', $this->tickets->calls[0]['run']['voice'] );
        $this->assertSame( $profile['id'], $this->tickets->calls[0]['run']['voice_id'] );
    }

    /**
     * Writing for a post the user cannot edit is forbidden, for tickets, jobs and saving.
     *
     * @return void
     */
    public function test_post_access_is_checked(): void {
        $body = array(
            'action'  => 'freeform',
            'post_id' => 55,
            'input'   => array( 'prompt' => 'x' ),
        );

        $this->assertSame( 403, $this->controller()->ticket( $this->request( $body ) )->get_status() );
        $this->assertSame( 403, $this->controller()->start_job( $this->request( $body ) )->get_status() );
        $this->assertSame(
            403,
            $this->controller()->complete(
                $this->request(
                    array(
                        'post_id' => 55,
                        'output'  => 'x',
                    )
                )
            )->get_status()
        );
        $this->assertSame( array(), $this->tickets->calls );

        $this->caps = array( 'edit_post' );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = 0 ): bool {
                return 'edit_post' === $cap && 55 === $id;
            }
        );
        $this->assertSame( 200, $this->controller()->ticket( $this->request( $body ) )->get_status() );
    }

    /**
     * Credit and plan errors from Statute Cloud reach the browser as the mapped dialog errors.
     *
     * @return void
     */
    public function test_cloud_errors_are_mapped(): void {
        $this->tickets->ticket = new WP_Error(
            'api_error',
            'No credits',
            array(
                'status'         => 429,
                'code'           => 'credits_exhausted',
                'credit_balance' => 0,
            )
        );

        $response = $this->controller()->ticket(
            $this->request(
                array(
                    'action' => 'freeform',
                    'input'  => array( 'prompt' => 'x' ),
                )
            )
        );

        $this->assertSame( 'insufficient_credits', $response->get_data()['code'] );
        $this->assertSame( 'top_up', $response->get_data()['cta'] );
    }

    /**
     * A background job answers 202 with the receipt.
     *
     * @return void
     */
    public function test_start_job(): void {
        $response = $this->controller()->start_job(
            $this->request(
                array(
                    'action' => 'freeform',
                    'input'  => array( 'prompt' => 'x' ),
                )
            )
        );

        $this->assertSame( 202, $response->get_status() );
        $this->assertSame( 'job-1', $response->get_data()['job_id'] );
        $this->assertSame( 'submit_job', $this->tickets->calls[0]['method'] );
    }

    /**
     * A finished stream is saved to the current user's history, once per run.
     *
     * @return void
     */
    public function test_complete_saves_to_the_history(): void {
        $body = array(
            'cloud_run_id' => 'run-1',
            'kind'         => 'tool',
            'tool'         => 'freeform',
            'output'       => 'Hello',
            'words'        => 1,
            'credits'      => 1,
            'status'       => 'done',
            'user_id'      => 99,
        );

        $first  = $this->controller()->complete( $this->request( $body ) );
        $second = $this->controller()->complete( $this->request( $body ) );

        $this->assertSame( 201, $first->get_status() );
        $this->assertSame( $first->get_data()['id'], $second->get_data()['id'] );
        $this->assertCount( 1, $this->db->runs );
        $this->assertSame( 3, array_values( $this->db->runs )[0]['user_id'] );
    }

    /**
     * The browser cannot save a run under a background job that is still waiting for its result.
     *
     * @return void
     */
    public function test_complete_refuses_a_pending_job_id(): void {
        Functions\when( 'get_transient' )->alias(
            static function ( $key ) {
                return 'statute_seo_job_job-7' === $key
                    ? array(
                        'type'       => 'write',
                        'user_id'    => 3,
                        'connection' => '',
                    )
                    : false;
            }
        );
        Functions\when( 'get_option' )->justReturn( '' );

        $response = $this->controller()->complete(
            $this->request(
                array(
                    'cloud_run_id' => 'job-7',
                    'output'       => 'Early',
                )
            )
        );

        $this->assertSame( 409, $response->get_status() );
        $this->assertSame( 'run_pending', $response->get_data()['code'] );
        $this->assertSame( array(), $this->db->runs );
    }

    /**
     * A save with nothing to save is refused.
     *
     * @return void
     */
    public function test_complete_refuses_an_empty_run(): void {
        $this->assertSame( 400, $this->controller()->complete( $this->request( array( 'status' => 'done' ) ) )->get_status() );
        $this->assertSame( array(), $this->db->runs );
    }

    /**
     * Saving that fails answers 500.
     *
     * @return void
     */
    public function test_complete_reports_a_failed_save(): void {
        $this->db->fail_insert = true;

        $this->assertSame( 500, $this->controller()->complete( $this->request( array( 'output' => 'x' ) ) )->get_status() );
    }

    /**
     * Voice profiles: everyone who writes sees the names, managers change them.
     *
     * @return void
     */
    public function test_voice_profiles_permissions_and_listing(): void {
        $controller = new VoiceProfilesController( new VoiceProfiles( new VoiceProfileSanitizer() ) );

        $this->assertFalse( $controller->check_read_permission() );
        $this->assertFalse( $controller->check_manage_permission() );

        $this->caps = array( 'statute_seo_ai_templates' );
        $this->assertTrue( $controller->check_manage_permission() );
        $created = $controller->create(
            $this->request(
                array(
                    'name'        => 'Brand',
                    'style_notes' => 'Plain.',
                )
            )
        );
        $this->assertSame( 201, $created->get_status() );
        $this->assertSame( 'Plain.', $controller->list_voices()->get_data()['voices'][0]['style_notes'] );

        $this->caps = array( 'statute_seo_optimizer' );
        $this->assertTrue( $controller->check_read_permission() );
        $this->assertSame( array( 'id', 'name', 'is_default' ), array_keys( $controller->list_voices()->get_data()['voices'][0] ) );
    }

    /**
     * Voice profile update and delete answer with the store errors.
     *
     * @return void
     */
    public function test_voice_profiles_update_and_delete(): void {
        $controller = new VoiceProfilesController( new VoiceProfiles( new VoiceProfileSanitizer() ) );
        $created    = $controller->create( $this->request( array( 'name' => 'Brand' ) ) )->get_data();

        $update = $controller->update(
            $this->request(
                array(
                    'id'   => $created['id'],
                    'name' => 'Brand voice',
                )
            )
        );
        $this->assertSame( 'Brand voice', $update->get_data()['name'] );
        $this->assertSame(
            404,
            $controller->update(
                $this->request(
                    array(
                        'id'   => 'nope',
                        'name' => 'X',
                    )
                )
            )->get_status()
        );
        $this->assertSame( 400, $controller->create( $this->request( array( 'name' => '' ) ) )->get_status() );
        $this->assertSame( 200, $controller->delete( $this->request( array( 'id' => $created['id'] ) ) )->get_status() );
        $this->assertSame( 404, $controller->delete( $this->request( array( 'id' => $created['id'] ) ) )->get_status() );
    }

    /**
     * The image routes exist and answer not implemented until the images feature ships.
     *
     * @return void
     */
    public function test_image_routes_are_stubs(): void {
        $controller = new AiImagesController();

        $this->assertFalse( $controller->check_permission() );
        $this->caps = array( 'statute_seo_optimizer', 'upload_files' );
        $this->assertTrue( $controller->check_permission() );
        $error = $controller->not_implemented();
        $this->assertSame( 'not_implemented', $error->get_error_code() );
        $this->assertSame( 501, $error->get_error_data()['status'] );
    }
}
