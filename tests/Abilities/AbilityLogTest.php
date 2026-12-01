<?php
/**
 * Tests for the AI agent log: storage, prune, REST list and privacy tools.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Abilities\Log\AbilityLogController;
use StatuteSeo\Abilities\Log\AbilityLogPresenter;
use StatuteSeo\Abilities\Log\AbilityLogPrivacyEraser;
use StatuteSeo\Abilities\Log\AbilityLogPrivacyExporter;
use StatuteSeo\Abilities\Log\AbilityLogPruneJob;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Database;
use StatuteSeo\Jobs\JobDispatcher;
use WP_REST_Request;

/**
 * Covers the agent log table, the 90-day prune, the Logs tab routes and the
 * personal data exporter and eraser.
 *
 * @covers \StatuteSeo\Abilities\Log\AbilityLogRepository
 * @covers \StatuteSeo\Abilities\Log\AbilityLogPruneJob
 * @covers \StatuteSeo\Abilities\Log\AbilityLogController
 * @covers \StatuteSeo\Abilities\Log\AbilityLogPresenter
 * @covers \StatuteSeo\Abilities\Log\AbilityLogPrivacyExporter
 * @covers \StatuteSeo\Abilities\Log\AbilityLogPrivacyEraser
 * @covers \StatuteSeo\Utils\UserOptions
 */
class AbilityLogTest extends AbilitiesTestCase {

