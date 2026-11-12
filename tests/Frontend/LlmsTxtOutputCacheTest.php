<?php
/**
 * Tests for llms.txt cache invalidation on robots meta changes.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Meta\RobotsDirectives;

/**
 * Checks that post robots meta written from anywhere clears the llms.txt caches.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LlmsTxtOutput
 */
class LlmsTxtOutputCacheTest extends TestCase {

    /**
     * Transient names deleted.
     *
     * @var array<int, string>
     */
    private array $deleted = array();

    /**
     * Stub delete_transient and reset the request guard.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->deleted = array();

        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                $this->deleted[] = $key;
                return true;
            }
        );

        $flag = new ReflectionProperty( LlmsTxtOutput::class, 'invalidated' );
        $flag->setAccessible( true );
        $flag->setValue( null, false );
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
     * A robots meta change clears both llms.txt caches.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_meta_change_invalidates(): void {
        ( new LlmsTxtOutput() )->on_meta_change( array( 1 ), 10, RobotsDirectives::META_KEY );

        $this->assertSame( array( LlmsTxtOutput::CACHE_KEY, LlmsTxtOutput::CACHE_KEY_FULL ), $this->deleted );
    }

    /**
     * Other meta keys leave the caches alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_meta_change_does_not_invalidate(): void {
        ( new LlmsTxtOutput() )->on_meta_change( 1, 10, '_statute_seo_title' );

        $this->assertSame( array(), $this->deleted );
    }

    /**
     * The added, updated and deleted post meta hooks are registered.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_hooks_listens_to_post_meta(): void {
        $output = new LlmsTxtOutput();
        $output->register_hooks();

        foreach ( array( 'added', 'updated', 'deleted' ) as $verb ) {
            $hook = "{$verb}_post_meta";
            $this->assertNotFalse( has_action( $hook, array( $output, 'on_meta_change' ) ), $hook );
        }
    }
}
