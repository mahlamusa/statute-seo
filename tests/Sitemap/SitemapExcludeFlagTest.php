<?php
/**
 * Tests for the per-post and per-term exclude from sitemap flag.
 *
 * @package StatuteSeo\Tests\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Sitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Sitemap\SitemapCache;
use StatuteSeo\Sitemap\SitemapGenerator;
use StatuteSeo\Sitemap\SitemapIndex;
use WP_Query;

require_once __DIR__ . '/stubs/WP_Query.php';

/**
 * Checks that the sitemap leaves out posts and terms carrying the exclude flag.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Sitemap\SitemapGenerator
 * @covers \StatuteSeo\Sitemap\SitemapIndex
 * @covers \StatuteSeo\Sitemap\SitemapCache
 */
class SitemapExcludeFlagTest extends TestCase {

    /**
     * Term ID that carries the exclude flag.
     *
     * @var int
     */
    private const FLAGGED_TERM = 7;

    /**
     * Term ID without the flag.
     *
     * @var int
     */
    private const KEPT_TERM = 8;

    /**
     * Stub the WordPress functions the sitemap classes call.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();

        WP_Query::$last_args = array();

        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return 'statute_seo_settings' === $name ? array() : $fallback;
            }
        );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'get_posts' )->justReturn( array() );
        Functions\when( 'get_term_meta' )->alias(
            static function ( $term_id, $key ) {
                if ( SitemapCache::EXCLUDE_META_KEY === $key && self::FLAGGED_TERM === (int) $term_id ) {
                    return '1';
                }
                return '';
            }
        );
        Functions\when( 'get_term_link' )->alias(
            static function ( $term ) {
                return 'https://example.test/category/term-' . $term->term_id . '/';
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
     * Build a term object for the get_terms stub.
     *
     * @since 1.0.0
     *
     * @param int $term_id Term ID.
     *
     * @return object Term-like object.
     */
    private function term( int $term_id ): object {
        return (object) array(
            'term_id'  => $term_id,
            'taxonomy' => 'category',
        );
    }

    /**
     * Assert a meta query carries the exclude flag group.
     *
     * @since 1.0.0
     *
     * @param array<int|string, mixed> $meta_query Meta query passed to WP_Query.
     *
     * @return void
     */
    private function assert_has_exclude_flag_group( array $meta_query ): void {
        $this->assertSame( 'AND', $meta_query['relation'] );
        $this->assertContains( SitemapCache::get_exclude_flag_meta_query(), $meta_query );
    }

    /**
     * The flag group keeps posts without the meta row or with a cleared flag.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_exclude_flag_meta_query_only_drops_set_flags(): void {
        $this->assertSame(
            array(
                'relation' => 'OR',
                array(
                    'key'     => '_statute_seo_exclude_sitemap',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key'     => '_statute_seo_exclude_sitemap',
                    'value'   => '1',
                    'compare' => '!=',
                ),
            ),
            SitemapCache::get_exclude_flag_meta_query()
        );
    }

    /**
     * The post type sitemap query leaves out flagged posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_sitemap_query_excludes_flagged_posts(): void {
        ( new SitemapGenerator() )->generate_post_type_sitemap( 'post', 1 );

        $this->assert_has_exclude_flag_group( WP_Query::$last_args['meta_query'] );
    }

    /**
     * The index count query leaves out flagged posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_index_post_count_query_excludes_flagged_posts(): void {
        $method = new ReflectionMethod( SitemapIndex::class, 'get_post_type_count' );
        $method->setAccessible( true );
        $method->invoke( new SitemapIndex(), 'post' );

        $this->assert_has_exclude_flag_group( WP_Query::$last_args['meta_query'] );
    }

    /**
     * A flagged term is missing from the taxonomy sitemap; others stay.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_taxonomy_sitemap_skips_flagged_term(): void {
        Functions\when( 'get_terms' )->justReturn( array( $this->term( self::FLAGGED_TERM ), $this->term( self::KEPT_TERM ) ) );

        $xml = ( new SitemapGenerator() )->generate_taxonomy_sitemap( 'category', 1 );

        $this->assertStringNotContainsString( 'term-' . self::FLAGGED_TERM . '/', $xml );
        $this->assertStringContainsString( 'term-' . self::KEPT_TERM . '/', $xml );
    }

    /**
     * A flagged term is not counted in the sitemap index.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_index_term_count_skips_flagged_term(): void {
        Functions\when( 'get_terms' )->justReturn( array( self::FLAGGED_TERM, self::KEPT_TERM ) );

        $method = new ReflectionMethod( SitemapIndex::class, 'get_taxonomy_count' );
        $method->setAccessible( true );

        $this->assertSame( 1, $method->invoke( new SitemapIndex(), 'category' ) );
    }
}
