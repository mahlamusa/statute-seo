<?php
/**
 * Tests for promoting a 404 log entry to a redirect rule.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\Monitor404Controller;
use StatuteSeo\Services\Monitor404Service;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use WP_Error;
use WP_REST_Request;

/**
 * Promoting creates the rule and marks the entry redirected. When the
 * entry cannot be marked, the rule is deleted again and the error is
 * returned, by the service and by the REST route.
 *
 * Each test runs in its own process because the module registry and the
 * redirection service are replaced with mocks.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\Monitor404Service
 * @covers \StatuteSeo\REST\Monitor404Controller
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class Monitor404ServicePromoteTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Fake database.
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Mocked redirection service.
     *
     * @var Mockery\MockInterface
     */
    private $redirects;

    /**
     * Stub WordPress, the database, the module registry and the redirection service.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        Functions\stubTranslationFunctions();
        Functions\when( 'current_time' )->justReturn( '2026-12-05 10:00:00' );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $value ) {
                return $value instanceof WP_Error;
            }
        );

        $this->use_db( new CountingWpdb() );

        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturn( true );
        $this->redirects = Mockery::mock( 'overload:\StatuteSeo\Services\RedirectionService' );
        $this->redirects->shouldReceive( 'create' )->atMost()->once()->andReturn( 12 );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Make the database refuse the update of the log entry, as wpdb does for a value longer than its column.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function refuse_log_update(): void {
        $db = new class() extends CountingWpdb {
            /**
             * Refuse every update.
             *
             * @since 1.0.0
             *
             * @param string $table Table name.
             *
             * @return false
             */
            public function update( $table ) {
                $this->writes[] = 'refused update ' . $table;
                return false;
            }
        };
        $this->use_db( $db );
    }

    /**
     * Use a fake database that holds the log entry.
     *
     * @since 1.0.0
     *
     * @param CountingWpdb $db Fake database.
     *
     * @return void
     */
    private function use_db( CountingWpdb $db ): void {
        $db->row         = array(
            'id'  => 5,
            'uri' => '/missing/',
        );
        $this->db        = $db;
        $GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * A marked entry keeps its new rule and answers the rule ID.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_promote_keeps_the_rule_when_the_entry_is_marked(): void {
        $this->redirects->shouldNotReceive( 'delete' );

        $this->assertSame( 12, ( new Monitor404Service() )->promote( 5, 'https://example.test/new/', 301 ) );
        $this->assertSame( array( 'update wp_statute_seo_404_logs' ), $this->db->writes );
    }

    /**
     * An entry the database refuses to mark deletes the new rule and answers db_error.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_promote_deletes_the_rule_when_the_entry_cannot_be_marked(): void {
        $this->refuse_log_update();
        $this->redirects->shouldReceive( 'delete' )->once()->with( 12 )->andReturn( true );

        $result = ( new Monitor404Service() )->promote( 5, 'https://example.test/new/', 301 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'db_error', $result->get_error_code() );
        $this->assertSame( 500, $result->get_error_data()['status'] );
    }

    /**
     * The promote route answers the error instead of a success response when the entry cannot be marked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_promote_route_returns_the_error_when_the_entry_cannot_be_marked(): void {
        $this->refuse_log_update();
        $this->redirects->shouldReceive( 'delete' )->once()->with( 12 )->andReturn( true );

        $request = new WP_REST_Request();
        $request->set_param( 'id', 5 );
        $request->set_param( 'target_url', 'https://example.test/new/' );
        $request->set_param( 'header_code', 301 );

        $result = ( new Monitor404Controller() )->promote_to_redirect( $request );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'db_error', $result->get_error_code() );
    }

    /**
     * A target longer than the column answers target_too_long before any rule or entry is written.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_promote_refuses_a_target_longer_than_the_column(): void {
        $this->redirects->shouldNotReceive( 'delete' );

        $result = ( new Monitor404Service() )->promote( 5, '/' . str_repeat( 'a', Monitor404Service::MAX_TARGET_LENGTH ), 301 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'target_too_long', $result->get_error_code() );
        $this->assertSame( 400, $result->get_error_data()['status'] );
        $this->assertSame( array(), $this->db->writes );
    }
}
