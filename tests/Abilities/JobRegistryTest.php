<?php
/**
 * Tests for the job registry and the get-job-status ability.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Closure;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\Definitions\JobAbilities;
use StatuteSeo\Abilities\Support\JobRegistry;
use WP_Error;

/**
 * Covers job IDs, the 7-day expiry, who may read a job (the starting user or an
 * administrator, while the starting ability still allows its input), the
 * resolvers and the prune.
 *
 * @covers \StatuteSeo\Abilities\Support\JobRegistry
 * @covers \StatuteSeo\Abilities\Definitions\JobAbilities
 */
class JobRegistryTest extends AbilitiesTestCase {

    /**
     * Set up the capability of the starting ability.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->caps[] = 'statute_seo_site_auditor';
    }

    /**
     * Registry with a `site_audit` resolver reporting half done.
     *
     * The starting ability's permission needs the `statute_seo_site_auditor` capability,
     * and `edit_post_<id>` for a `post_id` in the input.
     *
     * @return JobRegistry Registry.
     */
    private function registry(): JobRegistry {
        $jobs = new JobRegistry();
        $jobs->add_resolver(
            'site_audit',
            static function ( array $job ): array {
                return array(
                    'status'   => 'running',
                    'progress' => array(
                        'done'  => '5',
                        'total' => 10,
                    ),
                    'result'   => array( 'run' => $job['ref'] ),
                );
            },
            self::permission()
        );

        return $jobs;
    }

    /**
     * Permission check of the test start ability.
     *
     * @return Closure Given the input; whether the current user may run the ability.
     */
    private static function permission(): Closure {
        return static function ( array $input ): bool {
            return current_user_can( 'statute_seo_site_auditor' ) && ( ! isset( $input['post_id'] ) || current_user_can( 'edit_post_' . $input['post_id'] ) );
        };
    }

    /**
     * A permission check that allows anyone.
     *
     * @return Closure Always true.
     */
    private static function anyone(): Closure {
        return static function (): bool {
            return true;
        };
    }

    /**
     * Create a job and store the input it was started with, as the runner does.
     *
     * @param JobRegistry          $jobs    Registry.
     * @param string               $type    Job type.
     * @param string               $ref     Underlying work.
     * @param int                  $user_id Starting user.
     * @param array<string, mixed> $input   Input of the start run.
     *
     * @return string Job ID.
     */
    private function start( JobRegistry $jobs, string $type, string $ref, int $user_id, array $input = array() ): string {
        $job_id = $jobs->create( $type, $ref, $user_id );
        $jobs->remember_input( $job_id, $input );

        return $job_id;
    }

    /**
     * A job gets a UUID v4 and an option that is not autoloaded under the plugin prefix.
     *
     * @return void
     */
    public function test_create_and_find(): void {
        $jobs   = $this->registry();
        $job_id = $this->start( $jobs, 'site_audit', 'run-9', 3, array( 'post_id' => 4 ) );

        $this->assertMatchesRegularExpression( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $job_id );
        $this->assertArrayHasKey( 'statute_seo_ability_job_' . $job_id, $this->options );

        $job = $jobs->find( $job_id );
        $this->assertSame( 'site_audit', $job['type'] );
        $this->assertSame( 'run-9', $job['ref'] );
        $this->assertSame( 3, $job['user_id'] );
        $this->assertSame( array( 'post_id' => 4 ), $job['input'] );
        $this->assertNull( $jobs->find( 'not-a-uuid' ) );
    }

