<?php
/**
 * Tests for the History tab: listing, filters, scoping and pruning.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use DateTimeZone;
use StatuteSeo\REST\WritingHistoryController;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use StatuteSeo\Writing\ConversationRepository;
use StatuteSeo\Writing\HistoryFilter;
use StatuteSeo\Writing\HistoryPresenter;
use StatuteSeo\Writing\HistoryPruner;
use StatuteSeo\Writing\HistoryRepository;
use WP_REST_Request;

/**
 * Covers the history list route, its filters and capability scope, and the retention pruner.
 *
 * @covers \StatuteSeo\REST\WritingHistoryController
 * @covers \StatuteSeo\Writing\HistoryFilter
 * @covers \StatuteSeo\Writing\HistoryPresenter
 * @covers \StatuteSeo\Writing\HistoryPruner
 * @covers \StatuteSeo\Writing\HistoryRepository
 */
class HistoryListTest extends WritingTestCase {

    use StubsPendingJobs;

    /**
     * In-memory runs table.
     *
     * @var FakeRunsDb
     */
    private FakeRunsDb $db;

    /**
     * Current user ID.
     *
     * @var int
     */
    private int $user = 3;

    /**
     * Set up the fake database and the WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->db        = new FakeRunsDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        $this->stub_pending_jobs();
        $this->user = 3;
        $this->caps = array( 'statute_seo_optimizer' );

        Functions\when( 'get_current_user_id' )->alias(
            function (): int {
                return $this->user;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ): bool {
                return in_array( $cap, $this->caps, true ) || in_array( $cap, array( 'read_post', 'edit_post' ), true );
            }
        );
        Functions\when( 'get_userdata' )->alias(
            static function ( $id ) {
                return (object) array( 'display_name' => 'User ' . $id );
            }
        );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return (object) array( 'ID' => $id );
            }
        );
        Functions\when( 'get_the_title' )->justReturn( 'Trail &amp; road' );
        Functions\when( 'get_edit_post_link' )->alias(
            static function ( $id ) {
                return 'https://example.com/wp-admin/post.php?post=' . $id . '&action=edit';
            }
        );
        Functions\when( 'wp_date' )->alias(
            static function ( $format, $timestamp ) {
                return gmdate( 'Y-m-d H:i', $timestamp );
            }
        );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.com/trail/' );
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stub.
            }
        );
        Functions\when( 'wp_timezone' )->alias(
            static function () {
                return new DateTimeZone( 'UTC' );
            }
        );
    }

    /**
     * Add a run straight to the table.
     *
     * @param array<string, mixed> $fields Columns to set.
     *
     * @return int Run ID.
     */
    private function add( array $fields ): int {
        $id                    = count( $this->db->runs ) + 1;
        $this->db->runs[ $id ] = array_merge(
            array(
                'id'           => $id,
                'user_id'      => 3,
                'post_id'      => 0,
                'kind'         => 'tool',
                'tool'         => 'freeform',
                'voice_id'     => '',
                'language'     => 'en',
                'tier'         => 'standard',
                'input'        => '{}',
                'output'       => '<p>Run ' . $id . '</p>',
                'sources'      => '[]',
                'words'        => 10,
                'credits'      => 1,
                'status'       => 'done',
                'cloud_run_id' => 'run-' . $id,
                'created_at'   => sprintf( '2026-11-%02d 10:00:00', min( 28, $id ) ),
            ),
            $fields
        );

        return $id;
    }

    /**
     * The controller under test.
     *
     * @return WritingHistoryController Controller.
     */
    private function controller(): WritingHistoryController {
        return new WritingHistoryController( new HistoryRepository(), new HistoryPresenter() );
    }

    /**
     * A list request.
     *
     * @param array<string, mixed> $params Parameters.
     *
     * @return array<string, mixed> Response data.
     */
    private function index( array $params = array() ): array {
        $request = new WP_REST_Request();
        $request->set_param( 'page', 1 );
        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return $this->controller()->index( $request )->get_data();
    }

    /**
     * Content Optimizers and administrators may read the history; others may not.
     *
     * @return void
     */
    public function test_permissions(): void {
        $this->caps = array();
        $this->assertFalse( $this->controller()->check_permission() );

        $this->caps = array( 'statute_seo_optimizer' );
        $this->assertTrue( $this->controller()->check_permission() );

        $this->caps = array( 'manage_options' );
        $this->assertTrue( $this->controller()->check_permission() );
    }

    /**
     * A user sees only their own runs, even when the request names another user.
     *
     * @return void
     */
    public function test_a_user_sees_only_their_own_runs(): void {
        $this->add( array( 'user_id' => 3 ) );
        $this->add( array( 'user_id' => 5 ) );
        $this->add( array( 'user_id' => 3 ) );

        $mine = $this->index( array( 'user_id' => 5 ) );

        $this->assertSame( 2, $mine['total'] );
        $this->assertSame( array( 3, 3 ), array_column( $mine['items'], 'user_id' ) );
    }

