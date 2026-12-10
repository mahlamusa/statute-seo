<?php
/**
 * Tests for the site audit query cache.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;

/**
 * The site audit's post queries are served from the object cache until
 * WordPress reports a post or post meta change.
 *
 * Each test runs in its own process because plugin classes are replaced with
 * alias mocks.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\SiteAuditEngine
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SiteAuditEngineCacheTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Fake database.
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Stub WordPress and the database.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        Functions\when( '__' )->returnArg();
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );

        $this->db        = new CountingWpdb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * The site issue queries run once until a post changes, then return fresh rows.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_site_issue_queries_are_cached_until_a_post_changes(): void {
        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturn( true );
        Functions\when( 'wp_get_environment_type' )->justReturn( 'local' );
        Functions\when( 'get_users' )->justReturn( array() );
        Functions\when( 'get_taxonomies' )->justReturn( array() );
        Functions\when( 'get_the_title' )->justReturn( 'Short post' );
        Functions\when( 'get_edit_post_link' )->justReturn( 'https://example.test/edit' );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/short-post/' );
        Functions\when( 'get_post_field' )->justReturn( 'Only a few words.' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();

        $engine = new SiteAuditEngine();
        $first  = $engine->detect_site_issues( array( 'post' ) );
        $reads  = $this->db->reads;
        $this->assertSame( 7, $reads );
        $this->assertSame( array(), $first['warning'] );

        $this->db->results = array(
            (object) array(
                'ID'           => 3,
                'post_title'   => 'Short post',
                'post_content' => '',
                'title'        => 'Same title',
                'post_ids'     => '3,4',
            ),
        );
        $this->assertSame( $first, $engine->detect_site_issues( array( 'post' ) ) );
        $this->assertSame( $reads, $this->db->reads, 'A second audit must not query the database.' );

        // WordPress bumps this whenever a post or post meta value is saved.
        wp_cache_set_last_changed( 'posts' );

        $fresh = $engine->detect_site_issues( array( 'post' ) );
        $this->assertSame( 2 * $reads, $this->db->reads );
        $this->assertSame(
            array( 'duplicate_titles', 'missing_meta_description' ),
            array_column( $fresh['critical'], 'type' )
        );
        $this->assertSame(
            array( 'missing_focus_keywords', 'thin_content' ),
            array_column( $fresh['warning'], 'type' )
        );
        $this->assertSame( '4 words', $fresh['warning'][1]['posts'][0]['detail'] );
        $this->assertSame( array( 'orphaned_content' ), array_column( $fresh['info'], 'type' ) );
    }

    /**
     * The count of posts to audit is cached until a post changes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_audit_post_count_is_cached_until_a_post_changes(): void {
        Mockery::mock( 'alias:\StatuteSeo\Settings' )->shouldReceive( 'get' )->andReturn( array( 'post' ) );
        Mockery::mock( 'alias:\StatuteSeo\Utils\Logger' )->shouldReceive( 'log' );
        Mockery::mock( 'alias:\StatuteSeo\Jobs\JobDispatcher' )->shouldReceive( 'async_unchecked' );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'get_post_types' )->justReturn( array( 'post' => 'post' ) );

        $engine        = new SiteAuditEngine();
        $this->db->var = 3;

        $this->assertSame( 'Audit started for 3 posts.', $engine->start_audit()['message'] );
        $this->db->var = 8;
        $this->assertSame( 'Audit started for 3 posts.', $engine->start_audit()['message'] );
        $this->assertSame( 1, $this->db->reads, 'A second start must not query the database.' );

        wp_cache_set_last_changed( 'posts' );

        $this->assertSame( 'Audit started for 8 posts.', $engine->start_audit()['message'] );
        $this->assertSame( 2, $this->db->reads );
    }
}
