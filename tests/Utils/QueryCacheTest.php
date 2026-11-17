<?php
/**
 * Tests for the query cache helper.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use StatuteSeo\Utils\QueryCache;

/**
 * A cached read's key changes when a table it reads is written, and only then.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Utils\QueryCache
 */
class QueryCacheTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Set up Brain\Monkey and the object cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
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
     * The key is stable until the table is invalidated.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_key_changes_only_when_its_table_is_invalidated(): void {
        $key = QueryCache::key( 'read', array( QueryCache::LOGS_404 ), array( 'a' ) );

        $this->assertSame( $key, QueryCache::key( 'read', array( QueryCache::LOGS_404 ), array( 'a' ) ) );

        QueryCache::invalidate( QueryCache::POSTS );
        $this->assertSame( $key, QueryCache::key( 'read', array( QueryCache::LOGS_404 ), array( 'a' ) ) );

        QueryCache::invalidate( QueryCache::LOGS_404 );
        $this->assertNotSame( $key, QueryCache::key( 'read', array( QueryCache::LOGS_404 ), array( 'a' ) ) );
    }

    /**
     * Different arguments and different reads get different keys.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_key_depends_on_name_and_arguments(): void {
        $key = QueryCache::key( 'read', array( QueryCache::POSTS ), array( 'post' ) );

        $this->assertNotSame( $key, QueryCache::key( 'read', array( QueryCache::POSTS ), array( 'page' ) ) );
        $this->assertNotSame( $key, QueryCache::key( 'other', array( QueryCache::POSTS ), array( 'post' ) ) );
    }

    /**
     * A key over several tables changes when any of them is invalidated.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_key_over_several_tables_changes_with_each(): void {
        $tables = array( QueryCache::POSTS, QueryCache::LOGS_404 );
        $key    = QueryCache::key( 'read', $tables, array() );

        QueryCache::invalidate( QueryCache::POSTS );
        $after_posts = QueryCache::key( 'read', $tables, array() );
        $this->assertNotSame( $key, $after_posts );

        QueryCache::invalidate( QueryCache::LOGS_404 );
        $this->assertNotSame( $after_posts, QueryCache::key( 'read', $tables, array() ) );
    }
}
