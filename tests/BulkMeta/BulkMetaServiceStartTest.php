<?php
/**
 * Tests for starting a bulk titles and descriptions run.
 *
 * @package StatuteSeo\Tests\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\BulkMeta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\BulkMeta\BulkMetaService;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use WP_Error;

/**
 * Covers the run a user starts: the batch is queued and, only when it was,
 * recorded in the user's bulk progress.
 *
 * @covers \StatuteSeo\BulkMeta\BulkMetaService::start
 */
class BulkMetaServiceStartTest extends TestCase {

    /**
     * Stored transients, by name.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Set up Brain\Monkey and the transient stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the locks.
        Monkey\setUp();
        $this->transients = array();

        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ): bool {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_option' )->justReturn( '' );
        Functions\when( 'apply_filters' )->returnArg( 2 );
        Functions\when( 'current_time' )->justReturn( '2026-11-30 10:00:00' );
        Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
        Functions\when( 'get_transient' )->alias(
            function ( $name ) {
                return $this->transients[ $name ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $name, $value ) {
                $this->transients[ $name ] = $value;
                return true;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A queued batch is recorded for the user as a titles and descriptions batch.
     *
     * @return void
     */
    public function test_queued_batch_is_tracked(): void {
        $result  = array(
            'receipt'     => new BatchReceipt( 'batch-1', array( 4 => 'j4' ), 'queued' ),
            'queued'      => 1,
            'skipped'     => 0,
            'in_progress' => 0,
            'not_audited' => 0,
        );
        $service = Mockery::mock( BulkMetaService::class )->makePartial();
        $service->shouldReceive( 'queue_with_outcomes' )->once()->with( array( 4 ), 3, array( 'title' ), 'empty' )->andReturn(
            array(
                'result'   => $result,
                'outcomes' => array( 4 => 'queued' ),
            )
        );

        $this->assertSame( $result, $service->start( array( 4 ), 3, array( 'title' ), 'empty' ) );

        $batches = $this->transients[ BulkProgress::TRANSIENT_PREFIX . '3' ];
        $this->assertSame( BulkProgress::KIND_META, $batches['batch-1']['kind'] );
        $this->assertSame( array( 4 ), $batches['batch-1']['post_ids'] );
    }

    /**
     * A refused run records nothing.
     *
     * @return void
     */
    public function test_refused_run_is_not_tracked(): void {
        $error   = new WP_Error( 'no_valid_posts', 'Nothing to generate' );
        $service = Mockery::mock( BulkMetaService::class )->makePartial();
        $service->shouldReceive( 'queue_with_outcomes' )->once()->andReturn(
            array(
                'result'   => $error,
                'outcomes' => array( 4 => 'nothing_to_fix' ),
            )
        );

        $this->assertSame( $error, $service->start( array( 4 ), 3, array( 'title' ), 'empty' ) );
        $this->assertSame( array(), $this->transients );
    }
}
