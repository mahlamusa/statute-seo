<?php
/**
 * Tests for leaving the excluded posts and terms set in the sitemap settings out of the sitemap.
 *
 * @package StatuteSeo\Tests\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Sitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Sitemap\SitemapGenerator;
use StatuteSeo\Sitemap\SitemapIndex;
use WP_Post;
use WP_Query;

require_once __DIR__ . '/stubs/WP_Query.php';

/**
 * Checks that excluded IDs never reach the sitemap and that pages and counts stay exact.
 *
 * Queries run against a simulated site of 11 posts and 11 terms whose IDs
 * are in query order; posts 2, 3 and 9 and terms 1 and 7 are excluded, plus
 * IDs that match nothing.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Sitemap\SitemapGenerator
 * @covers \StatuteSeo\Sitemap\SitemapIndex
 * @covers \StatuteSeo\Utils\ExcludedIds
 */
class SitemapExcludedIdsTest extends TestCase {

    /**
     * Matching post IDs in query order.
     *
     * @var int[]
     */
    private const POSTS = array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11 );

    /**
     * Excluded post IDs; 50 matches no post.
     *
     * @var int[]
     */
    private const EXCLUDED_POSTS = array( 2, 3, 9, 50 );

    /**
     * Matching term IDs in query order.
     *
     * @var int[]
     */
    private const TERMS = array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11 );

    /**
     * Excluded term IDs; 60 matches no term.
     *
     * @var int[]
     */
    private const EXCLUDED_TERMS = array( 1, 7, 60 );

    /**
     * URLs per sitemap page.
     *
     * @var int
     */
    private const PER_PAGE = 3;

    /**
     * Stub the WordPress functions and the simulated site.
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

        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                if ( 'statute_seo_settings' !== $name ) {
                    return $fallback;
                }
                return array(
                    'sitemap' => array(
                        'items_per_page' => self::PER_PAGE,
                        'exclude_posts'  => implode( ',', self::EXCLUDED_POSTS ),
                        'exclude_terms'  => implode( ',', self::EXCLUDED_TERMS ),
                    ),
                );
            }
        );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'get_posts' )->justReturn( array() );
        Functions\when( 'get_term_meta' )->justReturn( '' );
        Functions\when( 'get_permalink' )->alias(
            static function ( $post ) {
                return 'https://example.test/?p=' . $post->ID;
            }
        );
        Functions\when( 'get_term_link' )->alias(
            static function ( $term ) {
                return 'https://example.test/?cat=' . $term->term_id;
            }
        );
        Functions\when( 'get_terms' )->alias( array( $this, 'query_terms' ) );

        WP_Query::$last_args = array();
        WP_Query::$handler   = array( $this, 'query_posts' );
    }

    /**
     * Tear down Brain Monkey and the query handler.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        WP_Query::$handler = null;
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Simulated WP_Query over the site's posts; it fails on SQL exclusion.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $args Query arguments.
     *
     * @return array{posts: array<int, mixed>, found_posts: int} Query result.
     */
    public function query_posts( array $args ): array {
        $this->assertArrayNotHasKey( 'post__not_in', $args );
        $this->assertArrayNotHasKey( 'exclude', $args );

        $ids = self::POSTS;
        if ( isset( $args['post__in'] ) ) {
            $ids = 'post__in' === ( $args['orderby'] ?? '' )
                ? array_values( array_intersect( $args['post__in'], self::POSTS ) )
                : array_values( array_intersect( self::POSTS, $args['post__in'] ) );
        }
        $found = count( $ids );

        $limit = (int) ( $args['posts_per_page'] ?? -1 );
        if ( $limit > 0 ) {
            $ids = array_slice( $ids, (int) ( $args['offset'] ?? 0 ), $limit );
        }

        if ( 'ids' === ( $args['fields'] ?? '' ) ) {
            return array(
                'posts'       => $ids,
                'found_posts' => $found,
            );
        }

        $posts = array();
        foreach ( $ids as $id ) {
            $post                    = new WP_Post();
            $post->ID                = $id;
            $post->post_modified_gmt = '2026-01-01 00:00:00';
            $posts[]                 = $post;
        }
        return array(
            'posts'       => $posts,
            'found_posts' => $found,
        );
    }

    /**
     * Simulated get_terms() over the site's terms; it fails on SQL exclusion.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $args Query arguments.
     *
     * @return array<int, mixed> Term IDs or term objects.
     */
    public function query_terms( array $args ): array {
        $this->assertArrayNotHasKey( 'exclude', $args );

        $ids    = self::TERMS;
        $number = (int) ( $args['number'] ?? 0 );
        if ( $number > 0 ) {
            $ids = array_slice( $ids, (int) ( $args['offset'] ?? 0 ), $number );
        }

        if ( 'ids' === ( $args['fields'] ?? '' ) ) {
            return $ids;
        }

        $terms = array();
        foreach ( $ids as $id ) {
            $terms[] = (object) array(
                'term_id'  => $id,
                'taxonomy' => 'category',
            );
        }
        return $terms;
    }

    /**
     * IDs listed in a sitemap page.
     *
     * @since 1.0.0
     *
     * @param string $xml   Sitemap XML.
     * @param string $param Query parameter carrying the ID in the URL.
     *
     * @return int[] IDs in page order.
     */
    private function ids_in( string $xml, string $param ): array {
        preg_match_all( '#<loc>https://example\.test/\?' . $param . '=(\d+)</loc>#', $xml, $matches );
        return array_map( 'intval', $matches[1] );
    }

    /**
     * Post sitemap pages leave out the excluded posts with no duplicate or gap across pages.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_sitemap_pages_skip_excluded_posts(): void {
        $generator = new SitemapGenerator();

        $pages = array();
        for ( $page = 1; $page <= 4; $page++ ) {
            $pages[ $page ] = $this->ids_in( $generator->generate_post_type_sitemap( 'post', $page ), 'p' );
        }

        $this->assertSame( array( 1, 4, 5 ), $pages[1] );
        $this->assertSame( array( 6, 7, 8 ), $pages[2] );
        $this->assertSame( array( 10, 11 ), $pages[3] );
        $this->assertSame( array(), $pages[4] );
    }

    /**
     * The index post count leaves out only the excluded posts the query matches.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_index_post_count_subtracts_matching_excluded_posts(): void {
        $method = new ReflectionMethod( SitemapIndex::class, 'get_post_type_count' );
        $method->setAccessible( true );

        $count = $method->invoke( new SitemapIndex(), 'post' );

        $this->assertSame( 8, $count );
        $this->assertSame( 3, (int) ceil( $count / self::PER_PAGE ), 'The index lists exactly the pages the generator fills.' );
    }

    /**
     * Taxonomy sitemap pages leave out the excluded terms with no duplicate or gap across pages.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_taxonomy_sitemap_pages_skip_excluded_terms(): void {
        $generator = new SitemapGenerator();

        $pages = array();
        for ( $page = 1; $page <= 4; $page++ ) {
            $pages[ $page ] = $this->ids_in( $generator->generate_taxonomy_sitemap( 'category', $page ), 'cat' );
        }

        $this->assertSame( array( 2, 3, 4 ), $pages[1] );
        $this->assertSame( array( 5, 6, 8 ), $pages[2] );
        $this->assertSame( array( 9, 10, 11 ), $pages[3] );
        $this->assertSame( array(), $pages[4] );
    }

    /**
     * The index term count leaves out the excluded terms.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_index_term_count_skips_excluded_terms(): void {
        $method = new ReflectionMethod( SitemapIndex::class, 'get_taxonomy_count' );
        $method->setAccessible( true );

        $this->assertSame( 9, $method->invoke( new SitemapIndex(), 'category' ) );
    }
}
