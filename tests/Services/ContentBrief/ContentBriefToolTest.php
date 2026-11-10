<?php
/**
 * Tests for ContentBriefTool.
 *
 * @package StatuteSeo\Tests\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\ContentBrief;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\Cloud\Jobs\ContentBriefHandler;
use StatuteSeo\Services\ContentBrief\ContentBriefTool;

/**
 * Covers the content brief AI tool registration.
 *
 * @covers \StatuteSeo\Services\ContentBrief\ContentBriefTool
 */
class ContentBriefToolTest extends TestCase {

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
     * The tool hooks the registry filter and the failed-job action.
     *
     * @return void
     */
    public function test_registers_hooks(): void {
        $tool = new ContentBriefTool();
        $tool->register_hooks();

        $this->assertNotFalse( has_filter( AiToolRegistry::FILTER, array( $tool, 'add_tool' ) ) );
        $this->assertNotFalse( has_action( 'statute_seo_cloud_job_failed', array( ContentBriefHandler::class, 'failed' ) ) );
    }

    /**
     * The definition is appended to the tools already registered.
     *
     * @return void
     */
    public function test_adds_the_tool_definition(): void {
        $tools = ( new ContentBriefTool() )->add_tool( array( array( 'id' => 'other' ) ) );

        $this->assertCount( 2, $tools );
        $this->assertSame( 'content-brief', $tools[1]['id'] );
        $this->assertSame( 'content_brief', $tools[1]['action'] );
        $this->assertSame( 'Content brief', $tools[1]['label'] );
        $this->assertSame( 'statute_seo_optimizer', $tools[1]['capability'] );
    }
}
