<?php
/**
 * Tests for what the post SEO abilities do.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Abilities\PostSeo\PostSeoAbilityService;
use StatuteSeo\Abilities\PostSeo\PostSeoFieldMap;
use StatuteSeo\Services\PostAudit;
use StatuteSeo\Services\PostSeoFields;
use StatuteSeo\Tests\Support\PostAccessFixture;
use WP_Query;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * Covers reading, finding, updating and auditing through the post SEO
 * services, with the fields service and the stored audit mocked.
 *
 * @covers \StatuteSeo\Abilities\PostSeo\PostSeoAbilityService
 */
class PostSeoAbilityServiceTest extends TestCase {

    use PostAccessFixture;

    /**
     * Mocked fields service.
     *
     * @var PostSeoFields&MockInterface
     */
    private $fields;

    /**
     * Mocked stored audits.
     *
     * @var PostAudit&MockInterface
     */
    private $audit;

    /**
     * Service under test.
     *
     * @var PostSeoAbilityService
     */
    private PostSeoAbilityService $service;

    /**
     * Set up Brain\Monkey, an editor and the mocked services.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->act_as( 'editor' );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/a-post/' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'rest_sanitize_boolean' )->alias(
            static function ( $value ): bool {
                return in_array( $value, array( true, 1, '1', 'true' ), true );
            }
        );

        $this->fields        = Mockery::mock( PostSeoFields::class );
        $this->audit         = Mockery::mock( PostAudit::class );
        $this->service       = new PostSeoAbilityService( $this->fields, $this->audit, new PostSeoFieldMap() );
        WP_Query::$last_args = array();
    }

    /**
     * Tear down Brain\Monkey, Mockery and the query stub.
     *
     * @return void
     */
    protected function tearDown(): void {
        WP_Query::$handler = null;
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Reading a post answers its fields by name, its score and its failing checks.
     *
     * @return void
     */
    public function test_get(): void {
        $failing = array(
            array(
                'id'      => 'seo_title_length',
                'section' => 'basic_seo',
                'status'  => 'fail',
                'message' => 'Too short.',
            ),
        );
        $this->fields->shouldReceive( 'read' )->with( 13 )->andReturn(
            array(
                '_statute_seo_title'          => 'SEO title',
                '_statute_seo_focus_keywords' => array( 'seo', 'law' ),
                '_statute_seo_robots'         => array( 'noindex' ),
            )
        );
        $this->audit->shouldReceive( 'summary' )->with( 13 )->andReturn(
            array(
                'score'      => 55,
                'audited_at' => 1764460800,
            )
        );
        $this->audit->shouldReceive( 'stored' )->with( 13 )->andReturn( array( 'score' => 55 ) );
        $this->audit->shouldReceive( 'failing_checks' )->with( array( 'score' => 55 ) )->andReturn( $failing );

        $output = $this->service->get( self::fixture_posts()[13] );

        $this->assertSame( 13, $output['post_id'] );
        $this->assertSame( 'publish', $output['post_status'] );
        $this->assertSame( 'https://example.test/a-post/', $output['url'] );
        $this->assertSame( 'SEO title', $output['fields']['title'] );
        $this->assertSame( array( 'seo', 'law' ), $output['fields']['focus_keywords'] );
        $this->assertSame( '', $output['fields']['description'] );
        $this->assertSame( 55, $output['score'] );
        $this->assertSame( $failing, $output['failing_checks'] );
    }

    /**
     * An update saves the fields sent by meta key and answers only those fields, before and after.
     *
     * @return void
     */
    public function test_update(): void {
        $this->fields->shouldReceive( 'read' )->with( 17 )->twice()->andReturn(
            array(
                '_statute_seo_title'            => '',
                '_statute_seo_meta_description' => 'Old description',
            ),
            array(
                '_statute_seo_title'            => 'New title',
                '_statute_seo_meta_description' => 'Old description',
            )
        );
        $this->fields->shouldReceive( 'save' )->once()->with( 17, array( '_statute_seo_title' => 'New title' ) )->andReturn( 66 );

        $output = $this->service->update( 17, array( 'title' => 'New title' ) );

        $this->assertSame(
            array(
                'post_id'  => 17,
                'previous' => array( 'title' => '' ),
                'current'  => array( 'title' => 'New title' ),
                'score'    => 66,
            ),
            $output
        );
    }

    /**
     * An audit runs the audit again and answers every check and the failing ones.
     *
     * @return void
     */
    public function test_audit(): void {
        $stored = array(
            'score'      => 80,
            'audited_at' => 1764460800,
        );
        $this->audit->shouldReceive( 'run' )->once()->with( 13 )->andReturn( $stored );
        $this->audit->shouldReceive( 'checks' )->with( $stored )->andReturn( array() );
        $this->audit->shouldReceive( 'failing_checks' )->with( $stored )->andReturn( array() );

        $output = $this->service->audit( 13 );

        $this->assertSame( 80, $output['score'] );
        $this->assertSame( 1764460800, $output['audited_at'] );
        $this->assertSame( array(), $output['checks'] );
    }

    /**
     * Find takes string input from a query string, pages within 1 to 100 and answers the total.
     *
     * Runs in its own process because the tracked post types class is
     * replaced with an alias mock.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_find_pages_and_counts(): void {
        $this->stub_rows();
        Mockery::mock( 'alias:\StatuteSeo\TrackedPostTypes' )->shouldReceive( 'get' )->andReturn( array( 'post', 'page' ) );
        $posts             = self::fixture_posts();
        WP_Query::$handler = static function () use ( $posts ): array {
            return array(
                'posts'       => array( $posts[13] ),
                'found_posts' => 250,
            );
        };

        $output = $this->service->find(
            array(
                'post_type'           => 'post',
                'score_max'           => '50',
                'missing_description' => 'true',
                'missing_title'       => 'false',
                'noindex'             => '1',
                'page'                => '2',
                'per_page'            => '500',
            )
        );

        $args = WP_Query::$last_args;
        $this->assertSame( array( 'post' ), $args['post_type'] );
        $this->assertSame( 'publish', $args['post_status'] );
        $this->assertSame( 100, $args['posts_per_page'] );
        $this->assertSame( 2, $args['paged'] );
        $this->assertArrayNotHasKey( 'no_found_rows', $args );
        $keys = array_column( array_slice( $args['meta_query'], 1 ), 'key' );
        $this->assertSame( array( '_statute_seo_score', '_statute_seo_robots' ), $keys );
        // The missing description clause (an OR group) is in, the missing title one is not.
        $this->assertCount( 4, $args['meta_query'] );

        $this->assertSame( 250, $output['total'] );
        $this->assertSame( 3, $output['total_pages'] );
        $this->assertSame( 2, $output['page'] );
        $this->assertSame( 100, $output['per_page'] );
        $this->assertSame( array( 13 ), array_column( $output['posts'], 'post_id' ) );
        $this->assertSame( array( 'seo_title_length' ), $output['posts'][0]['failing_checks'] );
        $this->assertTrue( $output['posts'][0]['noindex'] );
    }

    /**
     * Status any lists every status but trash; posts the user may not read are left out.
     *
     * Runs in its own process because the tracked post types class is
     * replaced with an alias mock.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_find_any_status_leaves_out_unreadable_posts(): void {
        $this->act_as( 'author' );
        $this->stub_rows();
        Mockery::mock( 'alias:\StatuteSeo\TrackedPostTypes' )->shouldReceive( 'get' )->andReturn( array( 'post' ) );
        $posts             = self::fixture_posts();
        WP_Query::$handler = static function () use ( $posts ): array {
            return array( $posts[10], $posts[11] );
        };

        $output = $this->service->find( array( 'status' => 'any' ) );

        $this->assertSame( PostSeoAbilityService::STATUSES, WP_Query::$last_args['post_status'] );
        $this->assertSame( array( 10 ), array_column( $output['posts'], 'post_id' ) );
    }

    /**
     * Finding IDs uses the find filters, caps the posts, leaves out unreadable ones and counts every match.
     *
     * Runs in its own process because the tracked post types class is
     * replaced with an alias mock.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_find_ids(): void {
        $this->act_as( 'author' );
        $this->stub_rows();
        Mockery::mock( 'alias:\StatuteSeo\TrackedPostTypes' )->shouldReceive( 'get' )->andReturn( array( 'post' ) );
        WP_Query::$handler = static function (): array {
            return array(
                'posts'       => array( 10, 11 ),
                'found_posts' => 640,
            );
        };

        $found = PostSeoAbilityService::find_ids(
            array(
                'score_max' => 50,
                'orderby'   => 'title',
                'page'      => 3,
            ),
            500
        );

        $args = WP_Query::$last_args;
        $this->assertSame( 500, $args['posts_per_page'] );
        $this->assertSame( 'ids', $args['fields'] );
        $this->assertSame( 'title', $args['orderby'] );
        $this->assertArrayNotHasKey( 'paged', $args );
        $this->assertSame( '_statute_seo_score', $args['meta_query'][0]['key'] );
        $this->assertSame( array( 10 ), $found['post_ids'] );
        $this->assertSame( 640, $found['total'] );
    }

    /**
     * Stub the reads a find result row makes.
     *
     * @return void
     */
    private function stub_rows(): void {
        $this->fields->shouldReceive( 'read' )->andReturn( array( '_statute_seo_robots' => array( 'noindex' ) ) );
        $this->audit->shouldReceive( 'summary' )->andReturn(
            array(
                'score'      => 42,
                'audited_at' => 0,
            )
        );
        $this->audit->shouldReceive( 'stored' )->andReturn( array() );
        $this->audit->shouldReceive( 'failing_checks' )->andReturn(
            array(
                array(
                    'id'      => 'seo_title_length',
                    'section' => 'basic_seo',
                    'status'  => 'fail',
                    'message' => 'Too short.',
                ),
            )
        );
    }
}
