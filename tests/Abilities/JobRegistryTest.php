<?php
/**
 * Tests for the job registry and the get-job-status ability.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\Definitions\JobAbilities;
use StatuteSeo\Abilities\Support\JobRegistry;
use WP_Error;

/**
 * Covers job IDs, the 7-day expiry, who may read a job, the resolvers and the prune.
 *
 * @covers \StatuteSeo\Abilities\Support\JobRegistry
 * @covers \StatuteSeo\Abilities\Definitions\JobAbilities
 */
class JobRegistryTest extends AbilitiesTestCase {

    /**
     * Registry with a `site_audit` resolver reporting half done.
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
            }
        );

        return $jobs;
    }

    /**
     * A job gets a UUID v4 and an option that is not autoloaded under the plugin prefix.
     *
     * @return void
     */
    public function test_create_and_find(): void {
        $jobs   = $this->registry();
        $job_id = $jobs->create( 'site_audit', 'run-9', 3 );

        $this->assertMatchesRegularExpression( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $job_id );
        $this->assertArrayHasKey( 'statute_seo_ability_job_' . $job_id, $this->options );

        $job = $jobs->find( $job_id );
        $this->assertSame( 'site_audit', $job['type'] );
        $this->assertSame( 'run-9', $job['ref'] );
        $this->assertSame( 3, $job['user_id'] );
        $this->assertNull( $jobs->find( 'not-a-uuid' ) );
    }

    /**
     * The starting user reads the status, shaped and normalised.
     *
     * @return void
     */
    public function test_owner_reads_status(): void {
        $jobs   = $this->registry();
        $job_id = $jobs->create( 'site_audit', 'run-9', 3 );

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
        $job_id = $jobs->create( 'site_audit', 'run-9', 8 );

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
        $job_id = $jobs->create( 'site_audit', 'run-9', 3 );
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
        $this->assertSame( 'module_inactive', $jobs->status( $jobs->create( 'bulk_optimize', '1', 3 ) )->get_error_code() );

        $jobs->add_resolver(
            'broken',
            static function () {
                return new WP_Error( 'not_found', 'Gone.' );
            }
        );
        $this->assertSame( 'not_found', $jobs->status( $jobs->create( 'broken', '1', 3 ) )->get_error_code() );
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
            }
        );

        $status = $jobs->status( $jobs->create( 'odd', '1', 3 ) );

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
        $old   = $jobs->create( 'site_audit', '1', 3 );
        $fresh = $jobs->create( 'site_audit', '2', 3 );
        $this->options[ JobRegistry::OPTION_PREFIX . $old ]['created_at'] = time() - JobRegistry::TTL - 1;
        $this->options['statute_seo_settings']                            = array();

        $this->assertSame( 1, $jobs->prune_expired( 100 ) );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . $old, $this->options );
        $this->assertArrayHasKey( JobRegistry::OPTION_PREFIX . $fresh, $this->options );
        $this->assertArrayHasKey( 'statute_seo_settings', $this->options );
    }

    /**
     * The get-job-status ability is read-only, logged as a job, and answers the registry status.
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
        $this->assertSame( 'job', $definition->object_type() );
        $this->assertSame( '', $definition->module() );
        $this->assertSame( array( 'job_id' ), $definition->input_schema()['required'] );
        $this->assertFalse( $definition->input_schema()['additionalProperties'] );

        $this->assertTrue( ( $definition->permission() )( array() ) );
        $this->caps = array();
        $this->assertFalse( ( $definition->permission() )( array() ) );

        $job_id  = $jobs->create( 'site_audit', 'run-9', 3 );
        $outcome = ( $definition->execute() )( array( 'job_id' => $job_id ) );
        $this->assertInstanceOf( AbilityOutcome::class, $outcome );
        $this->assertSame( 'running', $outcome->output()['status'] );

        $missing = ( $definition->execute() )( array( 'job_id' => '00000000-0000-4000-8000-000000000000' ) );
        $this->assertSame( 'job_not_found', $missing->get_error_code() );
    }
}