    /**
     * Stub the user, post and date functions.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'get_userdata' )->alias(
            static function ( $id ) {
                return in_array( (int) $id, array( 3, 8 ), true ) ? (object) array( 'display_name' => 3 === (int) $id ? 'Zoe' : 'Adam' ) : false;
            }
        );
        Functions\when( 'get_user_by' )->alias(
            static function ( $field, $value ) {
                return 'zoe@example.test' === $value ? (object) array( 'ID' => 3 ) : false;
            }
        );
        Functions\when( 'get_post' )->justReturn( null );
        Functions\when( 'wp_date' )->alias(
            static function ( $format, $timestamp ) {
                return gmdate( 'Y-m-d H:i', $timestamp );
            }
        );
    }

    /**
     * Save a row with a given age and owner.
     *
     * @param int    $user_id  User.
     * @param string $ability  Ability.
     * @param int    $days_ago Days since the run.
     *
     * @return void
     */
    private function seed( int $user_id, string $ability, int $days_ago ): void {
        ( new AbilityLogRepository() )->record(
            array(
                'user_id'         => $user_id,
                'ability'         => $ability,
                'object_type'     => 'post',
                'object_ids'      => array( 12 ),
                'credits'         => 0,
                'credit_estimate' => null,
                'result'          => 'success',
                'error_code'      => '',
                'job_id'          => '',
            )
        );
        $id                                  = $this->db->insert_id;
        $this->db->rows[ $id ]['created_at'] = gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS - $id );
    }

    /**
     * The table is created with the others and dropped on uninstall with them.
     *
     * @return void
     */
    public function test_table_is_a_plugin_table(): void {
        $this->assertSame( 'wp_statute_seo_ability_log', Database::get_ability_log_table() );
        $this->assertContains( 'wp_statute_seo_ability_log', Database::tables() );
    }

    /**
     * A row keeps known values only.
     *
     * @return void
     */
    public function test_record_cleans_values(): void {
        ( new AbilityLogRepository() )->record(
            array(
                'user_id'         => -1,
                'ability'         => 'statute-seo/x',
                'object_type'     => 'comment',
                'object_ids'      => array(),
                'credits'         => -5,
                'credit_estimate' => -2,
                'result'          => 'maybe',
                'error_code'      => '',
                'job_id'          => '',
            )
        );

        $row = $this->db->rows[1];
        $this->assertSame( 0, $row['user_id'] );
        $this->assertSame( 'none', $row['object_type'] );
        $this->assertSame( 0, $row['credits'] );
        $this->assertSame( 0, $row['credit_estimate'] );
        $this->assertSame( 'error', $row['result'] );
        $this->assertNull( $row['job_id'] );

        $this->db->fail_insert = true;
        $this->assertFalse(
            ( new AbilityLogRepository() )->record(
                array(
                    'user_id'         => 3,
                    'ability'         => 'statute-seo/x',
                    'object_type'     => 'post',
                    'object_ids'      => array(),
                    'credits'         => 0,
                    'credit_estimate' => null,
                    'result'          => 'success',
                    'error_code'      => '',
                    'job_id'          => '',
                )
            )
        );
    }

    /**
     * The credit estimate is kept as saved, and a missing one reads as null.
     *
     * @return void
     */
    public function test_credit_estimate_round_trips(): void {
        $this->seed( 3, 'statute-seo/update-post-seo', 1 );
        $this->db->rows[1]['credit_estimate'] = '50';
        $this->seed( 3, 'statute-seo/create-redirect', 0 );

        $items = ( new AbilityLogRepository() )->search( 0, '', 1, 20 )['items'];

        $this->assertNull( $items[0]['credit_estimate'] );
        $this->assertSame( 50, $items[1]['credit_estimate'] );
    }

    /**
     * Post rows link the first posts the viewer may edit, and other rows link nothing.
     *
     * @return void
     */
    public function test_presenter_links_editable_posts(): void {
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return 99 === (int) $id ? null : (object) array( 'ID' => (int) $id );
            }
        );
        Functions\when( 'get_edit_post_link' )->alias(
            static function ( $id ) {
                return 'https://example.test/wp-admin/post.php?post=' . $id . '&action=edit';
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = 0 ) {
                return 'edit_post' === $cap && 14 !== (int) $id;
            }
        );
        $row = array(
            'user_id'     => 3,
            'created_at'  => '2026-11-01 10:00:00',
            'object_type' => 'post',
            'object_ids'  => array( 12, 14, 99, 1, 2, 3 ),
        );

        $links = ( new AbilityLogPresenter() )->present( $row )['edit_links'];

        $this->assertSame( array( 12, 1, 2 ), array_column( $links, 'id' ) );
        $this->assertSame( 'https://example.test/wp-admin/post.php?post=12&action=edit', $links[0]['url'] );
        $this->assertSame( array(), ( new AbilityLogPresenter() )->present( array( 'object_type' => 'term' ) + $row )['edit_links'] );
    }

    /**
     * The list is newest first and filters by user and ability.
     *
     * @return void
     */
    public function test_search_filters(): void {
        $this->seed( 3, 'statute-seo/update-post-seo', 2 );
        $this->seed( 8, 'statute-seo/create-redirect', 1 );
        $this->seed( 3, 'statute-seo/create-redirect', 0 );
        $log = new AbilityLogRepository();

        $all = $log->search( 0, '', 1, 20 );
        $this->assertSame( 3, $all['total'] );
        $this->assertSame( array( 3, 2, 1 ), array_column( $all['items'], 'id' ) );
        $this->assertSame( array( 12 ), $all['items'][0]['object_ids'] );

        $this->assertSame( 2, $log->search( 3, '', 1, 20 )['total'] );
        $this->assertSame( array( 3 ), array_column( $log->search( 3, 'statute-seo/create-redirect', 1, 20 )['items'], 'id' ) );
        $this->assertSame( array( 3, 8 ), $log->user_ids() );
        $this->assertSame( array( 'statute-seo/create-redirect', 'statute-seo/update-post-seo' ), $log->abilities() );
    }

    /**
     * The daily prune removes rows older than 90 days and expired jobs, and runs in a group the plugin clears.
     *
     * @return void
     */
    public function test_prune_keeps_90_days(): void {
        $this->seed( 3, 'statute-seo/a', 91 );
        $this->seed( 3, 'statute-seo/b', 95 );
        $this->seed( 3, 'statute-seo/c', 89 );
        $jobs = new JobRegistry();
        $old  = $jobs->create( 'site_audit', '1', 3 );
        $this->options[ JobRegistry::OPTION_PREFIX . $old ]['created_at'] = time() - JobRegistry::TTL - 1;

        $job = new AbilityLogPruneJob( new AbilityLogRepository(), $jobs );

        $this->assertSame( 2, $job->prune() );
        $this->assertSame( array( 'statute-seo/c' ), array_column( $this->db->rows, 'ability' ) );
        $this->assertArrayNotHasKey( JobRegistry::OPTION_PREFIX . $old, $this->options );
        $this->assertContains( $job->get_group(), JobDispatcher::PLUGIN_GROUPS );
        $this->assertSame( DAY_IN_SECONDS, $job->get_interval_seconds() );
    }

    /**
     * The prune deletes in batches until a batch is not full.
     *
     * @return void
     */
    public function test_prune_runs_in_batches(): void {
        $log = Mockery::mock( AbilityLogRepository::class );
        $log->shouldReceive( 'delete_older_than' )->times( 3 )->andReturn( AbilityLogPruneJob::BATCH, AbilityLogPruneJob::BATCH, 7 );

        $this->assertSame( 2 * AbilityLogPruneJob::BATCH + 7, ( new AbilityLogPruneJob( $log, new JobRegistry() ) )->prune() );
    }

    /**
     * Expired jobs are pruned in batches too, until a batch is not full.
     *
     * @return void
     */
    public function test_prune_removes_expired_jobs_in_batches(): void {
        $log = Mockery::mock( AbilityLogRepository::class );
        $log->shouldReceive( 'delete_older_than' )->once()->andReturn( 0 );
        $jobs = Mockery::mock( JobRegistry::class );
        $jobs->shouldReceive( 'prune_expired' )->with( AbilityLogPruneJob::BATCH )->times( 3 )->andReturn( AbilityLogPruneJob::BATCH, AbilityLogPruneJob::BATCH, 7 );

        $this->assertSame( 0, ( new AbilityLogPruneJob( $log, $jobs ) )->prune(), 'Only log rows are counted.' );
    }

    /**
     * A full backlog of expired jobs stops after the most batches a run allows.
     *
     * @return void
     */
    public function test_prune_of_expired_jobs_stops_at_the_batch_limit(): void {
        $log = Mockery::mock( AbilityLogRepository::class );
        $log->shouldReceive( 'delete_older_than' )->once()->andReturn( 0 );
        $jobs = Mockery::mock( JobRegistry::class );
        $jobs->shouldReceive( 'prune_expired' )->times( AbilityLogPruneJob::MAX_BATCHES )->andReturn( AbilityLogPruneJob::BATCH );

        $this->assertSame( 0, ( new AbilityLogPruneJob( $log, $jobs ) )->prune(), 'Only log rows are counted.' );
    }

    /**
     * The Logs tab route answers a page with dates and names, and the filter options.
     *
     * @return void
     */
    public function test_controller(): void {
        $this->seed( 3, 'statute-seo/update-post-seo', 1 );
        $this->seed( 8, 'statute-seo/create-redirect', 0 );
        $controller = new AbilityLogController( new AbilityLogRepository(), new AbilityLogPresenter() );

        $this->assertFalse( $controller->check_permission() );
        $this->caps[] = 'statute_seo_status_tools';
        $this->assertTrue( $controller->check_permission() );

        $request = new WP_REST_Request();
        $request->set_param( 'page', 1 );
        $request->set_param( 'user_id', 0 );
        $request->set_param( 'ability', '' );
        $data = $controller->index( $request )->get_data();

        $this->assertSame( 2, $data['total'] );
        $this->assertSame( 1, $data['pages'] );
        $this->assertSame( 'Adam', $data['items'][0]['user_name'] );
        $this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\d \d\d:\d\d$/', $data['items'][0]['date'] );

        $request->set_param( 'user_id', 3 );
        $this->assertSame( 1, $controller->index( $request )->get_data()['total'] );

        $filters = $controller->filters()->get_data();
        $this->assertSame(
            array(
                array(
                    'id'   => 8,
                    'name' => 'Adam',
                ),
                array(
                    'id'   => 3,
                    'name' => 'Zoe',
                ),
            ),
            $filters['users']
        );
        $this->assertSame( array( 'statute-seo/create-redirect', 'statute-seo/update-post-seo' ), $filters['abilities'] );
    }

    /**
     * The exporter exports a user's rows by email; the eraser deletes them.
     *
     * @return void
     */
    public function test_privacy_export_and_erase(): void {
        $this->seed( 3, 'statute-seo/update-post-seo', 1 );
        $this->seed( 8, 'statute-seo/create-redirect', 0 );
        $log = new AbilityLogRepository();

        $exporters = ( new AbilityLogPrivacyExporter( $log ) )->register( array() );
        $this->assertArrayHasKey( 'statute-seo-ability-log', $exporters );

        $export = ( new AbilityLogPrivacyExporter( $log ) )->export( 'zoe@example.test', 1 );
        $this->assertTrue( $export['done'] );
        $this->assertCount( 1, $export['data'] );
        $this->assertSame( 'statute-seo-ability-log-1', $export['data'][0]['item_id'] );
        $this->assertSame( 'statute-seo/update-post-seo', $export['data'][0]['data'][1]['value'] );
        $this->assertSame( '12', $export['data'][0]['data'][3]['value'] );
        $this->assertSame( '', $export['data'][0]['data'][8]['value'] );
        $this->assertSame( array(), ( new AbilityLogPrivacyExporter( $log ) )->export( 'nobody@example.test', 1 )['data'] );

        $erasers = ( new AbilityLogPrivacyEraser( $log ) )->register( array() );
        $this->assertArrayHasKey( 'statute-seo-ability-log', $erasers );

        $erased = ( new AbilityLogPrivacyEraser( $log ) )->erase( 'zoe@example.test' );
        $this->assertTrue( $erased['items_removed'] );
        $this->assertTrue( $erased['done'] );
        $this->assertSame( array( 8 ), array_column( $this->db->rows, 'user_id' ) );
        $this->assertFalse( ( new AbilityLogPrivacyEraser( $log ) )->erase( 'nobody@example.test' )['items_removed'] );
    }
}
