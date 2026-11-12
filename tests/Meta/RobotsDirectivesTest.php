<?php
/**
 * Tests for RobotsDirectives.
 *
 * @package StatuteSeo\Tests\Meta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Meta;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Meta\RobotsDirectives;

/**
 * RobotsDirectives test suite.
 *
 * @covers \StatuteSeo\Meta\RobotsDirectives
 */
class RobotsDirectivesTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A missing meta value is an empty list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_normalize_turns_missing_meta_into_empty_list(): void {
        $this->assertSame( array(), RobotsDirectives::normalize( '' ) );
    }

    /**
     * Non-strings, blanks and duplicates are dropped and the order is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_normalize_drops_junk_and_duplicates(): void {
        $this->assertSame(
            array( 'noarchive', 'noindex' ),
            RobotsDirectives::normalize( array( 'noarchive', '', 3, 'noindex', 'noarchive' ) )
        );
    }

    /**
     * Has finds a directive only when it is stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_has_checks_the_stored_list(): void {
        $this->assertTrue( RobotsDirectives::has( array( 'nofollow', 'noindex' ), 'noindex' ) );
        $this->assertFalse( RobotsDirectives::has( array( 'nofollow' ), 'noindex' ) );
        $this->assertFalse( RobotsDirectives::has( '', 'noindex' ) );
    }

    /**
     * Merge keeps existing directives and appends only the new ones.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_merge_keeps_existing_and_adds_new(): void {
        $this->assertSame(
            array( 'noarchive', 'noindex', 'nofollow' ),
            RobotsDirectives::merge( array( 'noarchive', 'noindex' ), array( 'noindex', 'nofollow' ) )
        );
    }
}
