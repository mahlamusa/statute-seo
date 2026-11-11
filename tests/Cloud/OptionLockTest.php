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
        $token = OptionLock::acquire( self::NAME, self::STALE_AFTER );
        $this->assertNotNull( $token );
        $this->assertSame( array( self::NAME => $token ), $this->db->rows );
        $this->assertNull( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );

        OptionLock::release( self::NAME, $token );

        $this->assertSame( array(), $this->db->rows );
        $this->assertNotNull( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
    }

    /**
     * Two holders taking the lock in the same second get different tokens.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_tokens_differ_within_the_same_second(): void {
        $first = OptionLock::acquire( self::NAME, self::STALE_AFTER );
        OptionLock::release( self::NAME, $first );
        $second = OptionLock::acquire( self::NAME, self::STALE_AFTER );

        $this->assertNotSame( $first, $second );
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

        $this->assertNull( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
        $this->assertNotNull( $rival );
        $this->assertSame( array( self::NAME => $rival ), $this->db->rows );
    }

    /**
     * A stale lock is taken over.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_stale_lock_is_taken_over(): void {
        $this->db->rows[ self::NAME ] = ( time() - self::STALE_AFTER - 1 ) . '-old';

        $token = OptionLock::acquire( self::NAME, self::STALE_AFTER );

        $this->assertNotNull( $token );
        $this->assertSame( array( self::NAME => $token ), $this->db->rows );
    }

    /**
     * A fresh lock is not taken over.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fresh_lock_is_not_taken_over(): void {
        $held                         = ( time() - self::STALE_AFTER ) . '-held';
        $this->db->rows[ self::NAME ] = $held;

        $this->assertNull( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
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
        $this->db->rows[ self::NAME ] = ( time() - self::STALE_AFTER - 1 ) . '-old';
        $rival                        = null;
        $this->db->before_delete      = function () use ( &$rival ): void {
            $this->db->before_delete = null;
            $rival                   = OptionLock::acquire( self::NAME, self::STALE_AFTER );
        };

        $this->assertNull( OptionLock::acquire( self::NAME, self::STALE_AFTER ) );
        $this->assertNotNull( $rival );
        $this->assertSame( array( self::NAME => $rival ), $this->db->rows );
    }

    /**
     * A holder that outlived the stale age and lost the lock does not release the new holder's lock.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_holder_that_lost_the_lock_does_not_release_the_new_holder(): void {
        $old_token = OptionLock::acquire( self::NAME, self::STALE_AFTER );
        // A stale age below zero makes the old holder's lock count as abandoned now.
        $new_token = OptionLock::acquire( self::NAME, -1 );

        OptionLock::release( self::NAME, $old_token );

        $this->assertNotNull( $new_token );
        $this->assertSame( array( self::NAME => $new_token ), $this->db->rows );
    }
}
