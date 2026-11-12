<?php
/**
 * Tests for RobotsFlagsMigration.
 *
 * @package StatuteSeo\Tests\Meta
 * @since   1.0.0 Added to cover the robots flags migration.
 */

namespace StatuteSeo\Tests\Meta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Meta\RobotsFlagsMigration;

/**
 * Covers folding the old noindex and nofollow flag meta into the robots directives list.
 *
 * @covers \StatuteSeo\Meta\RobotsFlagsMigration
 */
class RobotsFlagsMigrationTest extends TestCase {

    /**
     * Stored meta keyed by "type.id.key".
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Stored options keyed by name.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * IDs the flag query returns, keyed by meta table.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @var array<string, array<int, int>>
     */
    private array $flagged = array();

    /**
     * Arguments of every flag query, in order.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @var array<int, array<int, mixed>>
     */
    private array $queries = array();

    /**
     * Set up Brain\Monkey, meta and option stubs and a wpdb double.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta    = array();
        $this->options = array();
        $this->flagged = array();
        $this->queries = array();

        Functions\when( 'wp_doing_ajax' )->justReturn( false );
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'is_main_site' )->justReturn( true );
        Functions\when( 'get_metadata' )->alias(
            function ( $type, $id, $key ) {
                return $this->meta[ "$type.$id.$key" ] ?? '';
            }
        );
        Functions\when( 'update_metadata' )->alias(
            function ( $type, $id, $key, $value ) {
                $this->meta[ "$type.$id.$key" ] = $value;
                return true;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );

        $wpdb           = Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
        $wpdb->termmeta = 'wp_termmeta';
        $wpdb->usermeta = 'wp_usermeta';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            function ( $sql, ...$args ) {
                $this->queries[] = $args;
                return $sql;
            }
        );
        $wpdb->shouldReceive( 'get_col' )->andReturnUsing(
            function ( $sql ) {
                foreach ( $this->flagged as $table => $ids ) {
                    if ( false !== strpos( $sql, $table ) ) {
                        $args  = $this->queries[ count( $this->queries ) - 1 ];
                        $after = (int) $args[2];
                        $rest  = array_filter(
                            $ids,
                            static function ( $id ) use ( $after ) {
                                return $id > $after;
                            }
                        );
                        return array_slice( array_values( $rest ), 0, (int) $args[3] );
                    }
                }
                return array();
            }
        );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Tear down Brain\Monkey and the wpdb double.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    protected function tearDown(): void {
        Mockery::close();
        unset( $GLOBALS['wpdb'] );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Run batches until the migration says it is done, with a safety limit.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return int Number of batches run.
     */
    private function run_to_end(): int {
        $migration = new RobotsFlagsMigration();
        $runs      = 0;
        while ( RobotsFlagsMigration::DONE !== ( $this->options[ RobotsFlagsMigration::OPTION ] ?? null ) && $runs < 20 ) {
            $migration->run_batch();
            ++$runs;
        }
        return $runs;
    }

