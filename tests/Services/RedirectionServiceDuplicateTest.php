<?php
/**
 * Unit tests for how RedirectionService refuses a duplicate source URL.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RedirectionService;
use WP_Error;

/**
 * A source URL another rule has is refused before the insert or update, so the
 * database logs no duplicate-key error; the unique key stays the backstop.
 *
 * @covers \StatuteSeo\Services\RedirectionService
 *
 * @since 1.0.0
 */
class RedirectionServiceDuplicateTest extends TestCase {

    /**
     * Rule data to create.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private const DATA = array(
        'source_url'  => '/old/',
        'target_url'  => '/new/',
        'header_code' => 301,
    );

    /**
     * Set up Brain Monkey and a wpdb mock.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'wp_validate_boolean' )->alias( 'boolval' );
        Functions\when( '__' )->returnArg( 1 );
        Functions\when( 'esc_url_raw' )->returnArg( 1 );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );

        $wpdb             = Mockery::mock();
        $wpdb->prefix     = 'wp_';
        $wpdb->last_error = '';
        $wpdb->insert_id  = 0;
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( string $query, ...$args ): string {
                return $query . '|' . implode( '|', $args );
            }
        );

        $GLOBALS['wpdb'] = $wpdb;
    }

    /**
     * Tear down Brain Monkey and the wpdb mock.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * A source URL another rule has is refused without an insert.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_refuses_an_existing_source_before_the_insert(): void {
        $GLOBALS['wpdb']->shouldReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 /' ) )->andReturn( '1' );
        $GLOBALS['wpdb']->shouldNotReceive( 'insert' );

        $result = ( new RedirectionService() )->create( self::DATA );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'duplicate_source', $result->get_error_code() );
    }

    /**
     * A rule a concurrent request added after the check is still refused by the unique key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_maps_a_duplicate_key_race_to_duplicate_source(): void {
        $wpdb = $GLOBALS['wpdb'];
        $wpdb->shouldReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 /' ) )->andReturn( null );
        $wpdb->shouldReceive( 'insert' )->once()->andReturnUsing(
            static function () use ( $wpdb ) {
                $wpdb->last_error = "Duplicate entry 'abc' for key 'source_hash'";

                return false;
            }
        );

        $result = ( new RedirectionService() )->create( self::DATA );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'duplicate_source', $result->get_error_code() );
    }

    /**
     * A new source URL is inserted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_inserts_a_new_source(): void {
        $wpdb            = $GLOBALS['wpdb'];
        $wpdb->insert_id = 7;
        $wpdb->shouldReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 /' ) )->andReturn( null );
        $wpdb->shouldReceive( 'insert' )->once()->andReturn( 1 );

        $this->assertSame( 7, ( new RedirectionService() )->create( self::DATA ) );
    }

    /**
     * An update to a source URL another rule has is refused without a write.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_refuses_another_rules_source_before_the_write(): void {
        $wpdb = $GLOBALS['wpdb'];
        $wpdb->shouldReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 .*id <> %d.*\|' . sha1( '/taken/' ) . '\|7$/' ) )->once()->andReturn( '1' );
        $wpdb->shouldNotReceive( 'update' );

        $result = ( new RedirectionService() )->update( 7, array( 'source_url' => '/taken/' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'duplicate_source', $result->get_error_code() );
    }

    /**
     * An update to a source URL no other rule has is written.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_writes_a_free_source(): void {
        $wpdb = $GLOBALS['wpdb'];
        $wpdb->shouldReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 /' ) )->once()->andReturn( null );
        $wpdb->shouldReceive( 'get_var' )->with( 'SELECT NOW()' )->andReturn( '2026-01-01 00:00:00' );
        $wpdb->shouldReceive( 'update' )->once()->andReturn( 1 );

        $this->assertTrue( ( new RedirectionService() )->update( 7, array( 'source_url' => '/free/' ) ) );
    }

    /**
     * An update that leaves the source URL alone runs no duplicate check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_without_a_source_runs_no_check(): void {
        $wpdb = $GLOBALS['wpdb'];
        $wpdb->shouldNotReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 /' ) );
        $wpdb->shouldReceive( 'get_var' )->with( 'SELECT NOW()' )->andReturn( '2026-01-01 00:00:00' );
        $wpdb->shouldReceive( 'update' )->once()->andReturn( 1 );

        $this->assertTrue( ( new RedirectionService() )->update( 7, array( 'status' => 'inactive' ) ) );
    }

    /**
     * A source URL a concurrent request took after the check is still refused by the unique key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_maps_a_duplicate_key_race_to_duplicate_source(): void {
        $wpdb = $GLOBALS['wpdb'];
        $wpdb->shouldReceive( 'get_var' )->with( Mockery::pattern( '/^SELECT 1 /' ) )->andReturn( null );
        $wpdb->shouldReceive( 'get_var' )->with( 'SELECT NOW()' )->andReturn( '2026-01-01 00:00:00' );
        $wpdb->shouldReceive( 'update' )->once()->andReturnUsing(
            static function () use ( $wpdb ) {
                $wpdb->last_error = "Duplicate entry 'abc' for key 'source_hash'";

                return false;
            }
        );

        $result = ( new RedirectionService() )->update( 7, array( 'source_url' => '/raced/' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'duplicate_source', $result->get_error_code() );
    }
}
