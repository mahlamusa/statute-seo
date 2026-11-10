<?php
/**
 * Tests for OptimizeService::error_message().
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\OptimizeService;
use WP_Error;

/**
 * Covers the user-facing messages for Statute Cloud's coded optimize rejections.
 *
 * @covers \StatuteSeo\Optimize\OptimizeService::error_message
 */
class OptimizeErrorMessageTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Coded 422s from the cloud get clear messages; others keep theirs.
     *
     * @return void
     */
    public function test_maps_coded_rejections(): void {
        $too_long = new WP_Error(
            'api_error',
            'Content too long.',
            array(
                'status' => 422,
                'code'   => 'content_too_long',
            )
        );
        $this->assertSame( 'This post is too long to optimize with AI.', OptimizeService::error_message( $too_long ) );

        $no_metrics = new WP_Error(
            'api_error',
            'x',
            array(
                'status' => 422,
                'code'   => 'no_actionable_metrics',
            )
        );
        $this->assertStringContainsString( 'nothing it can fix', OptimizeService::error_message( $no_metrics ) );

        $this->assertSame( 'Something else.', OptimizeService::error_message( new WP_Error( 'api_error', 'Something else.' ) ) );
    }
}