    /**
     * Old flags on posts, terms and users are added to their directives list.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    public function test_flags_are_added_to_the_list_for_every_object_type(): void {
        $this->flagged                                      = array(
            'wp_postmeta' => array( 10 ),
            'wp_termmeta' => array( 20 ),
            'wp_usermeta' => array( 30 ),
        );
        $this->meta['post.10._statute_seo_robots_noindex']  = '1';
        $this->meta['post.10._statute_seo_robots_nofollow'] = '1';
        $this->meta['term.20._statute_seo_robots_noindex']  = '1';
        $this->meta['user.30._statute_seo_robots_nofollow'] = '1';

        $this->run_to_end();

        $this->assertSame( array( 'noindex', 'nofollow' ), $this->meta['post.10._statute_seo_robots'] );
        $this->assertSame( array( 'noindex' ), $this->meta['term.20._statute_seo_robots'] );
        $this->assertSame( array( 'nofollow' ), $this->meta['user.30._statute_seo_robots'] );
    }

    /**
     * Directives already in the list are kept and the old flags are left in place.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    public function test_existing_list_is_kept_and_flags_are_not_deleted(): void {
        $this->flagged                                     = array( 'wp_postmeta' => array( 10 ) );
        $this->meta['post.10._statute_seo_robots']         = array( 'noarchive' );
        $this->meta['post.10._statute_seo_robots_noindex'] = '1';

        $this->run_to_end();

        $this->assertSame( array( 'noarchive', 'noindex' ), $this->meta['post.10._statute_seo_robots'] );
        $this->assertSame( '1', $this->meta['post.10._statute_seo_robots_noindex'] );
    }

    /**
     * An explicit index or follow in the list wins over the old flag.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    public function test_explicit_index_or_follow_in_list_wins(): void {
        $this->flagged                                      = array( 'wp_postmeta' => array( 10 ) );
        $this->meta['post.10._statute_seo_robots']          = array( 'index', 'follow' );
        $this->meta['post.10._statute_seo_robots_noindex']  = '1';
        $this->meta['post.10._statute_seo_robots_nofollow'] = '1';

        $this->run_to_end();

        $this->assertSame( array( 'index', 'follow' ), $this->meta['post.10._statute_seo_robots'] );
    }

    /**
     * Large sets are processed in bounded batches and the run finishes.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    public function test_large_sets_run_in_batches_and_finish(): void {
        $ids = range( 1, RobotsFlagsMigration::BATCH_SIZE + 5 );
        foreach ( $ids as $id ) {
            $this->meta[ "post.$id._statute_seo_robots_noindex" ] = '1';
        }
        $this->flagged = array( 'wp_postmeta' => $ids );

        ( new RobotsFlagsMigration() )->run_batch();
        $this->assertSame(
            array(
                'type'   => 'post',
                'cursor' => RobotsFlagsMigration::BATCH_SIZE,
            ),
            $this->options[ RobotsFlagsMigration::OPTION ]
        );
        $this->assertArrayNotHasKey( 'post.' . ( RobotsFlagsMigration::BATCH_SIZE + 1 ) . '._statute_seo_robots', $this->meta );

        $this->run_to_end();

        $this->assertSame( array( 'noindex' ), $this->meta[ 'post.' . ( RobotsFlagsMigration::BATCH_SIZE + 5 ) . '._statute_seo_robots' ] );
        $this->assertSame( RobotsFlagsMigration::DONE, $this->options[ RobotsFlagsMigration::OPTION ] );
    }

    /**
     * Once done, a run does no database work.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    public function test_done_run_does_nothing(): void {
        $this->options[ RobotsFlagsMigration::OPTION ] = RobotsFlagsMigration::DONE;

        ( new RobotsFlagsMigration() )->run_batch();

        $this->assertSame( array(), $this->queries );
    }

    /**
     * Requests from users who cannot manage options, and ajax requests, do nothing.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    public function test_non_admin_and_ajax_requests_do_nothing(): void {
        Functions\when( 'current_user_can' )->justReturn( false );
        ( new RobotsFlagsMigration() )->run_batch();

        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'wp_doing_ajax' )->justReturn( true );
        ( new RobotsFlagsMigration() )->run_batch();

        $this->assertSame( array(), $this->queries );
        $this->assertArrayNotHasKey( RobotsFlagsMigration::OPTION, $this->options );
    }

    /**
     * On a site other than the main one, users are left to the main site.
     *
     * @since 1.0.0 Added to cover the robots flags migration.
     *
     * @return void
     */
    public function test_users_are_skipped_on_sites_other_than_main(): void {
        Functions\when( 'is_main_site' )->justReturn( false );
        $this->flagged                                      = array( 'wp_usermeta' => array( 30 ) );
        $this->meta['user.30._statute_seo_robots_nofollow'] = '1';

        $this->run_to_end();

        $this->assertArrayNotHasKey( 'user.30._statute_seo_robots', $this->meta );
        $this->assertSame( RobotsFlagsMigration::DONE, $this->options[ RobotsFlagsMigration::OPTION ] );
    }
}
