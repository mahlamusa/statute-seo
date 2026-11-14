<?php
/**
 * Tests for AiToolRegistry.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\AiToolRegistry;

/**
 * Covers the AI tools filter.
 *
 * @covers \StatuteSeo\Cloud\AiToolRegistry
 */
class AiToolRegistryTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'sanitize_key' )->alias(
            function ( $key ) {
                return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
            }
        );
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
     * No tool is registered by default.
     *
     * @return void
     */
    public function test_empty_by_default(): void {
        $this->assertSame( array(), AiToolRegistry::all() );
    }

    /**
     * Valid tools are normalised; invalid ones and tools the user may not see are dropped.
     *
     * @return void
     */
    public function test_normalises_and_filters_tools(): void {
        Functions\when( 'current_user_can' )->alias(
            function ( $capability ) {
                return 'manage_options' !== $capability;
            }
        );
        Filters\expectApplied( AiToolRegistry::FILTER )
            ->once()
            ->andReturn(
                array(
                    array(
                        'id'     => 'keyword-research',
                        'label'  => 'Keyword research',
                        'action' => 'keyword_research',
                    ),
                    array(
                        'id'         => 'admin-only',
                        'label'      => 'Admin only',
                        'capability' => 'manage_options',
                    ),
                    array( 'label' => 'No id' ),
                    'not an array',
                )
            );

        $this->assertSame(
            array(
                array(
                    'id'          => 'keyword-research',
                    'label'       => 'Keyword research',
                    'description' => '',
                    'action'      => 'keyword_research',
                    'icon'        => '',
                    'capability'  => 'edit_posts',
                    'url'         => '',
                ),
            ),
            AiToolRegistry::all()
        );
    }

    /**
     * A tool added from PHP keeps its http(s) link, so its card can open it.
     *
     * @return void
     */
    public function test_added_tool_keeps_its_link(): void {
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'esc_url_raw' )->alias(
            function ( $url, $protocols ) {
                return in_array( strtolower( (string) strtok( $url, ':' ) ), $protocols, true ) ? $url : '';
            }
        );
        Filters\expectApplied( AiToolRegistry::FILTER )
            ->once()
            ->andReturn(
                array(
                    array(
                        'id'    => 'my-tool',
                        'label' => 'My tool',
                        'url'   => 'https://example.test/wp-admin/admin.php?page=my-tool',
                    ),
                    array(
                        'id'    => 'bad-link',
                        'label' => 'Bad link',
                        'url'   => 'javascript:alert(1)',
                    ),
                )
            );

        $tools = AiToolRegistry::all();

        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=my-tool', $tools[0]['url'] );
        $this->assertSame( '', $tools[1]['url'] );
    }

    /**
     * A filter that returns something other than an array yields no tools.
     *
     * @return void
     */
    public function test_non_array_filter_result(): void {
        Filters\expectApplied( AiToolRegistry::FILTER )->once()->andReturn( 'nope' );

        $this->assertSame( array(), AiToolRegistry::all() );
    }
}
