<?php
/**
 * Tests for the query arguments of the lists of posts with SEO data.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Services\PostSeoQuery;
use StatuteSeo\Services\SeoFilterQuery;
use StatuteSeo\Tests\Support\PostAccessFixture;

/**
 * Covers the filters the find posts ability adds to the posts list query:
 * statuses, the SEO list filters, noindex and a failing audit check.
 *
 * Each test runs in its own process because the tracked post types class
 * is replaced with an alias mock.
 *
 * @covers \StatuteSeo\Services\PostSeoQuery
 */
class PostSeoQueryTest extends TestCase {

    use PostAccessFixture;

    /**
     * Set up Brain\Monkey, an editor and the tracked post types.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->act_as( 'editor' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Mockery::mock( 'alias:\StatuteSeo\TrackedPostTypes' )->shouldReceive( 'get' )->andReturn( array( 'post', 'page' ) );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Without filters the query lists published posts of every tracked type by date, with no meta query.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_defaults(): void {
        $args = PostSeoQuery::args( array() );

        $this->assertSame( array( 'post', 'page' ), $args['post_type'] );
        $this->assertSame( 'publish', $args['post_status'] );
        $this->assertSame( 'date', $args['orderby'] );
        $this->assertSame( 'desc', $args['order'] );
        $this->assertArrayNotHasKey( 'meta_query', $args );
    }

    /**
     * The SEO list filters, noindex and a failing check each add a clause; unknown filter keys are ignored.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_filters_add_meta_clauses(): void {
        $args = PostSeoQuery::args(
            array(
                'statuses'      => array( 'publish', 'draft' ),
                'seo_filters'   => array( 'missing_meta', 'not_a_filter' ),
                'noindex'       => true,
                'failing_check' => 'seo_title_length',
            )
        );

        $this->assertSame( array( 'publish', 'draft' ), $args['post_status'] );
        $meta = $args['meta_query'];
        $this->assertSame( 'AND', $meta['relation'] );
        $this->assertSame( SeoFilterQuery::clause( 'missing_meta' ), $meta[0] );
        $this->assertSame(
            array(
                'key'     => '_statute_seo_robots',
                'value'   => '"noindex"',
                'compare' => 'LIKE',
            ),
            $meta[1]
        );
        $this->assertSame( '_statute_seo_audit_data', $meta[2]['key'] );
        $this->assertSame( 'REGEXP', $meta[2]['compare'] );
        $this->assertCount( 4, $meta );
    }

    /**
     * The failing check pattern matches a check that fails or warns, and nothing else.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_failing_check_pattern(): void {
        $method = new ReflectionMethod( PostSeoQuery::class, 'failing_check_pattern' );
        $method->setAccessible( true );
        $pattern = '/' . str_replace( '/', '\/', $method->invoke( null, 'seo_title_length' ) ) . '/';

        $audit = static function ( string $status, string $label = 'Title is short' ): string {
            return (string) wp_json_encode(
                array(
                    'score'    => 50,
                    'criteria' => array(
                        'basic_seo' => array(
                            array(
                                'id'      => 'seo_title_length',
                                'label'   => $label,
                                'status'  => $status,
                                'message' => $label,
                                'weight'  => 5,
                            ),
                            array(
                                'id'      => 'meta_description_length',
                                'label'   => 'Description',
                                'status'  => 'fail',
                                'message' => 'Description',
                                'weight'  => 5,
                            ),
                        ),
                    ),
                )
            );
        };

        $this->assertSame( 1, preg_match( $pattern, $audit( 'fail' ) ) );
        $this->assertSame( 1, preg_match( $pattern, $audit( 'warning' ) ) );
        $this->assertSame( 1, preg_match( $pattern, $audit( 'fail', 'Say "hi" \\ at C:/path é' ) ) );
        $this->assertSame( 0, preg_match( $pattern, $audit( 'pass' ) ), 'Another failing check must not match.' );
        $this->assertSame( 0, preg_match( $pattern, $audit( 'pass', 'Not "status":"fail" really' ) ) );
        $this->assertSame( '"id":"seotitle","label":', substr( $method->invoke( null, 'SEO title!' ), 0, 24 ) );
    }

    /**
     * Unpublished posts of others are left out in the query for a user who cannot edit them.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_unreadable_unpublished_posts_are_left_out(): void {
        $this->act_as( 'author' );
        Functions\when( 'get_posts' )->alias(
            static function ( array $args ): array {
                return 'publish' === $args['post_status'] ? array( 16 ) : array( 11, 14 );
            }
        );

        $args = PostSeoQuery::args( array( 'statuses' => array( 'publish', 'draft', 'pending' ) ) );

        $this->assertSame( array( 16, 11, 14 ), $args['post__not_in'] );
    }
}
