<?php
/**
 * Tests for the counts in site audit issue titles.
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
 * An issue that affects one item reads in the singular, and one that affects several in the plural.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\SiteAuditEngine::detect_site_issues
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SiteAuditEnginePluralTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Database stand-in.
     *
     * @since 1.0.0
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Set up Brain\Monkey, a database stand-in and a plural-aware _n().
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
        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturn( true );
        Functions\when( 'wp_get_environment_type' )->justReturn( 'local' );
        Functions\when( 'get_users' )->justReturn( array() );
        Functions\when( 'get_taxonomies' )->justReturn( array() );
        Functions\when( 'get_the_title' )->justReturn( 'One post' );
        Functions\when( 'get_edit_post_link' )->justReturn( 'https://example.test/edit' );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/one-post/' );
        Functions\when( 'get_post_field' )->justReturn( 'Only one word here.' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();

        $this->db          = new CountingWpdb();
        $this->db->results = array(
            (object) array(
                'ID'           => 3,
                'post_title'   => 'One post',
                'post_content' => '',
                'title'        => 'Same title',
                'post_ids'     => '3,4',
            ),
        );
        $GLOBALS['wpdb']   = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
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
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * One affected post reads "1 post", two read "2 posts".
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_issue_titles_use_singular_for_one_item(): void {
        $issues = ( new SiteAuditEngine() )->detect_site_issues( array( 'post' ) );
        $titles = array_column( array_merge( $issues['critical'], $issues['warning'], $issues['info'] ), 'title', 'type' );

        $this->assertSame( '2 posts share duplicate SEO titles', $titles['duplicate_titles'] );
        $this->assertSame( '1 post missing meta description', $titles['missing_meta_description'] );
        $this->assertSame( '1 post missing focus keywords', $titles['missing_focus_keywords'] );
        $this->assertSame( '1 post with thin content (under 300 words)', $titles['thin_content'] );
        $this->assertSame( '1 post with no internal links pointing to it', $titles['orphaned_content'] );
    }
}
