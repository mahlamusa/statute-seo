<?php
/**
 * Tests for the plugin uninstall routine.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\Encryption;
use WP_Error;

/**
 * Runs uninstall.php against stubbed WordPress functions and a recording
 * database double.
 *
 * @coversNothing
 */
class UninstallTest extends TestCase {

    /**
     * Queries sent to the database double, in order.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private array $queries = array();

    /**
     * Cloud requests sent, in order, as `METHOD url` with the decoded body.
     *
     * @since 1.0.0
     *
     * @var array<int, array{request: string, body: mixed}>
     */
    private array $requests = array();

    /**
     * Query that deletes the plugin's user meta.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const USERMETA_DELETE = "DELETE FROM wp_usermeta WHERE meta_key LIKE '\\_statute\\_seo\\_%'";

    /**
     * Query that deletes the plugin's site transients from network meta.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const SITEMETA_DELETE = "DELETE FROM wp_sitemeta WHERE meta_key LIKE '\\_site\\_transient\\_statute\\_seo\\_%' OR meta_key LIKE '\\_site\\_transient\\_timeout\\_statute\\_seo\\_%'";

    /**
     * Set up Brain\Monkey, the stubs uninstall.php needs and the database double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            define( 'WP_UNINSTALL_PLUGIN', 'statute-seo/statute-seo.php' );
        }

        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_salt' )->justReturn( 'deterministic-test-salt' );
        Functions\when( 'wp_roles' )->justReturn( null );
        Functions\when( 'as_unschedule_all_actions' )->justReturn( null );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_cache_delete' )->justReturn( true );
        Functions\when( 'wp_cache_set_last_changed' )->justReturn( '1' );
        Functions\when( 'is_multisite' )->justReturn( false );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'current_time' )->justReturn( '2026-01-01 00:00:00' );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['response']['code'] ?? 0;
            }
        );
        Functions\when( 'wp_remote_retrieve_body' )->alias(
            static function ( $response ) {
                return $response['body'] ?? '';
            }
        );

        $this->requests = array();

        $this->queries   = array();
        $queries         = &$this->queries;
        $wpdb            = new class( $queries ) {
            /**
             * Options table name.
             *
             * @since 1.0.0
             *
             * @var string
             */
            public $options = 'wp_options';

            /**
             * Posts table name.
             *
             * @since 1.0.0
             *
             * @var string
             */
            public $posts = 'wp_posts';

            /**
             * Post meta table name.
             *
             * @since 1.0.0
             *
             * @var string
             */
            public $postmeta = 'wp_postmeta';

            /**
             * Term meta table name.
             *
             * @since 1.0.0
             *
             * @var string
             */
            public $termmeta = 'wp_termmeta';

            /**
             * User meta table name.
             *
             * @since 1.0.0
             *
             * @var string
             */
            public $usermeta = 'wp_usermeta';

            /**
             * Network meta table name.
             *
             * @since 1.0.0
             *
             * @var string
             */
            public $sitemeta = 'wp_sitemeta';

            /**
             * Table prefix.
             *
             * @since 1.0.0
             *
             * @var string
             */
            public $prefix = 'wp_';

            /**
             * Shared list the executed queries are appended to.
             *
             * @since 1.0.0
             *
             * @var string[]
             */
            private $log;

            /**
             * Bind the query log.
             *
             * @since 1.0.0
             *
             * @param array $log Query log, passed by reference.
             */
            public function __construct( array &$log ) {
                $this->log = &$log;
            }

            /**
             * Escape LIKE wildcards the way wpdb does.
             *
             * @since 1.0.0
             *
             * @param string $text Text to escape.
             *
             * @return string The escaped text.
             */
            public function esc_like( $text ) {
                return addcslashes( $text, '_%\\' );
            }

            /**
             * Substitute quoted string placeholders and backtick-quoted identifiers.
             *
             * @since 1.0.0
             *
             * @param string $query   Query with %s and %i placeholders.
             * @param mixed  ...$args Placeholder values.
             *
             * @return string The prepared query.
             */
            public function prepare( $query, ...$args ) {
                return vsprintf( str_replace( array( '%s', '%i' ), array( "'%s'", '`%s`' ), $query ), $args );
            }

