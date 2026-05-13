<?php
namespace StatuteSeo\Tests\Utils;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Utils\Logger;

/**
 * @covers \StatuteSeo\Utils\Logger
 */
class LoggerTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_log_appends_entry_to_option(): void {
        $stored = array();

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'current_time' )->justReturn( '2026-03-23 12:00:00' );
        Functions\expect( 'update_option' )->once()->andReturnUsing( function ( $key, $value ) use ( &$stored ) {
            $stored = $value;
            return true;
        } );

        Logger::log( 'optimize', 'success', array( 'post_id' => 1 ) );

        $this->assertCount( 1, $stored );
        $this->assertSame( 'optimize', $stored[0]['action'] );
        $this->assertSame( 'success', $stored[0]['status'] );
        $this->assertSame( array( 'post_id' => 1 ), $stored[0]['data'] );
        $this->assertSame( '2026-03-23 12:00:00', $stored[0]['timestamp'] );
    }

    public function test_log_trims_to_max_entries(): void {
        $existing = array_fill( 0, 500, array(
            'action'    => 'old',
            'status'    => 'ok',
            'timestamp' => '2026-01-01',
            'data'      => array(),
        ) );
        $stored = array();

        Functions\when( 'get_option' )->justReturn( $existing );
        Functions\when( 'current_time' )->justReturn( '2026-03-23 12:00:00' );
        Functions\expect( 'update_option' )->once()->andReturnUsing( function ( $key, $value ) use ( &$stored ) {
            $stored = $value;
            return true;
        } );

        Logger::log( 'new_action', 'success' );

        $this->assertCount( 500, $stored );
        $this->assertSame( 'new_action', $stored[ count( $stored ) - 1 ]['action'] );
    }

    public function test_log_handles_non_array_option(): void {
        $stored = array();

        Functions\when( 'get_option' )->justReturn( 'not_an_array' );
        Functions\when( 'current_time' )->justReturn( '2026-03-23 12:00:00' );
        Functions\expect( 'update_option' )->once()->andReturnUsing( function ( $key, $value ) use ( &$stored ) {
            $stored = $value;
            return true;
        } );

        Logger::log( 'test', 'info' );

        $this->assertCount( 1, $stored );
    }

    public function test_get_recent_returns_newest_first(): void {
        $logs = array(
            array( 'action' => 'first', 'status' => 'ok', 'timestamp' => '2026-01-01', 'data' => array() ),
            array( 'action' => 'second', 'status' => 'ok', 'timestamp' => '2026-01-02', 'data' => array() ),
            array( 'action' => 'third', 'status' => 'ok', 'timestamp' => '2026-01-03', 'data' => array() ),
        );

        Functions\when( 'get_option' )->justReturn( $logs );

        $recent = Logger::get_recent( 50 );
        $this->assertCount( 3, $recent );
        $this->assertSame( 'third', $recent[0]['action'] );
        $this->assertSame( 'first', $recent[2]['action'] );
    }

    public function test_get_recent_respects_limit(): void {
        $logs = array_fill( 0, 10, array(
            'action'    => 'test',
            'status'    => 'ok',
            'timestamp' => '2026-01-01',
            'data'      => array(),
        ) );

        Functions\when( 'get_option' )->justReturn( $logs );

        $recent = Logger::get_recent( 3 );
        $this->assertCount( 3, $recent );
    }

    public function test_get_recent_returns_empty_for_non_array(): void {
        Functions\when( 'get_option' )->justReturn( false );

        $recent = Logger::get_recent();
        $this->assertIsArray( $recent );
        $this->assertEmpty( $recent );
    }
}
