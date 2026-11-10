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

        $this->queries   = array();
        $queries         = &$this->queries;
        $wpdb            = new class( $queries ) {
            // phpcs:disable Squiz.Commenting
            public $options  = 'wp_options';
            public $postmeta = 'wp_postmeta';
            public $termmeta = 'wp_termmeta';
            public $usermeta = 'wp_usermeta';
            public $prefix   = 'wp_';
            private $log;

            public function __construct( array &$log ) {
                $this->log = &$log;
            }

            public function esc_like( $text ) {
                return addcslashes( $text, '_%\\' );
            }

            public function prepare( $query, ...$args ) {
                return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
            }

            public function query( $query ) {
                $this->log[] = $query;
                return 1;
            }
            // phpcs:enable Squiz.Commenting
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
     * @param bool $delete_data Whether data deletion on uninstall is chosen.
     *
     * @return void
     */
    private function stub_options( bool $delete_data ): void {
        $options = array(
            'statute_seo_settings'      => array( 'general' => array( 'delete_data_on_uninstall' => $delete_data ) ),
            'statute_seo_cloud_account' => array(
                'connected'      => true,
                'access_token'   => Encryption::encrypt( 'access-token-value' ),
                'refresh_token'  => Encryption::encrypt( 'refresh-token-value' ),
                'webhook_secret' => '',
            ),
        );

        Functions\when( 'get_option' )->alias(
            function ( $name, $default_value = false ) use ( $options ) {
                return $options[ $name ] ?? $default_value;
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
     * Without data deletion, nothing is revoked and options stay.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_without_data_deletion_options_stay_and_token_is_kept(): void {
        $this->stub_options( false );

        Functions\expect( 'wp_remote_post' )->never();

        $this->run_uninstall();

        $this->assertSame( array(), $this->queries );
    }
}
