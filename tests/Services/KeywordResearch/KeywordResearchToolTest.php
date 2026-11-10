<?php
/**
 * Tests for KeywordResearchTool.
 *
 * @package StatuteSeo\Tests\Services\KeywordResearch
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\KeywordResearch;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\Cloud\Jobs\KeywordResearchHandler;
use StatuteSeo\Services\KeywordResearch\KeywordResearchTool;

/**
 * Covers registering keyword research in the AI tools registry.
 *
 * @covers \StatuteSeo\Services\KeywordResearch\KeywordResearchTool
 */
class KeywordResearchToolTest extends TestCase {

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
        $tool = new KeywordResearchTool();
        $tool->register_hooks();

        $this->assertNotFalse( has_filter( AiToolRegistry::FILTER, array( $tool, 'add_tool' ) ) );
        $this->assertNotFalse( has_action( 'statute_seo_cloud_job_failed', array( KeywordResearchHandler::class, 'failed' ) ) );
    }

    /**
     * The definition is appended to the tools already registered.
     *
     * @return void
     */
    public function test_adds_the_tool_definition(): void {
        $tools = ( new KeywordResearchTool() )->add_tool( array( array( 'id' => 'other' ) ) );

        $this->assertCount( 2, $tools );
        $this->assertSame( 'keyword-research', $tools[1]['id'] );
        $this->assertSame( 'keyword_research', $tools[1]['action'] );
        $this->assertSame( 'Keyword research', $tools[1]['label'] );
        $this->assertSame( 'statute_seo_optimizer', $tools[1]['capability'] );
    }
}
