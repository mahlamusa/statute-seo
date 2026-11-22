<?php
/**
 * Tests for PostListFilters.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\PostListFilters;
use StatuteSeo\Services\SeoFilterQuery;
use WP_Query;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * The seo_filter query var on a tracked post type's list appends the shared
 * SeoFilterQuery clause; other lists and unknown keys are left alone.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\PostListFilters
 */
class PostListFiltersTest extends TestCase {

    /**
     * Stub the admin context and the tracked post types.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $GLOBALS['pagenow'] = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The filter reads the list screen globals; the test sets them and removes them afterwards.
        $GLOBALS['typenow'] = 'licensio_article'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The filter reads the list screen globals; the test sets them and removes them afterwards.

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_admin' )->justReturn( true );
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_kses_post' )->returnArg();
        Functions\when( 'get_option' )->justReturn(
            array( 'optimization' => array( 'post_types' => array( 'post', 'licensio_article' ) ) )
        );
        Functions\when( 'post_type_exists' )->justReturn( true );
    }

    /**
     * Reset the request globals and Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $_GET['seo_filter'], $GLOBALS['pagenow'], $GLOBALS['typenow'] );
        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A main list query that starts with the given meta query.
     *
     * @since 1.0.0
     *
     * @param array<int|string, mixed> $meta_query Existing meta query.
     *
     * @return WP_Query&Mockery\MockInterface
     */
    private function query( array $meta_query = array() ) {
        $query = Mockery::mock( WP_Query::class );
        $query->shouldReceive( 'is_main_query' )->andReturn( true );
        $query->shouldReceive( 'get' )->with( 'meta_query' )->andReturn( $meta_query );

        return $query;
    }

    /**
     * Every filter key appends its shared clause to the existing meta query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_appends_the_shared_clause(): void {
        $existing = array( 'key' => 'other' );
        foreach ( SeoFilterQuery::KEYS as $key ) {
            $_GET['seo_filter'] = $key;
            $query              = $this->query( array( $existing ) );
            $query->shouldReceive( 'set' )->once()->with( 'meta_query', array( $existing, SeoFilterQuery::clause( $key ) ) );

            ( new PostListFilters() )->apply_meta_query( $query );
        }
    }

    /**
     * An unknown filter key leaves the query alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_unknown_key(): void {
        $_GET['seo_filter'] = 'bogus';
        $query              = $this->query();
        $query->shouldNotReceive( 'set' );

        ( new PostListFilters() )->apply_meta_query( $query );
    }

    /**
     * Render the filter notice of a list screen.
     *
     * @since 1.0.0
     *
     * @param string        $type   Listed post type.
     * @param string        $plural   Plural label of the post type.
     * @param callable|null $esc_html Stand-in for esc_html(); the text unchanged when null.
     *
     * @return string The notice markup.
     */
    private function notice( string $type, string $plural, ?callable $esc_html = null ): string {
        $GLOBALS['typenow'] = $type; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The filter reads the list screen globals; the test sets them and removes them afterwards.
        $_GET['seo_filter'] = 'missing_meta';
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $name ) use ( $type, $plural ) {
                return $name === $type ? (object) array( 'labels' => (object) array( 'name' => $plural ) ) : null;
            }
        );
        Functions\when( 'remove_query_arg' )->justReturn( 'https://example.test/wp-admin/edit.php' );
        if ( null === $esc_html ) {
            Functions\when( 'esc_html' )->returnArg();
        } else {
            Functions\when( 'esc_html' )->alias( $esc_html );
        }
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'esc_html__' )->returnArg();

        ob_start();
        ( new PostListFilters() )->render_filter_notice();

        return (string) ob_get_clean();
    }

    /**
     * The Knowledge Base list notice names the items Articles, not Posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_notice_names_the_knowledge_base_articles(): void {
        $html = $this->notice( 'licensio_article', 'Articles' );

        $this->assertStringContainsString( 'SEO filter active: Articles missing a meta description.', $html );
        $this->assertStringNotContainsString( 'Posts', $html );
    }

    /**
     * A post type label with markup characters is escaped exactly once.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_notice_escapes_the_label_once(): void {
        $html = $this->notice(
            'licensio_article',
            'Q&A',
            static function ( $text ) {
                return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
            }
        );

        $this->assertStringContainsString( 'SEO filter active: Q&amp;A missing a meta description.', $html );
        $this->assertStringNotContainsString( 'Q&amp;amp;A', $html );
    }

    /**
     * The Posts list notice still names the items Posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_notice_names_the_posts(): void {
        $html = $this->notice( 'post', 'Posts' );

        $this->assertStringContainsString( 'SEO filter active: Posts missing a meta description.', $html );
    }

    /**
     * A list of an untracked post type is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_untracked_type(): void {
        $GLOBALS['typenow'] = 'product'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The filter reads the list screen globals; the test sets them and removes them afterwards.
        $_GET['seo_filter'] = 'missing_meta';
        $query              = $this->query();
        $query->shouldNotReceive( 'set' );

        ( new PostListFilters() )->apply_meta_query( $query );
    }
}