    /**
     * The settings capability alone does not show other users' runs: only administrators see everyone's.
     *
     * @return void
     */
    public function test_a_settings_user_who_is_not_an_administrator_sees_only_their_own_runs(): void {
        $this->caps = array( 'statute_seo_optimizer', 'statute_seo_settings' );
        $this->add( array( 'user_id' => 3 ) );
        $this->add( array( 'user_id' => 5 ) );

        $mine = $this->index();

        $this->assertSame( 1, $mine['total'] );
        $this->assertSame( array( 3 ), array_column( $mine['items'], 'user_id' ) );
    }

    /**
     * An administrator sees everyone's runs and can filter by user.
     *
     * @return void
     */
    public function test_an_administrator_sees_everyone_and_filters_by_user(): void {
        $this->caps = array( 'manage_options' );
        $this->add( array( 'user_id' => 3 ) );
        $this->add( array( 'user_id' => 5 ) );

        $this->assertSame( 2, $this->index()['total'] );

        $theirs = $this->index( array( 'user_id' => 5 ) );
        $this->assertSame( 1, $theirs['total'] );
        $this->assertSame( 'User 5', $theirs['items'][0]['user_name'] );
    }

    /**
     * Twenty runs a page, newest first, with the total and the page count.
     *
     * @return void
     */
    public function test_pagination_is_twenty_per_page_newest_first(): void {
        for ( $i = 0; $i < 25; $i++ ) {
            $this->add( array() );
        }

        $first = $this->index();
        $this->assertCount( 20, $first['items'] );
        $this->assertSame( 25, $first['total'] );
        $this->assertSame( 2, $first['pages'] );
        $this->assertSame( 20, $first['per_page'] );
        $this->assertSame( 25, $first['items'][0]['id'] );

        $request = new WP_REST_Request();
        $request->set_param( 'page', 2 );
        $second = $this->controller()->index( $request )->get_data();
        $this->assertCount( 5, $second['items'] );
        $this->assertSame( 1, end( $second['items'] )['id'] );
    }

    /**
     * The list query is ordered for the created_at index and leads with the user for a user's list.
     *
     * @return void
     */
    public function test_list_query_uses_the_indexed_columns(): void {
        $this->add( array() );

        $this->index( array( 'search' => 'Run' ) );

        $sql = $this->db->queries[0][0];
        $this->assertStringContainsString( 'WHERE user_id = %d', $sql );
        $this->assertStringContainsString( 'ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', $sql );
        $this->assertStringNotContainsString( 'SELECT *', $sql );
    }

    /**
     * The post, kind, tool, date and search filters narrow the list.
     *
     * @return void
     */
    public function test_filters_narrow_the_list(): void {
        $this->add(
            array(
                'post_id'    => 11,
                'created_at' => '2026-11-01 09:00:00',
            )
        );
        $this->add(
            array(
                'kind'       => 'article',
                'tool'       => 'article',
                'created_at' => '2026-11-05 09:00:00',
            )
        );
        $this->add(
            array(
                'tool'       => 'product_description',
                'output'     => '<p>Waterproof boots</p>',
                'created_at' => '2026-11-10 23:30:00',
            )
        );

        $this->assertSame( array( 1 ), array_column( $this->index( array( 'post_id' => 11 ) )['items'], 'id' ) );
        $this->assertSame( array( 2 ), array_column( $this->index( array( 'kind' => 'article' ) )['items'], 'id' ) );
        $this->assertSame( array( 3 ), array_column( $this->index( array( 'tool' => 'product_description' ) )['items'], 'id' ) );
        $this->assertSame( array( 3 ), array_column( $this->index( array( 'search' => 'waterproof' ) )['items'], 'id' ) );
        $this->assertSame(
            array( 3, 2 ),
            array_column(
                $this->index(
                    array(
                        'from' => '2026-11-05',
                        'to'   => '2026-11-10',
                    )
                )['items'],
                'id'
            )
        );
        $this->assertSame( 3, $this->index( array( 'kind' => 'bogus' ) )['total'] );
        $this->assertSame( 3, $this->index( array( 'from' => '2026-02-30' ) )['total'] );
    }

    /**
     * A list item has a short plain text excerpt and the post details, not the whole output.
     *
     * @return void
     */
    public function test_items_are_summaries_with_post_details(): void {
        $this->add(
            array(
                'post_id' => 11,
                'output'  => '<h2>Title</h2><p>' . str_repeat( 'word ', 100 ) . '</p>',
            )
        );

        $item = $this->index()['items'][0];

        $this->assertArrayNotHasKey( 'output', $item );
        $this->assertArrayNotHasKey( 'input', $item );
        $this->assertStringStartsWith( 'Title word word', $item['excerpt'] );
        $this->assertLessThanOrEqual( 201, mb_strlen( $item['excerpt'] ) );
        $this->assertSame( 'Trail & road', $item['post_title'] );
        $this->assertStringContainsString( 'post=11', $item['edit_link'] );
        $this->assertSame( '2026-11-01 10:00', $item['date'] );
    }

