<?php
/**
 * Test helper that stands in for the WordPress object cache.
 *
 * @package StatuteSeo\Tests\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Support;

use Brain\Monkey\Functions;

/**
 * Backs the wp_cache_* functions with an in-memory store for one test.
 *
 * Cached reads keep working as they do on a site, so a test can check that
 * a second read is served from the cache and that a write makes the next
 * read go back to the database.
 *
 * @since 1.0.0
 */
trait ObjectCacheStub {

    /**
     * Cached values, keyed by group and then key.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>
     */
    protected $object_cache = array();

    /**
     * Stub the object cache functions with an in-memory store.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function stub_object_cache(): void {
        $this->object_cache = array();
        $cache              = &$this->object_cache;
        $counter            = 0;

        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_cache_get' )->alias(
            static function ( $key, $group = '' ) use ( &$cache ) {
                return $cache[ $group ][ $key ] ?? false;
            }
        );
        Functions\when( 'wp_cache_set' )->alias(
            static function ( $key, $value, $group = '' ) use ( &$cache ) {
                $cache[ $group ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'wp_cache_delete' )->alias(
            static function ( $key, $group = '' ) use ( &$cache ) {
                unset( $cache[ $group ][ $key ] );
                return true;
            }
        );
        Functions\when( 'wp_cache_set_last_changed' )->alias(
            static function ( $group ) use ( &$cache, &$counter ) {
                ++$counter;
                $cache[ $group ]['last_changed'] = 'changed-' . $counter;
                return $cache[ $group ]['last_changed'];
            }
        );
        Functions\when( 'wp_cache_get_last_changed' )->alias(
            static function ( $group ) use ( &$cache, &$counter ) {
                if ( empty( $cache[ $group ]['last_changed'] ) ) {
                    ++$counter;
                    $cache[ $group ]['last_changed'] = 'changed-' . $counter;
                }
                return $cache[ $group ]['last_changed'];
            }
        );
    }
}
