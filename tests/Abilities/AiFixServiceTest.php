<?php
/**
 * Tests for the AI fix service.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use Mockery\MockInterface;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\CloudAi\AiFixJobStatus;
use StatuteSeo\Abilities\CloudAi\AiFixService;
use StatuteSeo\Abilities\Definitions\CloudAiAbilities;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\BulkMeta\BulkMetaService;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\ImageAlt\ImageAltService;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\Services\BulkOptimizeService;
use WP_Error;

/**
 * Covers how each fix calls its service, records its job and shapes its
 * output, the alt text run that only sends images without alt text, and the
 * mapping of Statute Cloud refusals to ability errors.
 *
 * @covers \StatuteSeo\Abilities\CloudAi\AiFixService
 */
class AiFixServiceTest extends AbilitiesTestCase {

    use MatchesSchema;

    /**
     * Mocked bulk titles and descriptions.
     *
     * @var BulkMetaService&MockInterface
     */
    private $meta;

    /**
     * Mocked bulk Optimize.
     *
     * @var BulkOptimizeService&MockInterface
     */
    private $optimize;

    /**
     * Mocked alt text.
     *
     * @var ImageAltService&MockInterface
     */
    private $alt_text;

    /**
     * Job registry over the stubbed options.
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Alt text by attachment ID.
     *
     * @var array<int, string>
     */
    private array $alt = array();

    /**
     * Set up the mocked services.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->meta     = Mockery::mock( BulkMetaService::class );
        $this->optimize = Mockery::mock( BulkOptimizeService::class );
        $this->alt_text = Mockery::mock( ImageAltService::class );
        $this->jobs     = new JobRegistry();
        $this->alt      = array();

        Functions\when( 'rest_sanitize_boolean' )->alias(
            static function ( $value ): bool {
                return in_array( $value, array( '1', 'true', true ), true );
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id ) {
                return $this->alt[ (int) $id ] ?? '';
            }
        );
        // Posts below 500, attachments from 500, a custom type from 800, nothing above 900.
        Functions\when( 'get_post_type' )->alias(
            static function ( $id ) {
                if ( (int) $id > 900 ) {
                    return false;
                }
                if ( (int) $id >= 800 ) {
                    return 'wp_block';
                }

                return (int) $id >= 500 ? 'attachment' : 'post';
            }
        );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page', 'attachment', 'wp_block' ), true );
            }
        );
    }

    /**
     * The service over the mocks, with a cloud answering an account.
     *
     * @param array<string, mixed>|null $account Account response, or null when not connected.
     *
     * @return AiFixService Service.
     */
    private function service( ?array $account = null ): AiFixService {
        return new AiFixService( $this->meta, $this->optimize, $this->alt_text, new CloudRequirement( $this->cloud( $account ?? $this->account() ) ), $this->jobs );
    }

    /**
     * Output schema of a registered ability's run answer (not the dry run answer).
     *
     * @param string $name Ability name without the namespace.
     *
     * @return array<string, mixed> JSON Schema.
     */
    private function run_schema( string $name ): array {
        foreach ( ( new CloudAiAbilities( $this->service() ) )->definitions( $this->jobs ) as $definition ) {
            if ( 'statute-seo/' . $name === $definition->name() ) {
                return $definition->output_schema()['anyOf'][1];
            }
        }

        return array();
    }

    /**
     * Required output keys of a registered ability's run answer (not the dry run answer).
     *
     * @param string $name Ability name without the namespace.
     *
     * @return string[] Keys.
     */
    private function schema_keys( string $name ): array {
        return $this->run_schema( $name )['required'] ?? array();
    }

    /**
     * Assert an output names each ID once, in `queued` or in `skipped`.
     *
     * @param array<string, mixed> $output Ability output.
     * @param int[]                $ids    IDs the call named.
     * @param string               $id_key Key of the ID in a skipped item.
     *
     * @return void
     */
    private function assertEachIdOnce( array $output, array $ids, string $id_key ): void {
        $named = array_merge( $output['queued'], array_column( $output['skipped'], $id_key ) );
        sort( $named );
        sort( $ids );
        $this->assertSame( $ids, $named );
    }

    /**
     * The job recorded under an ID.
     *
     * @param string $job_id Job ID.
     *
     * @return array<string, mixed>|null Job.
     */
    private function job( string $job_id ): ?array {
        return $this->jobs->find( $job_id );
    }

