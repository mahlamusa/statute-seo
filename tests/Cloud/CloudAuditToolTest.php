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
use StatuteSeo\Settings;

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
     * Turn the Site Auditor module on or off in the stored settings.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether the Site Auditor module is enabled.
     *
     * @return void
     */
    private function site_auditor_module( bool $enabled ): void {
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) use ( $enabled ) {
                if ( Settings::OPTION_KEY !== $key ) {
                    return $fallback;
                }
                return array( 'modules' => array( 'enabled' => $enabled ? array( 'seo-analysis' ) : array() ) );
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
     * The tool is appended with its cost key and the Site Auditor submenu capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_appends_the_tool(): void {
        $this->site_auditor_module( true );
        $tools = CloudAuditTool::register( array( array( 'id' => 'other' ) ) );

        $this->assertCount( 2, $tools );
        $this->assertSame( 'cloud-audit', $tools[1]['id'] );
        $this->assertSame( 'cloud_audit', $tools[1]['action'] );
        $this->assertSame( CloudAuditTool::CAPABILITY, $tools[1]['capability'] );
        $this->assertSame( 'manage_options', CloudAuditTool::CAPABILITY );
    }

    /**
     * A broken filter value is replaced by a list holding only this tool.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_tolerates_a_non_array(): void {
        $this->site_auditor_module( true );
        $tools = CloudAuditTool::register( null );

        $this->assertCount( 1, $tools );
        $this->assertSame( CloudAuditTool::ID, $tools[0]['id'] );
    }

    /**
     * Without the Site Auditor module the tool is left out, so the AI page shows no card.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_skips_the_tool_when_the_site_auditor_module_is_off(): void {
        $this->site_auditor_module( false );
        $other = array( array( 'id' => 'other' ) );

        $this->assertSame( $other, CloudAuditTool::register( $other ) );
        $this->assertSame( array(), CloudAuditTool::register( null ) );
    }
}