            /**
             * Record a query instead of running it.
             *
             * @since 1.0.0
             *
             * @param string $query The SQL query.
             *
             * @return int Rows affected.
             */
            public function query( $query ) {
                $this->log[] = $query;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Tear down Brain\Monkey and the database double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Stub get_option with plugin settings and a connected cloud account.
     *
     * @since 1.0.0
     *
     * @param bool     $delete_data Whether data deletion on uninstall is chosen.
     * @param string[] $tracked     Keywords tracked for rank tracking.
     *
     * @return void
     */
    private function stub_options( bool $delete_data, array $tracked = array() ): void {
        $tracking = array();
        foreach ( $tracked as $keyword ) {
            $tracking[ $keyword ] = array(
                'post_id'  => 0,
                'added_at' => 1,
            );
        }

        $options = array(
            'statute_seo_settings'      => array( 'general' => array( 'delete_data_on_uninstall' => $delete_data ) ),
            'statute_seo_cloud_account' => array(
                'connected'      => true,
                'access_token'   => Encryption::encrypt( 'access-token-value' ),
                'refresh_token'  => Encryption::encrypt( 'refresh-token-value' ),
                'webhook_secret' => '',
            ),
            'statute_seo_rank_tracking' => $tracking,
        );

        Functions\when( 'get_option' )->alias(
            function ( $name, $default_value = false ) use ( $options ) {
                return $options[ $name ] ?? $default_value;
            }
        );
    }

    /**
     * Record untrack and revoke requests in the order they are sent.
     *
     * @since 1.0.0
     *
     * @param array|WP_Error $untrack_response Answer to the untrack request.
     *
     * @return void
     */
    private function record_requests( $untrack_response ): void {
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) use ( $untrack_response ) {
                $this->requests[] = array(
                    'request' => $args['method'] . ' ' . $url,
                    'body'    => json_decode( $args['body'] ?? '', true ),
                );
                return $untrack_response;
            }
        );
        Functions\when( 'wp_remote_post' )->alias(
            function ( $url, $args ) {
                $this->requests[] = array(
                    'request' => 'POST ' . $url,
                    'body'    => json_decode( $args['body'], true ),
                );
                return array( 'response' => array( 'code' => 200 ) );
            }
        );
    }

    /**
     * Run uninstall.php.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_uninstall(): void {
        include dirname( __DIR__ ) . '/uninstall.php';
    }

    /**
     * With data deletion chosen, the cloud token is revoked and every
     * statute_seo_ option is deleted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_data_deletion_revokes_token_and_deletes_every_option(): void {
        $this->stub_options( true );

        Functions\expect( 'wp_remote_post' )->once()->andReturnUsing(
            function ( $url, $args ) {
                $this->assertStringEndsWith( '/oauth/revoke', $url );
                $this->assertSame( array( 'token' => 'access-token-value' ), json_decode( $args['body'], true ) );
                return array( 'response' => array( 'code' => 200 ) );
            }
        );

        $this->run_uninstall();

        $this->assertContains( "DELETE FROM wp_options WHERE option_name LIKE 'statute\\_seo\\_%'", $this->queries );
    }

    /**
     * With data deletion chosen, the cached reads of the posts and 404 logs
     * tables are invalidated, since the direct deletes skip the WordPress API.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_data_deletion_invalidates_cached_reads(): void {
        $this->stub_options( true );
        Functions\when( 'wp_remote_post' )->justReturn( array( 'response' => array( 'code' => 200 ) ) );
        $invalidated = array();
        Functions\when( 'wp_cache_set_last_changed' )->alias(
            static function ( $group ) use ( &$invalidated ) {
                $invalidated[] = $group;
                return '1';
            }
        );

        $this->run_uninstall();

        $this->assertSame( array( 'posts', 'statute_seo_404_logs' ), $invalidated );
    }

    /**
     * With data deletion chosen, every table the plugin creates is dropped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_data_deletion_drops_every_plugin_table(): void {
        $this->stub_options( true );
        Functions\when( 'wp_remote_post' )->justReturn( array( 'response' => array( 'code' => 200 ) ) );

        $this->run_uninstall();

        foreach ( array( '404_logs', 'broken_links', 'gsc_cache', 'redirections', 'redirect_hits', 'ai_runs', 'ai_conversations', 'ai_messages', 'ability_log' ) as $table ) {
            $this->assertContains( 'DROP TABLE IF EXISTS `wp_statute_seo_' . $table . '`', $this->queries );
        }
    }

    /**
     * A failed revoke request does not stop the option cleanup.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_revoke_failure_does_not_abort_cleanup(): void {
        $this->stub_options( true );

        Functions\expect( 'wp_remote_post' )->once()->andReturn( new WP_Error( 'http_request_failed', 'timeout' ) );

        $this->run_uninstall();

        $this->assertContains( "DELETE FROM wp_options WHERE option_name LIKE 'statute\\_seo\\_%'", $this->queries );
    }

    /**
     * With data deletion chosen, site transients and their timeouts are
     * deleted from the options table, and not from network meta on a single site.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_data_deletion_removes_site_transients_on_single_site(): void {
        $this->stub_options( true );
        Functions\when( 'wp_remote_post' )->justReturn( array( 'response' => array( 'code' => 200 ) ) );

        $this->run_uninstall();

        $this->assertContains(
            "DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_statute\\_seo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_statute\\_seo\\_%' OR option_name LIKE '\\_site\\_transient\\_statute\\_seo\\_%' OR option_name LIKE '\\_site\\_transient\\_timeout\\_statute\\_seo\\_%'",
            $this->queries
        );
        foreach ( $this->queries as $query ) {
            $this->assertStringNotContainsString( 'wp_sitemeta', $query );
        }
    }

    /**
     * Stub a network of two sites, of which the first chose data deletion.
     *
     * Switching to a site points the database double at that site's tables
     * and records the switch.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $switches     Switches made, as `to <id>` and `back`, passed by reference.
     * @param bool               $second_opted Whether the second site also chose data deletion.
     *
     * @return void
     */
    private function stub_network( array &$switches, bool $second_opted = false ): void {
        $current = 1;
        Functions\when( 'is_multisite' )->justReturn( true );
        Functions\when( 'get_sites' )->justReturn( array( 1, 2 ) );
        Functions\when( 'switch_to_blog' )->alias(
            static function ( $site_id ) use ( &$current, &$switches ) {
                $current                   = $site_id;
                $switches[]                = 'to ' . $site_id;
                $prefix                    = 1 === $site_id ? 'wp_' : 'wp_' . $site_id . '_';
                $GLOBALS['wpdb']->prefix   = $prefix;
                $GLOBALS['wpdb']->options  = $prefix . 'options';
                $GLOBALS['wpdb']->postmeta = $prefix . 'postmeta';
                $GLOBALS['wpdb']->termmeta = $prefix . 'termmeta';
                return true;
            }
        );
        Functions\when( 'restore_current_blog' )->alias(
            static function () use ( &$switches ) {
                $switches[] = 'back';
                return true;
            }
        );
        Functions\when( 'get_option' )->alias(
            static function ( $name, $default_value = false ) use ( &$current, $second_opted ) {
                if ( 'statute_seo_settings' === $name ) {
                    return array( 'general' => array( 'delete_data_on_uninstall' => 1 === $current || $second_opted ) );
                }
                return $default_value;
            }
        );
    }

    /**
     * When every site of a network chose data deletion, the user meta and the
     * site transients in network meta, which all sites share, are deleted once.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_network_uninstall_deletes_shared_data_once_when_every_site_chose_deletion(): void {
        $switches = array();
        $this->stub_network( $switches, true );

        $this->run_uninstall();

        $counts = array_count_values( $this->queries );
        $this->assertSame( 1, $counts[ self::USERMETA_DELETE ] ?? 0 );
        $this->assertSame( 1, $counts[ self::SITEMETA_DELETE ] ?? 0 );
        $this->assertContains( 'DROP TABLE IF EXISTS `wp_2_statute_seo_404_logs`', $this->queries );
    }

    /**
     * When only some sites of a network chose data deletion, the user meta
     * and network meta the other sites still use are kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_network_uninstall_keeps_shared_data_when_a_site_kept_its_data(): void {
        $switches = array();
        $this->stub_network( $switches );

        $this->run_uninstall();

        $this->assertContains( "DELETE FROM wp_options WHERE option_name LIKE 'statute\\_seo\\_%'", $this->queries );
        foreach ( $this->queries as $query ) {
            $this->assertStringNotContainsString( 'wp_usermeta', $query );
            $this->assertStringNotContainsString( 'wp_sitemeta', $query );
        }
    }

    /**
     * On a single site with data deletion chosen, the user meta is deleted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_single_site_data_deletion_deletes_user_meta(): void {
        $this->stub_options( true );
        Functions\when( 'wp_remote_post' )->justReturn( array( 'response' => array( 'code' => 200 ) ) );

        $this->run_uninstall();

        $this->assertContains( self::USERMETA_DELETE, $this->queries );
    }

    /**
     * A network uninstall visits every site and cleans up each one by its own
     * data deletion setting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_network_uninstall_cleans_up_each_site_by_its_own_setting(): void {
        $switches = array();
        $this->stub_network( $switches );

        $this->run_uninstall();

        $this->assertSame( array( 'to 1', 'back', 'to 2', 'back' ), $switches );
        $this->assertContains( "DELETE FROM wp_options WHERE option_name LIKE 'statute\\_seo\\_%'", $this->queries );
        $this->assertContains( 'DROP TABLE IF EXISTS `wp_statute_seo_404_logs`', $this->queries );
        foreach ( $this->queries as $query ) {
            $this->assertStringNotContainsString( 'wp_2_', $query, 'The second site did not choose data deletion.' );
        }
    }

    /**
     * With data deletion chosen, every tracked keyword is untracked for the
     * site before the token is revoked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_data_deletion_untracks_keywords_before_revoke(): void {
        $this->stub_options( true, array( 'blue widgets', '404' ) );
        Functions\when( 'delete_option' )->justReturn( true );
        $this->record_requests(
            array(
                'response' => array( 'code' => 200 ),
                'body'     => '{"untracked":2}',
            )
        );

        $this->run_uninstall();

        $this->assertCount( 2, $this->requests );
        $this->assertStringEndsWith( '/v1/rankings/track', $this->requests[0]['request'] );
        $this->assertStringStartsWith( 'DELETE ', $this->requests[0]['request'] );
        $this->assertSame(
            array(
                'site_url'      => 'https://example.test/',
                'keywords'      => array( 'blue widgets', '404' ),
                'location_code' => 2840,
                'language_code' => 'en',
            ),
            $this->requests[0]['body']
        );
        $this->assertStringEndsWith( '/oauth/revoke', $this->requests[1]['request'] );
        $this->assertContains( "DELETE FROM wp_options WHERE option_name LIKE 'statute\\_seo\\_%'", $this->queries );
    }

    /**
     * A failed untrack request still revokes the token and runs the cleanup.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untrack_failure_still_revokes_and_cleans_up(): void {
        $this->stub_options( true, array( 'blue widgets' ) );
        $this->record_requests( new WP_Error( 'http_request_failed', 'timeout' ) );

        $this->run_uninstall();

        $this->assertCount( 2, $this->requests );
        $this->assertStringEndsWith( '/oauth/revoke', $this->requests[1]['request'] );
        $this->assertContains( "DELETE FROM wp_options WHERE option_name LIKE 'statute\\_seo\\_%'", $this->queries );
    }

    /**
     * With no tracked keywords, no untrack request is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_data_deletion_without_tracked_keywords_sends_no_untrack(): void {
        $this->stub_options( true );
        Functions\expect( 'wp_remote_request' )->never();
        Functions\expect( 'wp_remote_post' )->once()->andReturn( array( 'response' => array( 'code' => 200 ) ) );

        $this->run_uninstall();

        $this->assertContains( "DELETE FROM wp_options WHERE option_name LIKE 'statute\\_seo\\_%'", $this->queries );
    }

    /**
     * Without data deletion, nothing is untracked or revoked and options stay.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_without_data_deletion_options_stay_and_token_is_kept(): void {
        $this->stub_options( false, array( 'blue widgets' ) );

        Functions\expect( 'wp_remote_post' )->never();
        Functions\expect( 'wp_remote_request' )->never();

        $this->run_uninstall();

        $this->assertSame( array(), $this->queries );
    }
}