    /**
     * Titles and descriptions default to both fields in empty mode, record the batch as a job and report the counts.
     *
     * @return void
     */
    public function test_titles_descriptions_defaults_and_job(): void {
        $this->meta->shouldReceive( 'start_with_outcomes' )->once()->with( array( 4, 5 ), 3, array( 'title', 'description' ), 'empty' )->andReturn(
            $this->ran(
                array(
                    'receipt'     => new BatchReceipt( 'batch-1', array( 4 => 'j4' ), 'queued' ),
                    'queued'      => 1,
                    'skipped'     => 1,
                    'in_progress' => 0,
                    'not_audited' => 0,
                ),
                array(
                    4 => 'queued',
                    5 => 'nothing_to_fix',
                )
            )
        );

        $outcome = $this->service()->titles_descriptions( array( 'post_ids' => array( 4, 5, 4 ) ) );

        $this->assertInstanceOf( AbilityOutcome::class, $outcome );
        $output = $outcome->output();
        $this->assertSame( $this->schema_keys( 'generate-titles-descriptions' ), array_keys( $output ) );
        $this->assertMatchesSchema( $output, $this->run_schema( 'generate-titles-descriptions' ) );
        $this->assertSame( array( 4 ), $output['queued'] );
        $this->assertSame(
            array(
                array(
                    'post_id' => 5,
                    'reason'  => 'nothing_to_fix',
                ),
            ),
            $output['skipped']
        );
        $this->assertSame( 'partial', $outcome->result() );
        $this->assertSame( array( 4 ), $outcome->object_ids(), 'The agent log names only the queued posts.' );
        $this->assertSame( $output['job_id'], $outcome->job_id() );

        $job = $this->job( $output['job_id'] );
        $this->assertSame( AiFixJobStatus::META, $job['type'] );
        $this->assertSame( 'batch-1', $job['ref'] );
        $this->assertSame( 3, $job['user_id'] );
    }

    /**
     * The fields and mode the agent chose are passed on.
     *
     * @return void
     */
    public function test_titles_descriptions_passes_fields_and_mode(): void {
        $this->meta->shouldReceive( 'start_with_outcomes' )->once()->with( array( 4 ), 3, array( 'description' ), 'failing' )->andReturn(
            $this->ran(
                array(
                    'receipt'     => new BatchReceipt( 'batch-2', array( 4 => 'j4' ), 'queued' ),
                    'queued'      => 1,
                    'skipped'     => 0,
                    'in_progress' => 0,
                    'not_audited' => 0,
                ),
                array( 4 => 'queued' )
            )
        );

        $outcome = $this->service()->titles_descriptions(
            array(
                'post_ids' => array( 4 ),
                'fields'   => array( 'description' ),
                'mode'     => 'failing',
            )
        );

        $this->assertSame( 'success', $outcome->result() );
    }

