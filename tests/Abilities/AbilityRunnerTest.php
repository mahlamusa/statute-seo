<?php
/**
 * Tests for the ability runner.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use RuntimeException;
use WP_Error;

/**
 * Covers the execute wrapper with fixture definitions: one log row per write
 * run (success, partial and error), none for reads, guard refusals, credit
 * refusals and dry runs.
 *
 * @covers \StatuteSeo\Abilities\AbilityRunner
 * @covers \StatuteSeo\Abilities\Log\AbilityLogRepository
 */
class AbilityRunnerTest extends AbilitiesTestCase {

    /**
     * Times the fixture execute callback ran.
     *
     * @var int
     */
    private int $calls = 0;

    /**
     * Runner over the mocked cloud and the fake log table.
     *
     * @param array<string, mixed>|null $account Account response, or null when not connected.
     *
     * @return AbilityRunner Runner.
     */
    private function runner( ?array $account = null ): AbilityRunner {
        return new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( $account ?? $this->account() ) ) ), new AbilityLogRepository(), new JobRegistry() );
    }

    /**
     * Fixture definition whose callback answers a given outcome.
     *
     * @param array<string, bool>     $annotations Annotations.
     * @param AbilityOutcome|WP_Error $outcome     What the callback answers.
     *
     * @return AbilityDefinition Definition.
     */
    private function fixture( array $annotations, $outcome ): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/fixture',
            'Fixture',
            'A fixture ability.',
            array(
                'type'       => 'object',
                'properties' => array(
                    'allowed' => array( 'type' => 'boolean' ),
                    'confirm' => array( 'type' => 'boolean' ),
                ),
            ),
            array( 'type' => 'object' ),
            $annotations,
            static function ( array $input ): bool {
                return ! empty( $input['allowed'] );
            },
            function () use ( $outcome ) {
                ++$this->calls;
                return $outcome;
            }
        ) )->with_object_type( 'post' );
    }

    /**
     * A successful write is logged with its objects, credits and job.
     *
     * @return void
     */
    public function test_write_success_is_logged(): void {
        $outcome = AbilityOutcome::of( array( 'saved' => true ) )->with_object_ids( range( 1, 600 ) )->with_credits( 4 )->with_job_id( 'job-1' );

        $output = $this->runner()->run( $this->fixture( AbilityDefinition::WRITE, $outcome ), array() );

        $this->assertSame( array( 'saved' => true ), $output );
        $this->assertCount( 1, $this->db->rows );
        $row = $this->db->rows[1];
        $this->assertSame( 3, $row['user_id'] );
        $this->assertSame( 'statute-seo/fixture', $row['ability'] );
        $this->assertSame( 'post', $row['object_type'] );
        $this->assertCount( 500, json_decode( $row['object_ids'], true ) );
        $this->assertSame( 4, $row['credits'] );
        $this->assertNull( $row['credit_estimate'] );
        $this->assertSame( 'success', $row['result'] );
        $this->assertNull( $row['error_code'] );
        $this->assertSame( 'job-1', $row['job_id'] );
    }

    /**
     * A partial write is logged as partial.
     *
     * @return void
     */
    public function test_partial_write_is_logged_as_partial(): void {
        $this->runner()->run( $this->fixture( AbilityDefinition::DESTRUCTIVE, AbilityOutcome::of( array() )->partial() ), array() );

        $this->assertSame( 'partial', $this->db->rows[1]['result'] );
    }

    /**
     * A write the service refuses is logged as an error with its code, and the error is returned.
     *
     * @return void
     */
    public function test_write_error_is_logged(): void {
        $result = $this->runner()->run( $this->fixture( AbilityDefinition::WRITE, AbilityError::create( 'not_found' ) ), array() );

        $this->assertSame( 'not_found', $result->get_error_code() );
        $this->assertSame( 'error', $this->db->rows[1]['result'] );
        $this->assertSame( 'not_found', $this->db->rows[1]['error_code'] );
        $this->assertSame( '[]', $this->db->rows[1]['object_ids'] );
    }

    /**
     * A read is never logged.
     *
     * @return void
     */
    public function test_read_is_not_logged(): void {
        $output = $this->runner()->run( $this->fixture( AbilityDefinition::READ, AbilityOutcome::of( array( 'title' => 'Hi' ) ) ), null );

        $this->assertSame( array( 'title' => 'Hi' ), $output );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A guard refusal stops the run before the callback and is not logged.
     *
     * @return void
     */
    public function test_guard_refusal_is_not_logged(): void {
        $definition = $this->fixture( AbilityDefinition::DESTRUCTIVE, AbilityOutcome::of( array() ) )->with_guard(
            static function ( array $input ) {
                return empty( $input['confirm'] ) ? AbilityError::create( 'confirmation_required', array( 'reason' => 'noindex' ) ) : null;
            }
        );

        $refused = $this->runner()->run( $definition, array() );
        $this->assertSame( 'confirmation_required', $refused->get_error_code() );
        $this->assertSame( 0, $this->calls );
        $this->assertSame( array(), $this->db->rows );

        $this->runner()->run( $definition, array( 'confirm' => true ) );
        $this->assertSame( 1, $this->calls );
        $this->assertCount( 1, $this->db->rows );
    }

    /**
     * A credit refusal runs and charges nothing and is not logged.
     *
     * @return void
     */
    public function test_credit_refusal_is_not_logged(): void {
        $definition = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array() )->with_credits( 200 ) )->spends_credits(
            static function (): int {
                return 200;
            },
            ''
        );

        $refused = $this->runner()->run( $definition, array( 'max_credits' => 150 ) );

        $this->assertSame( 'credit_budget_exceeded', $refused->get_error_code() );
        $this->assertSame( 0, $this->calls );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A dry run answers the estimate without running or logging.
     *
     * @return void
     */
    public function test_dry_run_is_not_a_run(): void {
        $definition = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array() ) )->spends_credits(
            static function (): int {
                return 20;
            },
            ''
        );

        $output = $this->runner()->run(
            $definition,
            array(
                'max_credits' => 30,
                'dry_run'     => true,
            )
        );

        $this->assertSame(
            array(
                'dry_run'     => true,
                'estimate'    => 20,
                'max_credits' => 30,
                'ceiling'     => 50,
                'balance'     => 500,
            ),
            $output
        );
        $this->assertSame( 0, $this->calls );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * The string and integer forms of a true dry_run, with max_credits as a string.
     *
     * @return array<string, array{0: mixed}> Value sent.
     */
    public static function string_dry_runs(): array {
        return array(
            'string true' => array( 'true' ),
            'string 1'    => array( '1' ),
            'integer 1'   => array( 1 ),
        );
    }

    /**
     * A dry run sent as a string or integer answers the estimate and never runs the callback.
     *
     * @dataProvider string_dry_runs
     *
     * @param mixed $dry_run Value sent.
     *
     * @return void
     */
    public function test_string_dry_run_is_not_a_run( $dry_run ): void {
        $definition = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array() ) )->spends_credits(
            static function (): int {
                return 20;
            },
            ''
        );

        $output = $this->runner()->run(
            $definition,
            array(
                'max_credits' => '30',
                'dry_run'     => $dry_run,
            )
        );

        $this->assertSame(
            array(
                'dry_run'     => true,
                'estimate'    => 20,
                'max_credits' => 30,
                'ceiling'     => 50,
                'balance'     => 500,
            ),
            $output
        );
        $this->assertSame( 0, $this->calls );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * Definition whose permission and execute callbacks record the input they get.
     *
     * @param array<int, array<string|int, mixed>> $seen Inputs the callbacks got, permission first.
     *
     * @return AbilityDefinition Definition.
     */
    private function recorder( array &$seen ): AbilityDefinition {
        return new AbilityDefinition(
            'statute-seo/recorder',
            'Recorder',
            'Records its input.',
            array(
                'type'       => 'object',
                'properties' => array(
                    'post_id'  => array( 'type' => 'integer' ),
                    'post_ids' => array(
                        'type'  => 'array',
                        'items' => array( 'type' => 'integer' ),
                    ),
                    'ratio'    => array( 'type' => 'number' ),
                    'slug'     => array( 'type' => 'string' ),
                    'either'   => array( 'type' => array( 'string', 'integer' ) ),
                    'maybe_id' => array( 'type' => array( 'integer', 'null' ) ),
                    'meta'     => array(
                        'type'       => 'object',
                        'properties' => array(
                            'noindex' => array( 'type' => 'boolean' ),
                            'title'   => array( 'type' => 'string' ),
                        ),
                    ),
                ),
            ),
            array( 'type' => 'object' ),
            AbilityDefinition::WRITE,
            static function ( array $input ) use ( &$seen ): bool {
                $seen[] = $input;
                return true;
            },
            static function ( array $input ) use ( &$seen ): AbilityOutcome {
                $seen[] = $input;
                return AbilityOutcome::of( array() );
            }
        );
    }

    /**
     * String integers, booleans and lists reach the callbacks typed, at any depth, and string properties stay strings.
     *
     * @return void
     */
    public function test_input_is_cast_to_the_schema(): void {
        $seen       = array();
        $definition = $this->recorder( $seen );
        $input      = array(
            'post_id'  => '12',
            'post_ids' => '3,4',
            'ratio'    => '1.5',
            'slug'     => '0123',
            'either'   => '123',
            'maybe_id' => '7',
            'meta'     => (object) array(
                'noindex' => 'false',
                'title'   => '42',
            ),
        );
        $expected   = array(
            'post_id'  => 12,
            'post_ids' => array( 3, 4 ),
            'ratio'    => 1.5,
            'slug'     => '0123',
            'either'   => '123',
            'maybe_id' => 7,
            'meta'     => array(
                'noindex' => false,
                'title'   => '42',
            ),
        );

        $this->assertTrue( $this->runner()->permit( $definition, $input ) );
        $this->runner()->run( $definition, $input );

        $this->assertSame( array( $expected, $expected ), $seen );
    }

    /**
     * Input that is already typed reaches the callback unchanged.
     *
     * @return void
     */
    public function test_typed_input_is_unchanged(): void {
        $seen  = array();
        $input = array(
            'post_id'  => 12,
            'post_ids' => array( 3, 4 ),
            'slug'     => 'about',
            'either'   => 5,
            'maybe_id' => null,
            'meta'     => array( 'noindex' => true ),
        );

        $this->runner()->run( $this->recorder( $seen ), $input );

        $this->assertSame( array( $input ), $seen );
    }

    /**
     * Input the sanitizer refuses, even deep inside, is invalid input with the sanitizer's message as the reason: nothing runs, nothing is logged, and the permission check gets the input as sent.
     *
     * @return void
     */
    public function test_input_the_sanitizer_refuses_is_invalid(): void {
        Functions\when( 'rest_sanitize_value_from_schema' )->justReturn( array( 'post_ids' => array( new WP_Error( 'rest_duplicate_items', 'Duplicate.' ) ) ) );
        $seen       = array();
        $definition = $this->recorder( $seen );

        $error = $this->runner()->run( $definition, array( 'post_ids' => '3,03' ) );
        $this->assertSame( 'invalid_input', $error->get_error_code() );
        $this->assertSame( 'Duplicate.', $error->get_error_data()['reason'] );
        $this->assertStringEndsWith( '(reason: Duplicate.)', $error->get_error_message() );
        $this->assertSame( array(), $seen );
        $this->assertSame( array(), $this->db->rows );

        $this->assertTrue( $this->runner()->permit( $definition, array( 'post_ids' => '3,03' ) ) );
        $this->assertSame( array( array( 'post_ids' => '3,03' ) ), $seen );
    }

    /**
     * The guards and the credit estimator get the cast input, so a string boolean confirms and a string list is counted.
     *
     * @return void
     */
    public function test_guards_and_estimator_get_cast_input(): void {
        $seen       = array();
        $estimated  = null;
        $definition = $this->recorder( $seen )->with_guard(
            static function ( array $input ) {
                return true === ( $input['meta']['noindex'] ?? null ) ? null : AbilityError::create( 'confirmation_required' );
            }
        )->spends_credits(
            static function ( array $input ) use ( &$estimated ): int {
                $estimated = $input;
                return 10 * count( $input['post_ids'] );
            },
            ''
        );

        $output = $this->runner()->run(
            $definition,
            array(
                'post_ids'    => '3,4',
                'meta'        => array( 'noindex' => 'true' ),
                'max_credits' => '25',
                'dry_run'     => 'true',
            )
        );

        $this->assertSame( 20, $output['estimate'] );
        $this->assertSame( 25, $output['max_credits'] );
        $this->assertSame(
            array(
                'post_ids'    => array( 3, 4 ),
                'meta'        => array( 'noindex' => true ),
                'max_credits' => 25,
                'dry_run'     => true,
            ),
            $estimated
        );
        $this->assertSame( array(), $seen );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A paid run within the limits runs and logs the credits charged.
     *
     * @return void
     */
    public function test_paid_run_logs_credits(): void {
        $definition = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array() )->with_credits( 12 ) )->spends_credits(
            static function (): int {
                return 20;
            },
            ''
        );

        $this->runner()->run( $definition, array( 'max_credits' => 30 ) );

        $this->assertSame( 1, $this->calls );
        $this->assertSame( 12, $this->db->rows[1]['credits'] );
        $this->assertSame( 20, $this->db->rows[1]['credit_estimate'] );
    }

    /**
     * A paid run that fails logs no estimate, like it logs no credits.
     *
     * @return void
     */
    public function test_failed_paid_run_logs_no_estimate(): void {
        $definition = $this->fixture( AbilityDefinition::WRITE, AbilityError::create( 'not_found' ) )->spends_credits(
            static function (): int {
                return 20;
            },
            ''
        );

        $this->runner()->run( $definition, array( 'max_credits' => 30 ) );

        $this->assertSame( 'error', $this->db->rows[1]['result'] );
        $this->assertNull( $this->db->rows[1]['credit_estimate'] );
    }

    /**
     * A paid job ability logs its estimate only when it started a job, since a run that sent nothing can charge nothing.
     *
     * @return void
     */
    public function test_paid_job_run_without_a_job_logs_no_estimate(): void {
        $estimator = static function (): int {
            return 20;
        };
        $resolver  = static function (): array {
            return array( 'status' => 'queued' );
        };
        $idle      = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array( 'job_id' => null ) )->partial() )
            ->spends_credits( $estimator, '' )
            ->with_job_type( 'fixture', $resolver );

        $this->runner()->run( $idle, array( 'max_credits' => 30 ) );

        $this->assertSame( 'partial', $this->db->rows[1]['result'] );
        $this->assertNull( $this->db->rows[1]['credit_estimate'] );

        $started = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array() )->with_job_id( 'job-1' ) )
            ->spends_credits( $estimator, '' )
            ->with_job_type( 'fixture', $resolver );

        $this->runner()->run( $started, array( 'max_credits' => 30 ) );

        $this->assertSame( 20, $this->db->rows[2]['credit_estimate'] );
    }

    /**
     * A paid job run that follows a run already running logs no estimate, as it sent and charged nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_paid_job_run_that_follows_a_running_job_logs_no_estimate(): void {
        $estimator = static function (): int {
            return 20;
        };
        $resolver  = static function (): array {
            return array( 'status' => 'queued' );
        };
        $followed  = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array( 'already_running' => true ) )->with_job_id( 'job-1' ) )
            ->spends_credits( $estimator, '' )
            ->with_job_type( 'fixture', $resolver );

        $this->runner()->run( $followed, array( 'max_credits' => 30 ) );

        $this->assertSame( 'success', $this->db->rows[1]['result'] );
        $this->assertSame( 'job-1', $this->db->rows[1]['job_id'] );
        $this->assertNull( $this->db->rows[1]['credit_estimate'] );

        $started = $this->fixture( AbilityDefinition::WRITE, AbilityOutcome::of( array( 'already_running' => false ) )->with_job_id( 'job-2' ) )
            ->spends_credits( $estimator, '' )
            ->with_job_type( 'fixture', $resolver );

        $this->runner()->run( $started, array( 'max_credits' => 30 ) );

        $this->assertSame( 20, $this->db->rows[2]['credit_estimate'] );
    }

    /**
     * The permission check gets the input as an array and answers a boolean or an error.
     *
     * @return void
     */
    public function test_permit(): void {
        $definition = $this->fixture( AbilityDefinition::READ, AbilityOutcome::of( array() ) );

        $this->assertTrue( $this->runner()->permit( $definition, array( 'allowed' => 1 ) ) );
        $this->assertFalse( $this->runner()->permit( $definition, null ) );
    }

    /**
     * A write callback that throws is answered and logged as an exception error.
     *
     * @return void
     */
    public function test_throwing_write_is_logged(): void {
        $definition = new AbilityDefinition(
            'statute-seo/throws',
            'Throws',
            'Throws.',
            array( 'type' => 'object' ),
            array(),
            AbilityDefinition::WRITE,
            '__return_true',
            static function (): AbilityOutcome {
                throw new RuntimeException( 'Boom.' );
            }
        );

        $result = $this->runner()->run( $definition, array() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'exception', $result->get_error_code() );
        $this->assertStringNotContainsString( 'Boom.', $result->get_error_message() );
        $this->assertSame( 500, $result->get_error_data()['status'] );
        $this->assertSame( 'error', $this->db->rows[1]['result'] );
        $this->assertSame( 'exception', $this->db->rows[1]['error_code'] );
    }

    /**
     * A callback that answers something else than an outcome or an error is answered as an exception error.
     *
     * @return void
     */
    public function test_bad_callback_return_is_an_error(): void {
        $definition = new AbilityDefinition(
            'statute-seo/bad',
            'Bad',
            'Bad.',
            array( 'type' => 'object' ),
            array(),
            AbilityDefinition::READ,
            '__return_true',
            static function (): array {
                return array();
            }
        );

        $result = $this->runner()->run( $definition, array() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'exception', $result->get_error_code() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A guard or permission callback that throws is answered as an exception error and nothing is logged.
     *
     * @return void
     */
    public function test_throwing_guard_and_permission_are_errors(): void {
        $throw      = static function () {
            throw new RuntimeException( 'Guard boom.' );
        };
        $definition = ( new AbilityDefinition(
            'statute-seo/guarded',
            'Guarded',
            'Guarded.',
            array( 'type' => 'object' ),
            array(),
            AbilityDefinition::WRITE,
            $throw,
            static function (): AbilityOutcome {
                return AbilityOutcome::of( array() );
            }
        ) )->with_guard( $throw );

        $result = $this->runner()->run( $definition, array() );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'exception', $result->get_error_code() );
        $this->assertSame( array(), $this->db->rows );

        $denied = $this->runner()->permit( $definition, array() );
        $this->assertInstanceOf( WP_Error::class, $denied );
        $this->assertSame( 'exception', $denied->get_error_code() );
        $this->assertStringNotContainsString( 'Guard boom.', $denied->get_error_message() );
    }
}