    /**
     * The status of a job whose start input was never stored is not found.
     *
     * @return void
     */
    public function test_job_without_input_is_not_found(): void {
        $jobs   = $this->registry();
        $job_id = $jobs->create( 'site_audit', 'run-9', 3 );

        $this->assertNull( $jobs->find( $job_id )['input'] );
        $this->assertSame( 'job_not_found', $jobs->status( $job_id )->get_error_code() );

        $jobs->remember_input( '00000000-0000-4000-8000-000000000000', array() );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . '00000000-0000-4000-8000-000000000000', $this->options );
    }

    /**
     * Losing the starting ability's capability cuts off the job.
     *
     * @return void
     */
    public function test_revoked_capability_hides_the_job(): void {
        $jobs   = $this->registry();
        $job_id = $this->start( $jobs, 'site_audit', 'run-9', 3 );
        $this->assertSame( 'running', $jobs->status( $job_id )['status'] );

        $this->caps = array( 'read' );

        $this->assertSame( 'job_not_found', $jobs->status( $job_id )->get_error_code() );
    }

    /**
     * The permission is checked again for the input the job was started with.
     *
     * @return void
     */
    public function test_lost_access_to_the_input_hides_the_job(): void {
        $jobs   = $this->registry();
        $checks = array();
        $jobs->add_resolver(
            'site_audit',
            static function (): array {
                return array( 'status' => 'complete' );
            },
            static function ( array $input ) use ( &$checks ): bool {
                $checks[] = $input;

                return ( self::permission() )( $input );
            }
        );
        $this->caps[] = 'edit_post_4';
        $job_id       = $this->start( $jobs, 'site_audit', 'run-9', 3, array( 'post_id' => 4 ) );
        $this->assertSame( 'complete', $jobs->status( $job_id )['status'] );

        $this->caps = array( 'read', 'statute_seo_site_auditor' );

        $this->assertSame( 'job_not_found', $jobs->status( $job_id )->get_error_code() );
        $this->assertSame( array( array( 'post_id' => 4 ), array( 'post_id' => 4 ) ), $checks );
    }

    /**
     * An administrator reading another user's job is checked against the stored input too.
     *
     * @return void
     */
    public function test_admin_reading_another_users_job_needs_the_permission(): void {
        $jobs       = $this->registry();
        $job_id     = $this->start( $jobs, 'site_audit', 'run-9', 8, array( 'post_id' => 4 ) );
        $this->caps = array( 'read', 'manage_options', 'statute_seo_site_auditor', 'edit_post_4' );

        $this->assertSame( 'running', $jobs->status( $job_id )['status'] );

        $this->caps = array( 'read', 'manage_options', 'statute_seo_site_auditor' );
        $this->assertSame( 'job_not_found', $jobs->status( $job_id )->get_error_code() );
    }

    /**
     * The starting user reads the status, shaped and normalised.
     *
     * @return void
     */
    public function test_owner_reads_status(): void {
        $jobs   = $this->registry();
        $job_id = $this->start( $jobs, 'site_audit', 'run-9', 3 );

        $status = $jobs->status( $job_id );

        $this->assertSame( $job_id, $status['job_id'] );
        $this->assertSame( 'running', $status['status'] );
        $this->assertSame(
            array(
                'done'  => 5,
                'total' => 10,
            ),
            $status['progress']
        );
        $this->assertSame( array( 'run' => 'run-9' ), $status['result'] );
        $this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT/', $status['started_at'] );
    }

    /**
     * Another user gets job_not_found; an administrator may read it.
     *
     * @return void
     */
    public function test_only_owner_or_admin_reads(): void {
        $jobs   = $this->registry();
        $job_id = $this->start( $jobs, 'site_audit', 'run-9', 8 );

        $this->assertSame( 'job_not_found', $jobs->status( $job_id )->get_error_code() );

        $this->caps[] = 'manage_options';
        $this->assertSame( 'running', $jobs->status( $job_id )['status'] );
    }

    /**
     * A job older than 7 days is gone.
     *
     * @return void
     */
    public function test_expired_job_is_not_found(): void {
        $jobs   = $this->registry();
        $job_id = $this->start( $jobs, 'site_audit', 'run-9', 3 );
        $this->options[ JobRegistry::OPTION_PREFIX . $job_id ]['created_at'] = time() - JobRegistry::TTL - 1;

        $this->assertNull( $jobs->find( $job_id ) );
        $this->assertSame( 'job_not_found', $jobs->status( $job_id )->get_error_code() );
    }

    /**
     * A job whose type has no resolver (its module is off) is module_inactive; a resolver error passes through.
     *
     * @return void
     */
    public function test_unknown_type_and_resolver_error(): void {
        $jobs = $this->registry();
        $this->assertSame( 'module_inactive', $jobs->status( $this->start( $jobs, 'bulk_optimize', '1', 3 ) )->get_error_code() );

        $jobs->add_resolver(
            'broken',
            static function () {
                return new WP_Error( 'not_found', 'Gone.' );
            },
            self::anyone()
        );
        $this->assertSame( 'not_found', $jobs->status( $this->start( $jobs, 'broken', '1', 3 ) )->get_error_code() );
    }

    /**
     * An unknown status reads as running; missing progress and result are null.
     *
     * @return void
     */
    public function test_status_is_normalised(): void {
        $jobs = new JobRegistry();
        $jobs->add_resolver(
            'odd',
            static function (): array {
                return array( 'status' => 'thinking' );
            },
            self::anyone()
        );

        $status = $jobs->status( $this->start( $jobs, 'odd', '1', 3 ) );

        $this->assertSame( 'running', $status['status'] );
        $this->assertNull( $status['progress'] );
        $this->assertNull( $status['result'] );
    }

    /**
     * The prune deletes expired jobs only.
     *
     * @return void
     */
    public function test_prune_expired(): void {
        $jobs  = $this->registry();
        $old   = $this->start( $jobs, 'site_audit', '1', 3 );
        $fresh = $this->start( $jobs, 'site_audit', '2', 3 );
        $this->options[ JobRegistry::OPTION_PREFIX . $old ]['created_at'] = time() - JobRegistry::TTL - 1;
        $this->options['statute_seo_settings']                            = array();

        $this->assertSame( 1, $jobs->prune_expired( 100 ) );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . $old, $this->options );
        $this->assertArrayHasKey( JobRegistry::OPTION_PREFIX . $fresh, $this->options );
        $this->assertArrayHasKey( 'statute_seo_settings', $this->options );
    }

    /**
     * Live jobs ahead of an expired one do not keep the prune from deleting it,
     * and the prune deletes no more than its limit.
     *
     * @return void
     */
    public function test_prune_expired_looks_past_live_jobs(): void {
        $jobs = $this->registry();
        $live = array();
        for ( $i = 0; $i < 3; $i++ ) {
            $live[] = $this->start( $jobs, 'site_audit', (string) $i, 3 );
        }
        $expired = array( $this->start( $jobs, 'site_audit', '3', 3 ), $this->start( $jobs, 'site_audit', '4', 3 ) );
        foreach ( $expired as $job_id ) {
            $this->options[ JobRegistry::OPTION_PREFIX . $job_id ]['created_at'] = time() - JobRegistry::TTL - 1;
        }

        $this->assertSame( 1, $jobs->prune_expired( 1 ) );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . $expired[0], $this->options );
        $this->assertArrayHasKey( JobRegistry::OPTION_PREFIX . $expired[1], $this->options );

        $this->assertSame( 1, $jobs->prune_expired( 3 ) );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . $expired[1], $this->options );
        foreach ( $live as $job_id ) {
            $this->assertArrayHasKey( JobRegistry::OPTION_PREFIX . $job_id, $this->options );
        }
    }

    /**
     * The get-job-status ability is read-only and answers the registry status.
     *
     * @return void
     */
    public function test_get_job_status_ability(): void {
        $jobs        = $this->registry();
        $definitions = ( new JobAbilities() )->definitions( $jobs );

        $this->assertCount( 1, $definitions );
        $definition = $definitions[0];
        $this->assertSame( 'statute-seo/get-job-status', $definition->name() );
        $this->assertTrue( $definition->is_readonly() );
        $this->assertSame( '', $definition->module() );
        $this->assertSame( array( 'job_id' ), $definition->input_schema()['required'] );
        $this->assertFalse( $definition->input_schema()['additionalProperties'] );

        $this->assertTrue( ( $definition->permission() )( array() ) );
        $this->caps = array();
        $this->assertFalse( ( $definition->permission() )( array() ) );

        $this->caps = array( 'read', 'statute_seo_site_auditor' );
        $job_id     = $this->start( $jobs, 'site_audit', 'run-9', 3 );
        $outcome    = ( $definition->execute() )( array( 'job_id' => $job_id ) );
        $this->assertInstanceOf( AbilityOutcome::class, $outcome );
        $this->assertSame( 'running', $outcome->output()['status'] );

        $missing = ( $definition->execute() )( array( 'job_id' => '00000000-0000-4000-8000-000000000000' ) );
        $this->assertSame( 'job_not_found', $missing->get_error_code() );
    }
}
