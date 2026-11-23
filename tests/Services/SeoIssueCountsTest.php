<?php
/**
 * Tests for SeoIssueCounts and the Dashboard counts built on it.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\PostListFilters;
use StatuteSeo\Admin\PostListTableColumns;
use StatuteSeo\Admin\ScoreChipRenderer;
use StatuteSeo\Integrations\LicensioKb\ArticleSeoFilter;
use StatuteSeo\Integrations\LicensioKb\ListUrls;
use StatuteSeo\REST\DashboardController;
use StatuteSeo\Services\ScoreHistoryService;
use StatuteSeo\Services\SeoFilterQuery;
use StatuteSeo\Services\SeoIssueCounts;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use WP_Query;
use WP_REST_Request;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * Each Dashboard count equals the length of the list its fix link opens, in
 * the core posts list and in the KB Articles app.
 *
 * The queries run against a small set of posts held in memory, read the way
 * WP_Query reads them: a post type, a status and a meta query. The set has a
 * focus keyword saved as an empty list (`a:0:{}`) and a draft with every
 * problem, which the Dashboard and the lists must treat the same way.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\SeoIssueCounts
 * @covers \StatuteSeo\REST\DashboardController
 * @covers \StatuteSeo\Services\ScoreHistoryService
 * @covers \StatuteSeo\Services\ScoreSortQuery
 * @covers \StatuteSeo\Admin\PostListTableColumns
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SeoIssueCountsTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Posts in the fake database: type, status and meta.
     *
     * @var array<int, array{type: string, status: string, meta: array<string, string>}>
     */
    private const POSTS = array(
        // Nothing saved: missing keyword, meta description and title; no score yet.
        array(
            'type'   => 'licensio_article',
            'status' => 'publish',
            'meta'   => array(),
        ),
        // Keyword saved as an empty list, low score.
        array(
            'type'   => 'licensio_article',
            'status' => 'publish',
            'meta'   => array(
                '_statute_seo_focus_keywords'   => 'a:0:{}',
                '_statute_seo_meta_description' => 'Desc',
                '_statute_seo_title'            => 'Title',
                '_statute_seo_score'            => '30',
            ),
        ),
        // Empty keyword and meta description.
        array(
            'type'   => 'licensio_article',
            'status' => 'publish',
            'meta'   => array(
                '_statute_seo_focus_keywords'   => '',
                '_statute_seo_meta_description' => '',
                '_statute_seo_title'            => 'Title',
                '_statute_seo_score'            => '80',
            ),
        ),
        // Fully optimised.
        array(
            'type'   => 'licensio_article',
            'status' => 'publish',
            'meta'   => array(
                '_statute_seo_focus_keywords'   => 'a:1:{i:0;s:3:"seo";}',
                '_statute_seo_meta_description' => 'Desc',
                '_statute_seo_title'            => 'Title',
                '_statute_seo_score'            => '90',
            ),
        ),
        // A draft with every problem: counted nowhere.
        array(
            'type'   => 'licensio_article',
            'status' => 'draft',
            'meta'   => array( '_statute_seo_score' => '10' ),
        ),
        // A post with every problem.
        array(
            'type'   => 'post',
            'status' => 'publish',
            'meta'   => array( '_statute_seo_score' => '5' ),
        ),
    );

    /**
     * Expected matches of the published articles above, by filter key.
     *
     * @var array<string, int>
     */
    private const ARTICLE_MATCHES = array(
        'missing_focus_keyword' => 3,
        'missing_meta'          => 2,
        'low_score'             => 1,
        'not_optimised'         => 1,
    );

    /**
     * Stub WordPress, the tracked post types and the fake database.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();

        $GLOBALS['pagenow'] = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The core list filter reads the list screen globals; each test runs in its own process.

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_admin' )->justReturn( true );
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'get_option' )->justReturn(
            array( 'optimization' => array( 'post_types' => array( 'post', 'licensio_article' ) ) )
        );
        Functions\when( 'post_type_exists' )->justReturn( true );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Stands in for the wrapper.
        Functions\when( 'admin_url' )->alias(
            static function ( $path = '' ): string {
                return 'https://example.test/wp-admin/' . $path;
            }
        );
        Functions\when( 'add_query_arg' )->alias(
            static function ( array $args, string $url ): string {
                return $url . '?' . http_build_query( $args );
            }
        );

        WP_Query::$handler = function ( array $args ): array {
            return array(
                'posts'       => array(),
                'found_posts' => $this->match_count( $args ),
            );
        };
    }

    /**
     * Reset the query handler and Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        WP_Query::$handler = null;
        unset( $_GET[ SeoFilterQuery::QUERY_ARG ], $GLOBALS['pagenow'], $GLOBALS['typenow'] );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Each count is of published posts of one type that match the filter clause.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_counts_published_posts_with_the_filter_clause(): void {
        foreach ( SeoFilterQuery::KEYS as $key ) {
            SeoIssueCounts::count( 'licensio_article', $key );

            $this->assertSame( 'licensio_article', WP_Query::$last_args['post_type'], $key );
            $this->assertSame( SeoFilterQuery::STATUS, WP_Query::$last_args['post_status'], $key );
            $this->assertSame( array( SeoFilterQuery::clause( $key ) ), WP_Query::$last_args['meta_query'], $key );
        }
    }

    /**
     * The breakdown covers every filter key and type, and a draft or an empty keyword list is read as the lists read it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_breakdown_counts_every_key_and_type(): void {
        $counts = SeoIssueCounts::by_type( array( 'post', 'licensio_article' ) );

        $this->assertSame( SeoFilterQuery::KEYS, array_keys( $counts ) );
        foreach ( self::ARTICLE_MATCHES as $key => $expected ) {
            $this->assertSame( $expected, $counts[ $key ]['licensio_article'], $key );
            $this->assertSame( 1, $counts[ $key ]['post'], $key );
        }
        $this->assertSame( 5, SeoIssueCounts::published( array( 'post', 'licensio_article' ) ) );
        $this->assertSame( 0, SeoIssueCounts::published( array() ) );
    }

    /**
     * Every Dashboard card count equals the list its fix link opens, in the core list and in the KB Articles app.
     *
     * The card shows the total over the tracked types and, when several
     * types have matches, one fix link per type labelled with that type's
     * count, so each type's count must equal that type's list, and the card
     * must be their sum. The fourth card is the
     * published total less the optimised posts, as the Dashboard works it out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_dashboard_counts_equal_the_fix_link_lists(): void {
        $health = ( new DashboardController() )->get_content_health( new WP_REST_Request() )->get_data();
        $cards  = array(
            'missing_focus_keyword' => $health['noFocusKeyword'],
            'missing_meta'          => $health['missingMeta'],
            'low_score'             => $health['lowScore'],
            'not_optimised'         => $health['total'] - $health['optimized'],
        );

        foreach ( SeoFilterQuery::KEYS as $key ) {
            $sum = 0;
            foreach ( array( 'post', 'licensio_article' ) as $type ) {
                $url  = ListUrls::url( $type, $key );
                $core = $this->match_count( $this->core_list_args( $url ) );

                $this->assertSame( $health['issuesByType'][ $key ][ $type ], $core, "$key core list of $type" );
                $sum += $core;
            }

            $kb = $this->match_count( $this->kb_app_args( ListUrls::url( 'licensio_article', $key ) ) );
            $this->assertSame( self::ARTICLE_MATCHES[ $key ], $kb, "$key KB app" );
            $this->assertSame( $health['issuesByType'][ $key ]['licensio_article'], $kb, "$key KB app" );
            $this->assertSame( $sum, $cards[ $key ], "$key card" );
        }
    }

    /**
     * The score chip, the low-score filter with and without the score sort, the Dashboard card and the Trends chart count the same posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_every_screen_counts_the_same_low_score_posts(): void {
        $types  = array( 'post', 'licensio_article' );
        $health = ( new DashboardController() )->get_content_health( new WP_REST_Request() )->get_data();
        $card   = $health['lowScore'];

        Functions\when( 'current_time' )->justReturn( '2026-11-22' );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'get_option' )->alias(
            static function ( $name ) {
                return ScoreHistoryService::OPTION_KEY === $name ? array() : array( 'optimization' => array( 'post_types' => array( 'post', 'licensio_article' ) ) );
            }
        );
        $GLOBALS['wpdb'] = new CountingWpdb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the average score query; each test runs in its own process.
        $snapshot        = ScoreHistoryService::record_snapshot();
        $trends          = $snapshot['low_score'];

        $filter = 0;
        $sorted = array(
            'filter first' => 0,
            'sort first'   => 0,
        );
        foreach ( $types as $type ) {
            $url                     = ListUrls::url( $type, 'low_score' );
            $filter                 += $this->match_count( $this->core_list_args( $url ) );
            $sorted['filter first'] += $this->match_count( $this->sorted_core_list_args( $url, false ) );
            $sorted['sort first']   += $this->match_count( $this->sorted_core_list_args( $url, true ) );
        }

        $this->assertSame( 2, $card );
        $this->assertSame( $card, $trends, 'Trends chart' );
        $this->assertSame( $health['missingMeta'], $snapshot['missing_meta'], 'Trends chart missing meta' );
        $this->assertSame( $card, $filter, 'Low-score filter' );
        $this->assertSame( $card, $sorted['filter first'], 'Low-score filter sorted by score, filter applied first' );
        $this->assertSame( $card, $sorted['sort first'], 'Low-score filter sorted by score, sort applied first' );
        $this->assertSame( $card, $this->low_score_chips(), 'Score chips' );
    }

    /**
     * Sorting the posts list by score keeps the posts without a score.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_posts_list_score_sort_keeps_unscored_posts(): void {
        $published = SeoIssueCounts::published( array( 'licensio_article' ) );
        $vars      = array(
            'post_type'   => 'licensio_article',
            'post_status' => SeoFilterQuery::STATUS,
            'orderby'     => PostListTableColumns::COL_SCORE,
            'order'       => 'asc',
            'meta_query'  => '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- In-memory query arguments.
        );

        ( new PostListTableColumns() )->handle_sort_by_score( $this->list_query( $vars ) );

        $this->assertArrayNotHasKey( 'meta_key', $vars, 'A top-level meta_key would drop the posts without a score.' );
        $this->assertSame( 4, $published );
        $this->assertSame( $published, $this->match_count( $vars ) );
        $this->assertSame(
            array(
                'statute_seo_score' => 'ASC',
                'ID'                => 'ASC',
            ),
            $vars['orderby']
        );
    }

    /**
     * Number of published posts of the tracked types whose score chip shows a low score.
     *
     * Post IDs are the fixture positions plus one.
     *
     * @since 1.0.0
     *
     * @return int Posts whose chip shows a score under the low score threshold.
     */
    private function low_score_chips(): int {
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) {
                $meta = self::POSTS[ $post_id - 1 ]['meta'];
                if ( '_statute_seo_audit_data' === $key ) {
                    return isset( $meta['_statute_seo_score'] ) ? wp_json_encode( array( 'score' => (int) $meta['_statute_seo_score'] ) ) : '';
                }

                return $meta[ $key ] ?? '';
            }
        );

        $renderer = new ScoreChipRenderer();
        $count    = 0;
        foreach ( self::POSTS as $index => $post ) {
            $score = $renderer->resolve_score( $index + 1, 'post' );
            if ( SeoFilterQuery::STATUS === $post['status'] && null !== $score && $score < SeoFilterQuery::LOW_SCORE ) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * The query the core posts list runs for a fix link URL when sorted by score.
     *
     * Both run on `pre_get_posts` at the same priority, so either may run first.
     *
     * @since 1.0.0
     *
     * @param string $url        Fix link URL.
     * @param bool   $sort_first Whether the score sort runs before the SEO filter.
     *
     * @return array<string, mixed> Query arguments.
     */
    private function sorted_core_list_args( string $url, bool $sort_first ): array {
        $params                            = $this->params( $url );
        $GLOBALS['typenow']                = $params['post_type']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The core list filter reads the list screen globals; each test runs in its own process.
        $_GET[ SeoFilterQuery::QUERY_ARG ] = $params[ SeoFilterQuery::QUERY_ARG ];

        $vars  = array(
            'post_type'   => $params['post_type'],
            'post_status' => $params['post_status'],
            'orderby'     => PostListTableColumns::COL_SCORE,
            'order'       => 'desc',
            'meta_query'  => '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- In-memory query arguments.
        );
        $query = $this->list_query( $vars );
        $steps = array(
            array( new PostListFilters(), 'apply_meta_query' ),
            array( new PostListTableColumns(), 'handle_sort_by_score' ),
        );
        foreach ( $sort_first ? array_reverse( $steps ) : $steps as $step ) {
            $step( $query );
        }

        return $vars;
    }

    /**
     * A main posts list query whose query vars are read from and written to an array.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $vars Query vars, updated by reference.
     *
     * @return WP_Query The query mock.
     */
    private function list_query( array &$vars ): WP_Query {
        $query = Mockery::mock( WP_Query::class );
        $query->shouldReceive( 'is_main_query' )->andReturn( true );
        $query->shouldReceive( 'get' )->andReturnUsing(
            static function ( $name ) use ( &$vars ) {
                return $vars[ $name ] ?? '';
            }
        );
        $query->shouldReceive( 'set' )->andReturnUsing(
            static function ( $name, $value ) use ( &$vars ): void {
                $vars[ $name ] = $value;
            }
        );

        return $query;
    }

    /**
     * The query the core posts list runs for a fix link URL.
     *
     * @since 1.0.0
     *
     * @param string $url Fix link URL.
     *
     * @return array<string, mixed> Query arguments.
     */
    private function core_list_args( string $url ): array {
        $params                            = $this->params( $url );
        $GLOBALS['typenow']                = $params['post_type']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The core list filter reads the list screen globals; each test runs in its own process.
        $_GET[ SeoFilterQuery::QUERY_ARG ] = $params[ SeoFilterQuery::QUERY_ARG ];

        $meta_query = '';
        $query      = Mockery::mock( WP_Query::class );
        $query->shouldReceive( 'is_main_query' )->andReturn( true );
        $query->shouldReceive( 'get' )->with( 'meta_query' )->andReturn( '' );
        $query->shouldReceive( 'set' )->with( 'meta_query', Mockery::any() )->andReturnUsing(
            static function ( $name, $value ) use ( &$meta_query ): void {
                $meta_query = $value;
            }
        );

        ( new PostListFilters() )->apply_meta_query( $query );

        return array(
            'post_type'   => $params['post_type'],
            'post_status' => $params['post_status'],
            'meta_query'  => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- In-memory query arguments.
        );
    }

    /**
     * The query the KB Articles app runs for a fix link URL.
     *
     * KB's redirect turns `post_status` into the app's status and the
     * `seo_filter` query arg into the SEO filter's value, and the app lists
     * that one status.
     *
     * @since 1.0.0
     *
     * @param string $url Fix link URL.
     *
     * @return array<string, mixed> Query arguments.
     */
    private function kb_app_args( string $url ): array {
        $params = $this->params( $url );

        return ( new ArticleSeoFilter() )->narrow(
            array(
                'post_type'   => 'licensio_article',
                'post_status' => array( $params['post_status'] ),
            ),
            array( ArticleSeoFilter::KEY => $params[ SeoFilterQuery::QUERY_ARG ] )
        );
    }

    /**
     * Query arguments of a URL.
     *
     * @since 1.0.0
     *
     * @param string $url URL.
     *
     * @return array<string, string> Arguments by name.
     */
    private function params( string $url ): array {
        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $params );

        return $params;
    }

    /**
     * Number of posts in the fake database that a query matches.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $args Query arguments: post type, status and meta query.
     *
     * @return int Matching posts.
     */
    private function match_count( array $args ): int {
        $count = 0;
        foreach ( self::POSTS as $post ) {
            if ( in_array( $post['type'], (array) $args['post_type'], true )
                && in_array( $post['status'], (array) $args['post_status'], true )
                && $this->meta_matches( $post['meta'], (array) ( $args['meta_query'] ?? array() ) ) ) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Whether post meta matches a meta query or clause, read as WP_Meta_Query reads it.
     *
     * @since 1.0.0
     *
     * @param array<string, string>    $meta  Post meta.
     * @param array<int|string, mixed> $query Meta query, nested group or single clause.
     *
     * @return bool True when the meta matches.
     */
    private function meta_matches( array $meta, array $query ): bool {
        if ( isset( $query['key'] ) ) {
            $exists = array_key_exists( $query['key'], $meta );
            switch ( $query['compare'] ?? '=' ) {
                case 'NOT EXISTS':
                    return ! $exists;
                case 'EXISTS':
                    return $exists;
                case '<':
                    return $exists && (float) $meta[ $query['key'] ] < (float) $query['value'];
                default:
                    return $exists && (string) $query['value'] === $meta[ $query['key'] ];
            }
        }

        $or      = 'OR' === ( $query['relation'] ?? 'AND' );
        $clauses = array_filter(
            $query,
            static function ( $clause, $name ): bool {
                return 'relation' !== $name && is_array( $clause );
            },
            ARRAY_FILTER_USE_BOTH
        );

        foreach ( $clauses as $clause ) {
            if ( $this->meta_matches( $meta, $clause ) === $or ) {
                return $or;
            }
        }

        return ! $or;
    }
}
