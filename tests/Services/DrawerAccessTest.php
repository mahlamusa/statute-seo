<?php
/**
 * Tests for DrawerAccess.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\DrawerAccess;

/**
 * The drawer opens for a post or term only when the user may edit it and
 * has the Content Optimizer capability or manage_options.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\DrawerAccess
 */
class DrawerAccessTest extends TestCase {

    /**
     * Set up Brain Monkey.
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
     * Tear down Brain Monkey.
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
     * Give the current user these capabilities; edit_post and edit_term pass for ID 5 only.
     *
     * @since 1.0.0
     *
     * @param string[] $caps The primitive capabilities the user has.
     *
     * @return void
     */
    private function grant( array $caps ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = null ) use ( $caps ): bool {
                if ( in_array( $cap, array( 'edit_post', 'edit_term' ), true ) ) {
                    return in_array( $cap, $caps, true ) && 5 === $id;
                }

                return in_array( $cap, $caps, true );
            }
        );
    }

    /**
     * Capability sets and whether each may open the drawer for object 5.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string[], 1: bool}>
     */
    public static function cases(): array {
        return array(
            'editor with the optimizer capability' => array( array( 'edit_post', 'edit_term', 'statute_seo_optimizer' ), true ),
            'admin with manage_options only'       => array( array( 'edit_post', 'edit_term', 'manage_options' ), true ),
            'contributor without the capability'   => array( array( 'edit_post', 'edit_term' ), false ),
            'optimizer who may not edit'           => array( array( 'statute_seo_optimizer' ), false ),
        );
    }

    /**
     * The post rule needs edit_post and the capability.
     *
     * @since 1.0.0
     *
     * @dataProvider cases
     *
     * @param string[] $caps     The user's capabilities.
     * @param bool     $expected Whether the drawer opens.
     *
     * @return void
     */
    public function test_can_open_post( array $caps, bool $expected ): void {
        $this->grant( $caps );

        $this->assertSame( $expected, DrawerAccess::can_open_post( 5 ) );
    }

    /**
     * The term rule needs edit_term and the capability.
     *
     * @since 1.0.0
     *
     * @dataProvider cases
     *
     * @param string[] $caps     The user's capabilities.
     * @param bool     $expected Whether the drawer opens.
     *
     * @return void
     */
    public function test_can_open_term( array $caps, bool $expected ): void {
        $this->grant( $caps );

        $this->assertSame( $expected, DrawerAccess::can_open_term( 5 ) );
    }

    /**
     * Another object the user may not edit never opens.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_objects_and_zero_do_not_open(): void {
        $this->grant( array( 'edit_post', 'edit_term', 'manage_options' ) );

        $this->assertFalse( DrawerAccess::can_open_post( 6 ) );
        $this->assertFalse( DrawerAccess::can_open_post( 0 ) );
        $this->assertFalse( DrawerAccess::can_open_term( 6 ) );
        $this->assertFalse( DrawerAccess::can_open_term( 0 ) );
    }

    /**
     * The capability rule alone, for screens where the object is implicit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_can_optimize(): void {
        $this->grant( array( 'statute_seo_optimizer' ) );
        $this->assertTrue( DrawerAccess::can_optimize() );

        $this->grant( array( 'manage_options' ) );
        $this->assertTrue( DrawerAccess::can_optimize() );

        $this->grant( array( 'edit_posts' ) );
        $this->assertFalse( DrawerAccess::can_optimize() );
    }
}
