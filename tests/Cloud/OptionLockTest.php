<?php
/**
 * Tests for OptionLock.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\OptionLock;

/**
 * OptionLock test suite.
 *
 * @covers \StatuteSeo\Cloud\OptionLock
 */
class OptionLockTest extends TestCase {

    /**
     * Option name used by every test.
     *
     * @var string
     */
    private const NAME = 'statute_seo_test_lock';

    /**
     * Seconds after which the test lock is stale.
     *
     * @var int
     */
    private const STALE_AFTER = 30;

    /**
     * Options table stand-in.
     *
     * @var FakeClaimDb
     */
    private FakeClaimDb $db;

    /**
     * Install the options table stand-in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->db        = new FakeClaimDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Remove the options table stand-in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        parent::tearDown();
    }

    /**
     * A held lock is not given to a second request, and is free again once released.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_lock_is_held_until_released(): void {
        $this->assertTrue( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
        $this->assertFalse( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );

        OptionLock::release( self::NAME );

        $this->assertSame( array(), $this->db->rows );
        $this->assertTrue( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
    }

    /**
     * Of two overlapping attempts, the one whose insert lands first wins and the other loses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_only_one_of_two_overlapping_attempts_wins(): void {
        $rival                   = null;
        $this->db->before_insert = function () use ( &$rival ): void {
            $this->db->before_insert = null;
            $rival                   = OptionLock::acquire( self::NAME, self::STALE_AFTER );
        };

        $this->assertFalse( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
        $this->assertTrue( $rival );
    }

    /**
     * A stale lock is taken over.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_stale_lock_is_taken_over(): void {
        $this->db->rows[ self::NAME ] = (string) ( time() - self::STALE_AFTER - 1 );

        $this->assertTrue( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
        $this->assertSame( array( self::NAME => (string) time() ), $this->db->rows );
    }

    /**
     * A fresh lock is not taken over.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fresh_lock_is_not_taken_over(): void {
        $held                         = (string) ( time() - self::STALE_AFTER );
        $this->db->rows[ self::NAME ] = $held;

        $this->assertFalse( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
        $this->assertSame( array( self::NAME => $held ), $this->db->rows );
    }

    /**
     * When two requests read the same stale lock, the one that deletes it first takes it over
     * and the other's delete no longer matches, so it loses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_only_one_of_two_racing_stale_takeovers_wins(): void {
        $this->db->rows[ self::NAME ] = (string) ( time() - self::STALE_AFTER - 1 );
        $rival                        = null;
        $this->db->before_delete      = function () use ( &$rival ): void {
            $this->db->before_delete = null;
            $rival                   = OptionLock::acquire( self::NAME, self::STALE_AFTER );
        };

        $this->assertFalse( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
        $this->assertTrue( $rival );
        $this->assertSame( array( self::NAME => (string) time() ), $this->db->rows );
    }
}
