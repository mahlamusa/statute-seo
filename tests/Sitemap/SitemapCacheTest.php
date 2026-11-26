<?php
/**
 * Tests for sitemap cache invalidation.
 *
 * @package StatuteSeo\Tests\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Sitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Sitemap\SitemapCache;

/**
 * Checks that the generation-salted sitemap cache invalidates on every trigger.
 *
 * The transient and option stubs keep values in memory, the way a persistent
 * object cache does, so nothing ever lands in a wp_options row.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Sitemap\SitemapCache
 */
class SitemapCacheTest extends TestCase {

    /**
     * In-memory transient store.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * In-memory option store.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Number of update_option calls made.
     *
     * @var int
     */
    private int $option_writes = 0;

    /**
     * Stub the transient and option functions and reset the request guard.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                return $this->transients[ $key ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value ) {
                $this->transients[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) {
                return $this->options[ $key ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
                ++$this->option_writes;
                $this->options[ $key ] = $value;
                return true;
            }
        );

        $this->reset_guard();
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
     * Clear the once-per-request invalidation guard.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function reset_guard(): void {
        $flag = new ReflectionProperty( SitemapCache::class, 'invalidated' );
        $flag->setAccessible( true );
        $flag->setValue( null, false );
    }

    /**
     * The transient name carries the current generation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_key_is_salted_with_the_generation(): void {
        $this->options[ SitemapCache::GENERATION_OPTION ] = 3;

        ( new SitemapCache() )->set( 'index', '<xml/>' );

        $this->assertSame( array( 'statute_seo_sitemap_3_index' => '<xml/>' ), $this->transients );
    }

    /**
     * Invalidation hides cached XML even when transients live in an object cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_invalidate_all_works_without_wp_options_rows(): void {
        $cache = new SitemapCache();
        $cache->set( 'index', '<xml/>' );
        $this->assertSame( '<xml/>', $cache->get( 'index' ) );

        $cache->invalidate_all();

        $this->assertFalse( $cache->get( 'index' ) );
        $this->assertSame( 1, $this->options[ SitemapCache::GENERATION_OPTION ] );
    }

    /**
     * A second invalidation in the same request does not write again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_invalidate_all_runs_once_per_request(): void {
        $cache = new SitemapCache();
        $cache->invalidate_all();
        $cache->invalidate_all();

        $this->assertSame( 1, $this->option_writes );
    }

    /**
     * The robots and exclude meta keys invalidate the cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_meta_change_on_watched_keys_invalidates(): void {
        $cache = new SitemapCache();

        foreach ( array( RobotsDirectives::META_KEY, SitemapCache::EXCLUDE_META_KEY ) as $key ) {
            $this->reset_guard();
            $this->option_writes = 0;

            $cache->on_meta_change( 1, 10, $key );

            $this->assertSame( 1, $this->option_writes, $key );
        }
    }

    /**
     * The deleted meta hooks pass an array of meta IDs and still invalidate.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_meta_delete_with_id_list_invalidates(): void {
        ( new SitemapCache() )->on_meta_change( array( 1, 2 ), 10, SitemapCache::EXCLUDE_META_KEY );

        $this->assertSame( 1, $this->option_writes );
    }

    /**
     * Other meta keys leave the cache alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_meta_change_on_other_keys_does_not_invalidate(): void {
        ( new SitemapCache() )->on_meta_change( 1, 10, '_statute_seo_title' );

        $this->assertSame( 0, $this->option_writes );
    }

    /**
     * Post, term, user, meta and plugin activation hooks are all registered.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_hooks_covers_every_trigger(): void {
        $cache = new SitemapCache();
        $cache->register_hooks();

        $actions = array(
            'save_post',
            'delete_post',
            'transition_post_status',
            'created_term',
            'edited_term',
            'delete_term',
            'profile_update',
            'deleted_user',
            'activated_plugin',
            'deactivated_plugin',
            'update_option_permalink_structure',
            'update_option_category_base',
            'update_option_tag_base',
        );
        foreach ( $actions as $action ) {
            $this->assertNotFalse( has_action( $action, array( $cache, 'invalidate_all' ) ), $action );
        }

        foreach ( array( 'post', 'term', 'user' ) as $type ) {
            foreach ( array( 'added', 'updated', 'deleted' ) as $verb ) {
                $hook = "{$verb}_{$type}_meta";
                $this->assertNotFalse( has_action( $hook, array( $cache, 'on_meta_change' ) ), $hook );
            }
        }
    }
}
