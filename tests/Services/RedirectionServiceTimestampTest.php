<?php
/**
 * Unit tests for the clock RedirectionService stamps updated_at with.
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

/**
 * Unit tests for the redirect updated_at timestamp.
 *
 * @covers \StatuteSeo\Services\RedirectionService
 *
 * @since 1.0.0
 */
class RedirectionServiceTimestampTest extends TestCase {

    /**
     * Value the stubbed database returns for SELECT NOW().
     *
     * @since 1.0.0
     *
     * @var string
     */
    const DB_NOW = '2026-11-12 18:00:00';

    /**
     * Set up Brain Monkey and a $wpdb mock whose clock differs from WordPress local time.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( '__' )->returnArg( 1 );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'esc_url_raw' )->returnArg( 1 );
        Functions\when( 'current_time' )->justReturn( '2026-11-12 20:00:00' );

        $wpdb         = Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $query ) {
                return $query;
            }
        );
        $wpdb->shouldReceive( 'get_var' )->andReturnUsing(
            static function ( $query ) {
                return 'SELECT NOW()' === $query ? self::DB_NOW : 'wp_statute_seo_redirections';
            }
        );

        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Tear down Brain Monkey after each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        parent::tearDown();
    }

    /**
     * The update() method stamps updated_at with the database clock.
     *
     * The created_at and last_accessed columns and the hit log are stamped by the
     * database, so a WordPress local time here could put updated_at hours
     * before created_at.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_stamps_updated_at_with_database_clock(): void {
        $GLOBALS['wpdb']->shouldReceive( 'update' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return self::DB_NOW === $data['updated_at'];
                    }
                ),
                array( 'id' => 7 ),
                Mockery::any(),
                array( '%d' )
            )
            ->andReturn( 1 );

        $this->assertTrue( ( new RedirectionService() )->update( 7, array( 'status' => 'inactive' ) ) );
    }
}
