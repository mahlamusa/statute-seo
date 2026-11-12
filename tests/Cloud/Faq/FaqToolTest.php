<?php
/**
 * Tests for FaqTool.
 *
 * @package StatuteSeo\Tests\Cloud\Faq
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\Faq;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Faq\FaqTool;

/**
 * Covers the FAQ generator AI tool definition.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Cloud\Faq\FaqTool
 */
class FaqToolTest extends TestCase {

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
     * The tool is appended with its cost key and needs the edit_posts capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_appends_the_tool_for_post_editors(): void {
        $tools = FaqTool::register( array( array( 'id' => 'other' ) ) );

        $this->assertCount( 2, $tools );
        $this->assertSame( FaqTool::ID, $tools[1]['id'] );
        $this->assertSame( 'faq', $tools[1]['action'] );
        $this->assertSame( 'edit_posts', $tools[1]['capability'] );
    }

    /**
     * A broken filter value is replaced by a list holding only this tool.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_tolerates_a_non_array(): void {
        $tools = FaqTool::register( null );

        $this->assertCount( 1, $tools );
        $this->assertSame( FaqTool::ID, $tools[0]['id'] );
    }
}
