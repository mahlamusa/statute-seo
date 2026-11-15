<?php
/**
 * Tests for TimeLimit.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\TimeLimit;

/**
 * TimeLimit test suite.
 *
 * @covers \StatuteSeo\Utils\TimeLimit
 */
class TimeLimitTest extends TestCase {

    /**
     * Time limit of the test run, restored after each test.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $limit;

    /**
     * Remember the time limit of the test run.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->limit = (int) ini_get( 'max_execution_time' );
    }

    /**
     * Restore the time limit of the test run.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        set_time_limit( $this->limit );
        parent::tearDown();
    }

    /**
     * A 30 second limit is raised to the wait plus the margin.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_raises_a_short_limit_to_the_wait_plus_the_margin(): void {
        set_time_limit( 30 );

        TimeLimit::allow_wait( 95 );

        $this->assertSame( (string) ( 95 + TimeLimit::MARGIN ), ini_get( 'max_execution_time' ) );
    }

    /**
     * A longer configured limit is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keeps_a_longer_limit(): void {
        set_time_limit( 300 );

        TimeLimit::allow_wait( 95 );

        $this->assertSame( '300', ini_get( 'max_execution_time' ) );
    }

    /**
     * A request without a time limit keeps running without one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_a_request_without_a_limit_alone(): void {
        set_time_limit( 0 );

        TimeLimit::allow_wait( 95 );

        $this->assertSame( '0', ini_get( 'max_execution_time' ) );
    }
}