    /**
     * A post the user cannot edit or read shows no title and no links.
     *
     * @return void
     */
    public function test_a_post_the_user_cannot_open_shows_no_details(): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ): bool {
                return 'statute_seo_optimizer' === $cap;
            }
        );
        $this->add( array( 'post_id' => 11 ) );

        $item = $this->index()['items'][0];

        $this->assertSame( '', $item['post_title'] );
        $this->assertSame( '', $item['edit_link'] );
        $this->assertSame( '', $item['view_link'] );
    }

    /**
     * One run shows in full to its user and to administrators, and is not found for anyone else.
     *
     * @return void
     */
    public function test_show_is_scoped_to_the_user(): void {
        $mine   = $this->add( array( 'user_id' => 3 ) );
        $theirs = $this->add( array( 'user_id' => 5 ) );

        $request = new WP_REST_Request();
        $request->set_param( 'id', $mine );
        $response = $this->controller()->show( $request );
        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( '<p>Run 1</p>', $response->get_data()['output'] );

        $request->set_param( 'id', $theirs );
        $this->assertSame( 404, $this->controller()->show( $request )->get_status() );

        $this->caps = array( 'manage_options' );
        $this->assertSame( 200, $this->controller()->show( $request )->get_status() );

        $request->set_param( 'id', 99 );
        $this->assertSame( 404, $this->controller()->show( $request )->get_status() );
    }

    /**
     * The filter options list a user's own tools, and every user only for administrators.
     *
     * @return void
     */
    public function test_filter_options(): void {
        $this->add(
            array(
                'user_id' => 3,
                'tool'    => 'freeform',
            )
        );
        $this->add(
            array(
                'user_id' => 5,
                'tool'    => 'article',
            )
        );

        $mine = $this->controller()->filters()->get_data();
        $this->assertFalse( $mine['can_view_all'] );
        $this->assertSame( array( 'freeform' ), $mine['tools'] );
        $this->assertSame( array(), $mine['users'] );
        $this->assertContains( 'chat', $mine['kinds'] );

        $this->caps = array( 'manage_options' );
        $all        = $this->controller()->filters()->get_data();
        $this->assertTrue( $all['can_view_all'] );
        $this->assertSame( array( 'article', 'freeform' ), $all['tools'] );
        $this->assertSame( array( 3, 5 ), array_column( $all['users'], 'id' ) );
    }

    /**
     * A filter for a user who may not see everyone ignores the named user.
     *
     * @return void
     */
    public function test_filter_scope(): void {
        $this->assertSame( 3, HistoryFilter::from_params( array( 'user_id' => 9 ), 3, false )->user_id );
        $this->assertSame( 9, HistoryFilter::from_params( array( 'user_id' => 9 ), 3, true )->user_id );
        $this->assertSame( 0, HistoryFilter::from_params( array(), 3, true )->user_id );
    }

    /**
     * Pruning deletes only the runs older than the retention setting.
     *
     * @return void
     */
    public function test_pruning_removes_rows_older_than_the_setting(): void {
        $this->settings_option = array( 'content_ai' => array( 'history_retention' => '30' ) );
        $old                   = $this->add( array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ) ) );
        $recent                = $this->add( array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 29 * DAY_IN_SECONDS ) ) );

        $deleted = ( new HistoryPruner( new HistoryRepository(), $this->createStub( ConversationRepository::class ) ) )->prune();

        $this->assertSame( 1, $deleted );
        $this->assertArrayNotHasKey( $old, $this->db->runs );
        $this->assertArrayHasKey( $recent, $this->db->runs );
    }

    /**
     * Pruning deletes in batches of 500 until a batch is not full.
     *
     * @return void
     */
    public function test_pruning_runs_in_batches(): void {
        $old = gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS );
        for ( $i = 0; $i < 1100; $i++ ) {
            $this->add( array( 'created_at' => $old ) );
        }

        $this->assertSame( 1100, ( new HistoryPruner( new HistoryRepository(), $this->createStub( ConversationRepository::class ) ) )->prune() );

        $deletes = array_values(
            array_filter(
                $this->db->queries,
                static function ( array $query ): bool {
                    return 0 === strpos( $query[0], 'DELETE' );
                }
            )
        );
        $this->assertCount( 3, $deletes );
        $this->assertSame( HistoryPruner::BATCH, $deletes[0][1][1] );
        $this->assertSame( array(), $this->db->runs );
    }

    /**
     * Forever keeps every run; an unknown value falls back to 90 days.
     *
     * @return void
     */
    public function test_retention_setting_values(): void {
        $this->settings_option = array( 'content_ai' => array( 'history_retention' => 'forever' ) );
        $this->add( array( 'created_at' => '2001-01-01 00:00:00' ) );
        $this->assertNull( HistoryPruner::retention_days() );
        $this->assertSame( 0, ( new HistoryPruner( new HistoryRepository(), $this->createStub( ConversationRepository::class ) ) )->prune() );
        $this->assertCount( 1, $this->db->runs );

        $this->settings_option = array( 'content_ai' => array( 'history_retention' => '7' ) );
        $this->assertSame( 90, HistoryPruner::retention_days() );

        $this->settings_option = array();
        $this->assertSame( 90, HistoryPruner::retention_days() );
    }
}
