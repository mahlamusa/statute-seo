<?php
/**
 * Tests for the personal data exporter and eraser of ability jobs.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use StatuteSeo\Abilities\Support\JobPrivacyEraser;
use StatuteSeo\Abilities\Support\JobPrivacyExporter;
use StatuteSeo\Abilities\Support\JobRegistry;

/**
 * Covers exporting and erasing a user's stored jobs and their input,
 * expired ones included, in pages and batches.
 *
 * @covers \StatuteSeo\Abilities\Support\JobPrivacyExporter
 * @covers \StatuteSeo\Abilities\Support\JobPrivacyEraser
 * @covers \StatuteSeo\Abilities\Support\JobRegistry
 */
class JobPrivacyTest extends AbilitiesTestCase {

    /**
     * Stub the user lookup: zoe@example.test is user 3.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'get_user_by' )->alias(
            static function ( $field, $value ) {
                return 'zoe@example.test' === $value ? (object) array( 'ID' => 3 ) : false;
            }
        );
    }

    /**
     * Create a job and store its input, as the runner does.
     *
     * @param JobRegistry          $jobs    Registry.
     * @param int                  $user_id Starting user.
     * @param array<string, mixed> $input   Input of the start run.
     *
     * @return string Job ID.
     */
    private function start( JobRegistry $jobs, int $user_id, array $input = array() ): string {
        $job_id = $jobs->create( 'keyword_research', 'ref', $user_id );
        $jobs->remember_input( $job_id, $input );

        return $job_id;
    }

    /**
     * Both register under the jobs ID.
     *
     * @return void
     */
    public function test_register(): void {
        $jobs = new JobRegistry();

        $this->assertArrayHasKey( 'statute-seo-ability-jobs', ( new JobPrivacyExporter( $jobs ) )->register( array() ) );
        $this->assertArrayHasKey( 'statute-seo-ability-jobs', ( new JobPrivacyEraser( $jobs ) )->register( array() ) );
    }

    /**
     * The export lists the user's jobs with their input, expired ones too, and no one else's.
     *
     * @return void
     */
    public function test_export_includes_the_input(): void {
        $jobs    = new JobRegistry();
        $own     = $this->start( $jobs, 3, array( 'seed' => 'divorce lawyer' ) );
        $expired = $this->start( $jobs, 3, array( 'seed' => 'custody' ) );
        $this->start( $jobs, 8, array( 'seed' => 'not mine' ) );
        $this->options[ JobRegistry::OPTION_PREFIX . $expired ]['created_at'] = time() - JobRegistry::TTL - 1;

        $export = ( new JobPrivacyExporter( $jobs ) )->export( 'zoe@example.test', 1 );

        $this->assertTrue( $export['done'] );
        $this->assertSame( array( 'statute-seo-ability-jobs-' . $own, 'statute-seo-ability-jobs-' . $expired ), array_column( $export['data'], 'item_id' ) );
        $this->assertSame( $own, $export['data'][0]['data'][0]['value'] );
        $this->assertSame( 'keyword_research', $export['data'][0]['data'][1]['value'] );
        $this->assertSame( '{"seed":"divorce lawyer"}', $export['data'][0]['data'][3]['value'] );
        $this->assertSame( array(), ( new JobPrivacyExporter( $jobs ) )->export( 'nobody@example.test', 1 )['data'] );
    }

    /**
     * The export pages through the jobs.
     *
     * @return void
     */
    public function test_export_pages(): void {
        $jobs = new JobRegistry();
        for ( $i = 0; $i < JobPrivacyExporter::PER_PAGE + 1; $i++ ) {
            $this->start( $jobs, 3 );
        }
        $exporter = new JobPrivacyExporter( $jobs );

        $first = $exporter->export( 'zoe@example.test', 1 );
        $this->assertCount( JobPrivacyExporter::PER_PAGE, $first['data'] );
        $this->assertFalse( $first['done'] );

        $second = $exporter->export( 'zoe@example.test', 2 );
        $this->assertCount( 1, $second['data'] );
        $this->assertTrue( $second['done'] );
    }

    /**
     * The eraser deletes the user's jobs, expired ones too, and leaves other users' jobs and other options.
     *
     * @return void
     */
    public function test_erase_deletes_only_the_users_jobs(): void {
        $jobs    = new JobRegistry();
        $own     = $this->start( $jobs, 3, array( 'seed' => 'divorce lawyer' ) );
        $expired = $this->start( $jobs, 3 );
        $other   = $this->start( $jobs, 8 );
        $this->options[ JobRegistry::OPTION_PREFIX . $expired ]['created_at'] = time() - JobRegistry::TTL - 1;
        $this->options['statute_seo_settings']                                = array();

        $erased = ( new JobPrivacyEraser( $jobs ) )->erase( 'zoe@example.test' );

        $this->assertTrue( $erased['items_removed'] );
        $this->assertFalse( $erased['items_retained'] );
        $this->assertTrue( $erased['done'] );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . $own, $this->options );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . $expired, $this->options );
        $this->assertArrayHasKey( JobRegistry::OPTION_PREFIX . $other, $this->options );
        $this->assertArrayHasKey( 'statute_seo_settings', $this->options );

        $again = ( new JobPrivacyEraser( $jobs ) )->erase( 'zoe@example.test' );
        $this->assertFalse( $again['items_removed'] );
        $this->assertTrue( $again['done'] );
        $this->assertFalse( ( new JobPrivacyEraser( $jobs ) )->erase( 'nobody@example.test' )['items_removed'] );
    }

    /**
     * Batches count the user's jobs, so a full batch of other users' jobs ahead
     * of them does not end the erasure early, and the eraser loops until done.
     *
     * @return void
     */
    public function test_erase_runs_in_batches(): void {
        $jobs = new JobRegistry();
        for ( $i = 0; $i < JobPrivacyEraser::BATCH; $i++ ) {
            $this->start( $jobs, 8 );
        }
        for ( $i = 0; $i < JobPrivacyEraser::BATCH + 3; $i++ ) {
            $this->start( $jobs, 3 );
        }
        $eraser = new JobPrivacyEraser( $jobs );

        $first = $eraser->erase( 'zoe@example.test' );
        $this->assertTrue( $first['items_removed'] );
        $this->assertFalse( $first['done'] );
        $this->assertCount( 3, $jobs->stored_for_user( 3 ) );

        $second = $eraser->erase( 'zoe@example.test' );
        $this->assertTrue( $second['items_removed'] );
        $this->assertTrue( $second['done'] );
        $this->assertSame( array(), $jobs->stored_for_user( 3 ) );
        $this->assertCount( JobPrivacyEraser::BATCH, $jobs->stored_for_user( 8 ) );
    }
}