    /**
     * Optimize defaults to every group without the featured image, and records the batch.
     *
     * @return void
     */
    public function test_optimize_defaults_and_job(): void {
        $this->optimize->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 7, 8 ), 3, OptimizeMetrics::group_keys(), false )->andReturn(
            $this->ran(
                array(
                    'batch_id'    => 'batch-9',
                    'queued'      => 2,
                    'skipped'     => 0,
                    'too_long'    => 0,
                    'in_progress' => 0,
                    'not_audited' => 0,
                ),
                array(
                    7 => 'queued',
                    8 => 'queued',
                )
            )
        );

        $outcome = $this->service()->optimize( array( 'post_ids' => array( 7, 8 ) ) );

        $output = $outcome->output();
        $this->assertSame( $this->schema_keys( 'optimize-posts' ), array_keys( $output ) );
        $this->assertMatchesSchema( $output, $this->run_schema( 'optimize-posts' ) );
        $this->assertSame( array( 7, 8 ), $output['queued'] );
        $this->assertSame( array(), $output['skipped'] );
        $this->assertSame( 'success', $outcome->result() );
        $job = $this->job( $output['job_id'] );
        $this->assertSame( AiFixJobStatus::OPTIMIZE, $job['type'] );
        $this->assertSame( 'batch-9', $job['ref'] );
    }

    /**
     * Optimize passes the chosen groups and the featured image option.
     *
     * @return void
     */
    public function test_optimize_passes_groups_and_featured_image(): void {
        $this->optimize->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 7 ), 3, array( 'seo_title' ), true )->andReturn(
            $this->ran(
                array(
                    'batch_id'    => 'batch-10',
                    'queued'      => 1,
                    'skipped'     => 0,
                    'too_long'    => 0,
                    'in_progress' => 0,
                    'not_audited' => 0,
                ),
                array( 7 => 'queued' )
            )
        );

        $outcome = $this->service()->optimize(
            array(
                'post_ids'       => array( 7 ),
                'groups'         => array( 'seo_title' ),
                'featured_image' => true,
            )
        );

        $this->assertSame( 'success', $outcome->result() );
    }

    /**
     * Optimize sends only posts of the tracked types; an attachment, another type and a missing ID are skipped alike.
     *
     * @return void
     */
    public function test_optimize_skips_untracked_and_missing_ids(): void {
        $this->optimize->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 7 ), 3, OptimizeMetrics::group_keys(), false )->andReturn(
            $this->ran(
                array(
                    'batch_id'    => 'batch-11',
                    'queued'      => 1,
                    'skipped'     => 0,
                    'too_long'    => 0,
                    'in_progress' => 0,
                    'not_audited' => 0,
                ),
                array( 7 => 'queued' )
            )
        );

        $outcome = $this->service()->optimize( array( 'post_ids' => array( 7, 501, 801, 999 ) ) );

        $output = $outcome->output();
        $this->assertSame( array( 7 ), $output['queued'] );
        $this->assertSame( array( 'not_editable', 'not_editable', 'not_editable' ), array_column( $output['skipped'], 'reason' ) );
        $this->assertSame( array( 501, 801, 999 ), array_column( $output['skipped'], 'post_id' ) );
        $this->assertSame( 'partial', $outcome->result() );
    }

    /**
     * Optimize names each post once: an untracked, an uneditable and a never audited post are skipped with their reason.
     *
     * The uneditable post and the untracked one read alike, so the answer
     * never tells which IDs exist.
     *
     * @return void
     */
    public function test_optimize_names_each_post_once_with_its_reason(): void {
        $this->optimize->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 9, 10, 7 ), 3, OptimizeMetrics::group_keys(), false )->andReturn(
            $this->ran(
                array(
                    'batch_id'    => 'batch-12',
                    'queued'      => 1,
                    'skipped'     => 1,
                    'too_long'    => 0,
                    'in_progress' => 0,
                    'not_audited' => 1,
                ),
                array(
                    7  => 'queued',
                    9  => 'not_editable',
                    10 => 'not_audited',
                )
            )
        );

        $output = $this->service()->optimize( array( 'post_ids' => array( 801, 9, 10, 7 ) ) )->output();

        $this->assertMatchesSchema( $output, $this->run_schema( 'optimize-posts' ) );
        $this->assertEachIdOnce( $output, array( 801, 9, 10, 7 ), 'post_id' );
        $this->assertSame( array( 7 ), $output['queued'] );
        $this->assertSame(
            array(
                array(
                    'post_id' => 801,
                    'reason'  => 'not_editable',
                ),
                array(
                    'post_id' => 9,
                    'reason'  => 'not_editable',
                ),
                array(
                    'post_id' => 10,
                    'reason'  => 'not_audited',
                ),
            ),
            $output['skipped']
        );
    }

    /**
     * Optimize of only untracked or missing IDs sends nothing and lists each as not editable, without a job.
     *
     * @return void
     */
    public function test_optimize_of_only_missing_ids_sends_nothing(): void {
        $this->optimize->shouldReceive( 'queue_with_outcomes' )->once()->with( array(), 3, OptimizeMetrics::group_keys(), false )->andReturn( $this->ran( new WP_Error( 'no_valid_posts', 'Nothing to optimize' ), array() ) );

        $outcome = $this->service()->optimize( array( 'post_ids' => array( 501, 999 ) ) );

        $output = $outcome->output();
        $this->assertMatchesSchema( $output, $this->run_schema( 'optimize-posts' ) );
        $this->assertNull( $output['job_id'] );
        $this->assertSame( array(), $output['queued'] );
        $this->assertSame( array( 'not_editable', 'not_editable' ), array_column( $output['skipped'], 'reason' ) );
        $this->assertSame( 'partial', $outcome->result() );
        $this->assertSame( array(), $this->options, 'No job is recorded.' );
    }

    /**
     * Optimize of posts that cannot be sent names each with its reason instead of refusing the call.
     *
     * @return void
     */
    public function test_optimize_with_nothing_to_send_lists_the_reasons(): void {
        $this->optimize->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 9, 10 ), 3, OptimizeMetrics::group_keys(), false )->andReturn(
            $this->ran(
                new WP_Error( 'no_valid_posts', 'Nothing to optimize yet' ),
                array(
                    9  => 'not_editable',
                    10 => 'not_audited',
                )
            )
        );

        $outcome = $this->service()->optimize( array( 'post_ids' => array( 9, 10, 801 ) ) );
        $output  = $outcome->output();

        $this->assertSame( array(), $outcome->object_ids(), 'A run that queued nothing names no post in the agent log.' );
        $this->assertEachIdOnce( $output, array( 9, 10, 801 ), 'post_id' );
        $this->assertSame( array( 'not_editable', 'not_audited', 'not_editable' ), array_column( $output['skipped'], 'reason' ) );
    }

    /**
     * Alt text sends only the images without alt text and records them as the job.
     *
     * @return void
     */
    public function test_alt_text_sends_images_without_alt(): void {
        $this->alt[501] = 'A cat';
        $this->caps[]   = 'edit_post';
        $this->alt_text->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 500, 502 ), 3, false )->andReturn(
            $this->ran(
                $this->alt_result( 2 ),
                array(
                    500 => 'queued',
                    502 => 'queued',
                )
            )
        );

        $outcome = $this->service()->alt_text( array( 'attachment_ids' => array( 500, 501, 502 ) ) );

        $output = $outcome->output();
        $this->assertSame( $this->schema_keys( 'generate-alt-text' ), array_keys( $output ) );
        $this->assertMatchesSchema( $output, $this->run_schema( 'generate-alt-text' ) );
        $this->assertSame( array( 500, 502 ), $output['queued'] );
        $this->assertSame(
            array(
                array(
                    'attachment_id' => 501,
                    'reason'        => 'has_alt',
                ),
            ),
            $output['skipped']
        );
        $this->assertNull( $output['error'] );
        $this->assertSame( 'success', $outcome->result() );
        $job = $this->job( $output['job_id'] );
        $this->assertSame( AiFixJobStatus::ALT_TEXT, $job['type'] );
        $this->assertSame( '500,502', $job['ref'] );
    }

    /**
     * With nothing to send, no job is recorded.
     *
     * @return void
     */
    public function test_alt_text_without_work_has_no_job(): void {
        $this->alt[500] = 'A cat';
        $this->alt_text->shouldReceive( 'queue_with_outcomes' )->once()->with( array(), 3, false )->andReturn( $this->ran( $this->alt_result( 0 ), array() ) );

        $outcome = $this->service()->alt_text( array( 'attachment_ids' => array( 500 ) ) );

        $this->assertNull( $outcome->output()['job_id'] );
        $this->assertSame( '', $outcome->job_id() );
    }

    /**
     * An image with alt text the user cannot edit is skipped like a missing ID, so the answer never tells that it exists.
     *
     * @return void
     */
    public function test_alt_text_of_an_uneditable_image_with_alt_reads_as_not_editable(): void {
        $this->alt[500] = 'A cat';
        $this->alt[501] = 'A dog';
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = 0 ): bool {
                return 'edit_post' === $cap && 500 === $id;
            }
        );
        $this->alt_text->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 999 ), 3, false )->andReturn( $this->ran( $this->alt_result( 0 ), array( 999 => 'not_editable' ) ) );

        $output = $this->service()->alt_text( array( 'attachment_ids' => array( 500, 501, 999 ) ) )->output();

        $this->assertMatchesSchema( $output, $this->run_schema( 'generate-alt-text' ) );
        $this->assertEachIdOnce( $output, array( 500, 501, 999 ), 'attachment_id' );
        $this->assertSame( array( 'has_alt', 'not_editable', 'not_editable' ), array_column( $output['skipped'], 'reason' ) );
    }

    /**
     * A cloud error after some images were queued is a partial success with the job and the reason.
     *
     * @return void
     */
    public function test_alt_text_stopped_part_way_is_partial(): void {
        $this->alt_text->shouldReceive( 'queue_with_outcomes' )->once()->andReturn(
            $this->ran(
                $this->alt_result( 1, new WP_Error( 'http_error', 'Out of credits', array( 'status' => 402 ) ) ),
                array(
                    500 => 'queued',
                    502 => 'not_sent',
                )
            )
        );

        $outcome = $this->service()->alt_text( array( 'attachment_ids' => array( 500, 502 ) ) );

        $this->assertInstanceOf( AbilityOutcome::class, $outcome );
        $this->assertMatchesSchema( $outcome->output(), $this->run_schema( 'generate-alt-text' ) );
        $this->assertSame( array( 500 ), $outcome->output()['queued'] );
        $this->assertSame( 'not_sent', $outcome->output()['skipped'][0]['reason'] );
        $this->assertSame( 'partial', $outcome->result() );
        $this->assertSame( array( 500 ), $outcome->object_ids(), 'The agent log names only the images sent.' );
        $this->assertSame( '500', $this->job( $outcome->output()['job_id'] )['ref'], 'The job follows only the images sent.' );
        $this->assertNotNull( $outcome->output()['job_id'] );
        $this->assertStringContainsString( 'enough Statute Cloud credits', $outcome->output()['error'] );
        $this->assertStringNotContainsString( 'nothing was run or charged', $outcome->output()['error'] );
    }

    /**
     * A cloud error before any image was queued is returned as the ability error.
     *
     * @return void
     */
    public function test_alt_text_refused_returns_error(): void {
        $this->alt_text->shouldReceive( 'queue_with_outcomes' )->once()->andReturn(
            $this->ran(
                $this->alt_result(
                    0,
                    new WP_Error(
                        'http_error',
                        'Upgrade',
                        array(
                            'status'        => 426,
                            'code'          => 'plan_upgrade_required',
                            'required_plan' => 'starter',
                        )
                    )
                ),
                array()
            )
        );

        $result = $this->service()->alt_text( array( 'attachment_ids' => array( 500 ) ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'plan_required', $result->get_error_code() );
        $this->assertSame( 'starter', $result->get_error_data()['plan'] );
    }

    /**
     * Statute Cloud refusals become ability errors; other errors keep only their mapped code and message with a status.
     *
     * @return void
     */
    public function test_cloud_errors_are_mapped(): void {
        $this->meta->shouldReceive( 'start_with_outcomes' )->andReturn(
            $this->ran( new WP_Error( 'not_connected', 'Connect first' ), array() ),
            $this->ran(
                new WP_Error(
                    'http_error',
                    'Pay',
                    array(
                        'status'         => 402,
                        'credit_balance' => 3,
                    )
                ),
                array()
            ),
            $this->ran(
                new WP_Error(
                    'api_error',
                    'Raw cloud text',
                    array(
                        'status'         => 423,
                        'code'           => 'site_locked',
                        'credit_balance' => 9,
                    )
                ),
                array()
            )
        );
        $service = $this->service( null );
        $input   = array( 'post_ids' => array( 4 ) );

        $not_connected = $service->titles_descriptions( $input );
        $this->assertSame( 'not_connected', $not_connected->get_error_code() );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai', $not_connected->get_error_data()['connect_url'] );

        $credits = $service->titles_descriptions( $input );
        $this->assertSame( 'insufficient_credits', $credits->get_error_code() );
        $this->assertSame( 3, $credits->get_error_data()['balance'] );

        $locked = $service->titles_descriptions( $input );
        $this->assertSame( 'site_locked', $locked->get_error_code() );
        $this->assertStringNotContainsString( 'Raw cloud text', $locked->get_error_message() );
        $this->assertSame( array( 'status' => 423 ), $locked->get_error_data() );
        $this->assertSame( array(), $this->options );
    }

    /**
     * Titles and descriptions with no post to send names each post with its reason, without a job.
     *
     * @return void
     */
    public function test_titles_descriptions_with_nothing_to_send_lists_the_reasons(): void {
        $this->meta->shouldReceive( 'start_with_outcomes' )->once()->andReturn(
            $this->ran(
                new WP_Error( 'no_valid_posts', 'Nothing to generate' ),
                array(
                    4 => 'in_progress',
                    5 => 'not_editable',
                )
            )
        );

        $outcome = $this->service()->titles_descriptions( array( 'post_ids' => array( 4, 5 ) ) );

        $output = $outcome->output();
        $this->assertMatchesSchema( $output, $this->run_schema( 'generate-titles-descriptions' ) );
        $this->assertNull( $output['job_id'] );
        $this->assertSame( array( 'in_progress', 'not_editable' ), array_column( $output['skipped'], 'reason' ) );
        $this->assertSame( 'partial', $outcome->result() );
        $this->assertSame( array(), $this->options, 'No job is recorded.' );
    }

    /**
     * What a service returns with the outcome of each item.
     *
     * @param array<string, mixed>|WP_Error $result   The result the service returns without outcomes.
     * @param array<int, string>            $outcomes Outcome by ID.
     *
     * @return array{result: array<string, mixed>|WP_Error, outcomes: array<int, string>} Result and outcomes.
     */
    private function ran( $result, array $outcomes ): array {
        return array(
            'result'   => $result,
            'outcomes' => $outcomes,
        );
    }

    /**
     * An alt text service result.
     *
     * @param int           $queued Images queued.
     * @param WP_Error|null $error  Error that stopped the run.
     *
     * @return array<string, mixed> Result.
     */
    private function alt_result( int $queued, ?WP_Error $error = null ): array {
        return array(
            'queued'      => $queued,
            'has_alt'     => 0,
            'in_progress' => 0,
            'unsupported' => 0,
            'over_limit'  => 0,
            'failed'      => 0,
            'out_of_time' => 0,
            'error'       => $error,
        );
    }
}
