<?php
/**
 * Tests for AiActionsCapability.
 *
 * @package StatuteSeo\Tests\RoleManager
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\RoleManager;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\RoleManager\AiActionsCapability;

/**
 * The AI actions meta capability needs the Content Optimizer capability or manage_options.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\RoleManager\AiActionsCapability
 */
class AiActionsCapabilityTest extends TestCase {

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
        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The mapping is added to map_meta_cap.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_the_mapping(): void {
        $capability = new AiActionsCapability();
        Filters\expectAdded( 'map_meta_cap' )->once()->with( array( $capability, 'map' ), 10, 3 );

        $capability->register_hooks();
    }

    /**
     * A Content Optimizer needs only the Content Optimizer capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_optimizers_need_the_optimizer_capability(): void {
        Functions\expect( 'user_can' )->once()->with( 7, 'statute_seo_optimizer' )->andReturn( true );

        $this->assertSame( array( 'statute_seo_optimizer' ), ( new AiActionsCapability() )->map( array( AiActionsCapability::NAME ), AiActionsCapability::NAME, 7 ) );
    }

    /**
     * Everyone else needs manage_options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_others_need_manage_options(): void {
        Functions\when( 'user_can' )->justReturn( false );

        $this->assertSame( array( 'manage_options' ), ( new AiActionsCapability() )->map( array( AiActionsCapability::NAME ), AiActionsCapability::NAME, 7 ) );
    }

    /**
     * Other capabilities are left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_capabilities_are_unchanged(): void {
        Functions\expect( 'user_can' )->never();

        $this->assertSame( array( 'edit_others_posts' ), ( new AiActionsCapability() )->map( array( 'edit_others_posts' ), 'edit_post', 7 ) );
    }
}
