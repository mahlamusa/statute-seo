<?php
/**
 * Tests for the llms.txt canonical redirect filter.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LlmsTxtOutput;

/**
 * Checks that llms.txt requests skip the canonical redirect.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LlmsTxtOutput
 */
class LlmsTxtOutputCanonicalTest extends TestCase {

    /**
     * Query vars returned by the get_query_var stub.
     *
     * @var array<string, mixed>
     */
    private array $query_vars = array();

    /**
     * Set up Brain Monkey and the query var stub.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->query_vars = array();
        Functions\when( 'get_query_var' )->alias(
            function ( $name, $fallback = '' ) {
                return $this->query_vars[ $name ] ?? $fallback;
            }
        );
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
     * The canonical filter is registered with the other hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_hooks_adds_canonical_filter(): void {
        $handler = new LlmsTxtOutput();
        $handler->register_hooks();

        $this->assertSame( 10, has_filter( 'redirect_canonical', array( $handler, 'disable_canonical_redirect' ) ) );
    }

    /**
     * A llms.txt request cancels the canonical redirect.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_canonical_redirect_is_cancelled_for_own_requests(): void {
        $this->query_vars['statute_seo_llms'] = '1';

        $this->assertFalse( ( new LlmsTxtOutput() )->disable_canonical_redirect( 'http://example.test/file.txt/' ) );
    }

    /**
     * Other requests keep their canonical redirect.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_canonical_redirect_is_kept_for_other_requests(): void {
        $url = 'http://example.test/hello-world/';

        $this->assertSame( $url, ( new LlmsTxtOutput() )->disable_canonical_redirect( $url ) );
    }
}
