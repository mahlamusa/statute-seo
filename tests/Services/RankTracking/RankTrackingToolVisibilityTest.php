<?php
/**
 * Tests that the rank tracking UI is left out for users who may not manage keywords.
 *
 * @package StatuteSeo\Tests\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\RankTracking;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\Services\RankTracking\RankTrackingTool;

/**
 * The AI page tool card and the drawer's Track link show only when PHP lists
 * the rank tracking tool in the script data, which the JS reads through
 * `rankTrackingAvailable()`. This checks the PHP side of that gate.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\RankTracking\RankTrackingTool
 * @covers \StatuteSeo\Cloud\AiToolRegistry
 */
class RankTrackingToolVisibilityTest extends TestCase {

    /**
     * Set up Brain\Monkey and hook the real tool definition into the registry filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_key' )->alias(
            static function ( $key ) {
                return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
            }
        );
        Filters\expectApplied( AiToolRegistry::FILTER )->andReturnUsing(
            static function ( $tools ) {
                return ( new RankTrackingTool() )->add_tool( $tools );
            }
        );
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
     * Capabilities of a user, with whether the rank tracking tool is listed for them.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string[], 1: bool}> Capabilities held, tool listed.
     */
    public static function cases(): array {
        return array(
            'author without the optimizer capability' => array( array( 'edit_posts' ), false ),
            'Content Optimizer'                       => array( array( 'edit_posts', 'statute_seo_optimizer' ), true ),
        );
    }

    /**
     * The registry lists rank tracking only for users with the optimizer capability.
     *
     * @dataProvider cases
     *
     * @since 1.0.0
     *
     * @param string[] $caps   Capabilities the user holds.
     * @param bool     $listed Whether the tool is listed.
     *
     * @return void
     */
    public function test_tool_is_listed_only_for_optimizers( array $caps, bool $listed ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $capability ) use ( $caps ): bool {
                return in_array( $capability, $caps, true );
            }
        );

        $ids = array_column( AiToolRegistry::all(), 'id' );

        $this->assertSame( $listed, in_array( RankTrackingTool::ID, $ids, true ) );
    }
}
