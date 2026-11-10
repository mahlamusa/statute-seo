<?php
/**
 * Tests for CloudAuditTool.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\CloudAuditTool;

/**
 * Covers the cloud audit AI tool definition.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Cloud\CloudAuditTool
 */
class CloudAuditToolTest extends TestCase {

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
        Functions\when( '__' )->returnArg();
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
     * The tool is appended with its cost key and the Site Auditor capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_appends_the_tool(): void {
        $tools = CloudAuditTool::register( array( array( 'id' => 'other' ) ) );

        $this->assertCount( 2, $tools );
        $this->assertSame( 'cloud-audit', $tools[1]['id'] );
        $this->assertSame( 'cloud_audit', $tools[1]['action'] );
        $this->assertSame( 'statute_seo_site_auditor', $tools[1]['capability'] );
    }

    /**
     * A broken filter value is replaced by a list holding only this tool.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_tolerates_a_non_array(): void {
        $tools = CloudAuditTool::register( null );

        $this->assertCount( 1, $tools );
        $this->assertSame( CloudAuditTool::ID, $tools[0]['id'] );
    }
}
