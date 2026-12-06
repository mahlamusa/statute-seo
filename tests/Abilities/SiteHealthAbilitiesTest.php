<?php
/**
 * Tests for the site health and audit abilities.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityRegistrar;
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\Definitions\JobAbilities;
use StatuteSeo\Abilities\Definitions\SiteHealthAbilities;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Audit\SiteAuditEngine;
use WP_Error;
use WP_Post;
use WP_Query;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * Covers the seven site health abilities: module gates, annotations and
 * schemas, permissions matching the REST routes, the site audit and bulk
 * audit jobs through `get-job-status`, and the agent log.
 *
 * @covers \StatuteSeo\Abilities\Definitions\SiteHealthAbilities
 * @covers \StatuteSeo\Services\BulkAuditService
 */
class SiteHealthAbilitiesTest extends AbilitiesTestCase {

    /**
     * Started time of the audit run in the fixtures.
     *
     * @var string
     */
    private const STARTED = '2026-11-30T10:00:00+00:00';

    /**
     * Job registry.
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Posts by ID.
     *
     * @var array<int, WP_Post>
     */
    private array $posts = array();

    /**
     * Posts the current user may edit.
     *
     * @var int[]
     */
    private array $editable = array();

    /**
     * Actions queued, as hook and first argument.
     *
     * @var array<int, array{0: string, 1: mixed}>
     */
    private array $queued = array();

    /**
     * Stub the WordPress functions the abilities reach.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->jobs     = new JobRegistry();
        $this->posts    = array();
        $this->editable = array();
        $this->queued   = array();
        $this->enable_modules( array( 'ai-agent-access', 'seo-analysis', 'link-counter' ) );

        Functions\when( 'current_user_can' )->alias(
            function ( $cap, $object_id = null ): bool {
                if ( 'edit_post' === $cap ) {
                    return in_array( (int) $object_id, $this->editable, true );
                }
                return in_array( $cap, $this->caps, true );
            }
        );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return $this->posts[ (int) $id ] ?? null;
            }
        );
        Functions\when( 'get_post_type' )->alias(
            function ( $id ) {
                return isset( $this->posts[ (int) $id ] ) ? $this->posts[ (int) $id ]->post_type : false;
            }
        );
        Functions\when( 'absint' )->alias(
            static function ( $value ): int {
                return abs( (int) $value );
            }
        );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page' ), true );
            }
        );
        Functions\when( '_prime_post_caches' )->justReturn( null );
        Functions\when( 'update_meta_cache' )->justReturn( array() );
        Functions\when( 'as_enqueue_async_action' )->alias(
            function ( $hook, $args ) {
                $this->queued[] = array( $hook, $args[0] );
                return 1;
            }
        );
        Functions\when( 'wp_register_ability' )->justReturn( null );
    }

    /**
     * Reset the query stub.
     *
     * @return void
     */
    protected function tearDown(): void {
        WP_Query::$handler   = null;
        WP_Query::$last_args = array();
        parent::tearDown();
    }

    /**
     * Add a post.
     *
     * @param int    $id   Post ID.
     * @param string $type Post type.
     *
     * @return WP_Post Post.
     */
    private function post( int $id, string $type = 'post' ): WP_Post {
        $post               = new WP_Post();
        $post->ID           = $id;
        $post->post_type    = $type;
        $post->post_status  = 'publish';
        $post->post_content = '';
        $this->posts[ $id ] = $post;

        return $post;
    }

    /**
     * The definitions the registrar registers, by name.
     *
     * @return array<string, AbilityDefinition> Definitions.
     */
    private function registered(): array {
        $definitions = array();
        foreach ( $this->registrar()->definitions() as $definition ) {
            $definitions[ $definition->name() ] = $definition;
        }

        return $definitions;
    }

    /**
     * Registrar over this provider and the job status provider.
     *
     * @return AbilityRegistrar Registrar.
     */
    private function registrar(): AbilityRegistrar {
        return new AbilityRegistrar( array( new SiteHealthAbilities(), new JobAbilities() ), $this->runner(), $this->jobs );
    }

    /**
     * Runner every ability goes through.
     *
     * @return AbilityRunner Runner.
     */
    private function runner(): AbilityRunner {
        return new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( null ) ) ), new AbilityLogRepository(), new JobRegistry() );
    }

    /**
     * Run an ability as WordPress would after the permission check.
     *
     * @param string               $name  Ability name without the namespace.
     * @param array<string, mixed> $input Input.
     *
     * @return mixed Output or error.
     */
    private function call( string $name, array $input = array() ) {
        return $this->runner()->run( $this->registered()[ 'statute-seo/' . $name ], $input );
    }

    /**
     * Whether the current user may run an ability.
     *
     * @param string               $name  Ability name without the namespace.
     * @param array<string, mixed> $input Input.
     *
     * @return bool|WP_Error Permission.
     */
    private function permit( string $name, array $input = array() ) {
        return $this->runner()->permit( $this->registered()[ 'statute-seo/' . $name ], $input );
    }

    /**
     * Store a completed audit run.
     *
     * @return void
     */
    private function completed_audit(): void {
        $this->options[ SiteAuditEngine::STATUS_OPTION ]  = array(
            'state'      => 'complete',
            'total'      => 3,
            'completed'  => 3,
            'started_at' => self::STARTED,
        );
        $this->options[ SiteAuditEngine::RESULTS_OPTION ] = array(
            'health_score'   => 72,
            'avg_post_score' => 65,
            'total_posts'    => 3,
            'distribution'   => array(
                'good' => 1,
                'ok'   => 1,
                'poor' => 1,
            ),
            'issues'         => array(
                'critical' => array(
                    array(
                        'type'    => 'missing_meta_description',
                        'title'   => '2 posts missing meta description',
                        'message' => 'Posts without meta descriptions may show poor snippets.',
                        'posts'   => array(
                            array(
                                'id'    => 4,
                                'title' => 'Four',
                                'edit'  => null,
                            ),
                            array(
                                'id'    => 5,
                                'title' => 'Five',
                            ),
                        ),
                    ),
                ),
                'warning'  => array(),
                'info'     => array(),
            ),
            'completed_at'   => '2026-11-30T10:01:00+00:00',
            'started_at'     => self::STARTED,
        );
    }

    /**
     * Every ability is registered with its module on, and the gated ones go with their module.
     *
     * @return void
     */
    public function test_module_gates(): void {
        $all = array( 'start-site-audit', 'get-site-audit', 'start-bulk-audit', 'list-broken-links', 'recheck-broken-links', 'get-post-links', 'get-schema-preview' );
        foreach ( $all as $name ) {
            $this->assertArrayHasKey( 'statute-seo/' . $name, $this->registered() );
        }

        $this->enable_modules( array( 'ai-agent-access' ) );
        $names = array_keys( $this->registered() );
        $this->assertNotContains( 'statute-seo/start-site-audit', $names );
        $this->assertNotContains( 'statute-seo/get-site-audit', $names );
        $this->assertNotContains( 'statute-seo/get-post-links', $names );
        $this->assertContains( 'statute-seo/start-bulk-audit', $names );
        $this->assertContains( 'statute-seo/list-broken-links', $names );
        $this->assertContains( 'statute-seo/recheck-broken-links', $names );
        $this->assertContains( 'statute-seo/get-schema-preview', $names );
    }

    /**
     * Reads are read-only, writes are not destructive, and inputs refuse unknown keys and too many items.
     *
     * @return void
     */
    public function test_annotations_and_input_limits(): void {
        $registered = $this->registered();
        foreach ( array( 'get-site-audit', 'list-broken-links', 'get-post-links', 'get-schema-preview' ) as $name ) {
            $this->assertSame( AbilityDefinition::READ, $registered[ 'statute-seo/' . $name ]->annotations(), $name );
        }
        foreach ( array( 'start-site-audit', 'start-bulk-audit', 'recheck-broken-links' ) as $name ) {
            $this->assertSame( AbilityDefinition::WRITE, $registered[ 'statute-seo/' . $name ]->annotations(), $name );
        }
        foreach ( $registered as $definition ) {
            $this->assertFalse( $definition->input_schema()['additionalProperties'] );
        }

        $this->assertSame( 500, $registered['statute-seo/start-bulk-audit']->input_schema()['properties']['post_ids']['maxItems'] );
        $this->assertSame( 2, $registered['statute-seo/recheck-broken-links']->input_schema()['properties']['link_ids']['maxItems'] );
        $this->assertSame( array( 'post_id' ), $registered['statute-seo/get-schema-preview']->input_schema()['required'] );
        $this->assertSame( 100, $registered['statute-seo/get-site-audit']->input_schema()['properties']['per_page']['maximum'] );
    }

    /**
     * The site audit abilities need the Site Auditor capability or manage_options, like the REST routes.
     *
     * @return void
     */
    public function test_site_audit_permission(): void {
        $this->assertFalse( $this->permit( 'start-site-audit' ) );
        $this->assertFalse( $this->permit( 'get-site-audit' ) );

        $this->caps = array( 'read', 'statute_seo_site_auditor' );
        $this->assertTrue( $this->permit( 'start-site-audit' ) );
        $this->assertTrue( $this->permit( 'get-site-audit' ) );

        $this->caps = array( 'read', 'manage_options' );
        $this->assertTrue( $this->permit( 'start-site-audit' ) );
    }

    /**
     * Listing broken links also allows the settings capability, like the dashboard route.
     *
     * @return void
     */
    public function test_broken_links_permission(): void {
        $this->assertFalse( $this->permit( 'list-broken-links' ) );
        $this->caps = array( 'read', 'statute_seo_settings' );
        $this->assertTrue( $this->permit( 'list-broken-links' ) );
    }

    /**
     * Post links need the optimizer capability and read access to the post, like the REST route.
     *
     * @return void
     */
    public function test_post_links_permission(): void {
        $this->post( 7 )->post_status = 'draft';
        Functions\when( 'is_post_type_viewable' )->justReturn( true );

        $this->caps = array( 'read', 'statute_seo_optimizer' );
        $this->assertFalse( $this->permit( 'get-post-links', array( 'post_id' => 7 ) ) );

        $this->editable = array( 7 );
        $this->assertTrue( $this->permit( 'get-post-links', array( 'post_id' => 7 ) ) );

        $this->caps = array( 'read' );
        $this->assertFalse( $this->permit( 'get-post-links', array( 'post_id' => 7 ) ) );
    }

    /**
     * The schema preview needs edit_post on the post, given as a string over GET too.
     *
     * @return void
     */
    public function test_schema_preview_permission(): void {
        $this->assertFalse( $this->permit( 'get-schema-preview', array( 'post_id' => '9' ) ) );
        $this->editable = array( 9 );
        $this->assertTrue( $this->permit( 'get-schema-preview', array( 'post_id' => '9' ) ) );
    }

    /**
     * A post that does not exist is refused by the guard and not logged.
     *
     * @return void
     */
    public function test_missing_post_is_not_found(): void {
        $error = $this->call( 'get-post-links', array( 'post_id' => 404 ) );

        $this->assertInstanceOf( WP_Error::class, $error );
        $this->assertSame( 'not_found', $error->get_error_code() );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Starting while an audit runs returns a job for that run, starts nothing and logs one row.
     *
     * @return void
     */
    public function test_start_site_audit_follows_the_running_audit(): void {
        $this->options[ SiteAuditEngine::STATUS_OPTION ] = array(
            'state'      => 'running',
            'total'      => 10,
            'completed'  => 4,
            'started_at' => self::STARTED,
        );

        $output = $this->call( 'start-site-audit' );

        $this->assertTrue( $output['already_running'] );
        $this->assertSame( self::STARTED, $output['started_at'] );
        $this->assertSame( self::STARTED, $this->jobs->find( $output['job_id'] )['ref'] );
        $this->assertSame( 'running', $this->options[ SiteAuditEngine::STATUS_OPTION ]['state'] );
        $this->assertCount( 1, $this->db->rows );
        $this->assertSame( 'statute-seo/start-site-audit', $this->db->rows[1]['ability'] );
        $this->assertSame( 'job', $this->db->rows[1]['object_type'] );
        $this->assertSame( $output['job_id'], $this->db->rows[1]['job_id'] );
    }

    /**
     * Starting an audit on a site with no published posts is refused by a guard with the reason: no job, no log row.
     *
     * @return void
     */
    public function test_start_site_audit_with_no_posts_is_invalid_input(): void {
        Functions\when( 'get_post_types' )->justReturn( array( 'post' => 'post' ) );
        Functions\when( 'wp_cache_get_last_changed' )->justReturn( '1' );
        Functions\when( 'wp_cache_get' )->justReturn( 0 );

        $error = $this->call( 'start-site-audit' );

        $this->assertInstanceOf( WP_Error::class, $error );
        $this->assertSame( 'invalid_input', $error->get_error_code() );
        $this->assertSame( 'there are no published posts to audit', $error->get_error_data()['reason'] );
        $this->assertSame( 'idle', ( new SiteAuditEngine() )->get_status()['state'] );
        $this->assertSame( array(), $this->db->rows );
        $this->assertSame( array(), preg_grep( '/^' . JobRegistry::OPTION_PREFIX . '/', array_keys( $this->options ) ) );
    }

    /**
     * The no-posts guard lets a running audit through, so the call follows it.
     *
     * @return void
     */
    public function test_start_site_audit_guard_passes_while_an_audit_runs(): void {
        Functions\when( 'get_post_types' )->justReturn( array( 'post' => 'post' ) );
        Functions\when( 'wp_cache_get_last_changed' )->justReturn( '1' );
        Functions\when( 'wp_cache_get' )->justReturn( 0 );
        $this->options[ SiteAuditEngine::STATUS_OPTION ] = array(
            'state'      => 'running',
            'total'      => 3,
            'completed'  => 1,
            'started_at' => self::STARTED,
        );

        $output = $this->call( 'start-site-audit' );

        $this->assertTrue( $output['already_running'] );
        $this->assertCount( 1, $this->db->rows );
    }

    /**
     * The audit job reports progress while running and ends with the get-site-audit report.
     *
     * @return void
     */
    public function test_site_audit_job_ends_with_the_report(): void {
        $this->options[ SiteAuditEngine::STATUS_OPTION ] = array(
            'state'      => 'running',
            'total'      => 3,
            'completed'  => 1,
            'started_at' => self::STARTED,
        );
        $this->registrar()->register();
        $job_id = $this->jobs->create( 'site_audit', self::STARTED, $this->user_id );
        $this->jobs->remember_input( $job_id, array() );
        $this->caps = array( 'read', 'statute_seo_site_auditor' );

        $running = $this->jobs->status( $job_id );
        $this->assertSame( 'running', $running['status'] );
        $this->assertSame(
            array(
                'done'  => 1,
                'total' => 3,
            ),
            $running['progress']
        );

        $this->completed_audit();
        $complete = $this->jobs->status( $job_id );

        $this->assertSame( 'complete', $complete['status'] );
        $this->assertSame( $this->call( 'get-site-audit' ), $complete['result'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * The report pages the affected items of each issue and filters by severity.
     *
     * @return void
     */
    public function test_get_site_audit_pages_items(): void {
        $this->completed_audit();

        $report = $this->call(
            'get-site-audit',
            array(
                'page'     => '2',
                'per_page' => '1',
            )
        );

        $this->assertSame( 72, $report['health_score'] );
        $this->assertSame(
            array(
                'critical' => 1,
                'warning'  => 0,
                'info'     => 0,
            ),
            $report['counts']
        );
        $this->assertSame( 2, $report['issues'][0]['total_items'] );
        $this->assertSame(
            array(
                array(
                    'id'     => 5,
                    'title'  => 'Five',
                    'detail' => '',
                ),
            ),
            $report['issues'][0]['items']
        );
        $this->assertSame( array(), $this->call( 'get-site-audit', array( 'severity' => 'info' ) )['issues'] );
    }

    /**
     * Bulk audit queues the editable tracked posts, lists the rest in skipped and logs a partial run.
     *
     * @return void
     */
    public function test_start_bulk_audit(): void {
        $this->post( 1 );
        $this->post( 2 );
        $this->post( 3, 'attachment' );
        $this->editable = array( 1, 3 );

        $this->assertTrue( $this->permit( 'start-bulk-audit', array( 'post_ids' => array( 2, 1 ) ) ) );
        $this->assertFalse( $this->permit( 'start-bulk-audit', array( 'post_ids' => array( 2, 99 ) ) ) );

        $output = $this->call( 'start-bulk-audit', array( 'post_ids' => array( 1, 2, 3, 99, 1 ) ) );

        $this->assertSame( array( 1 ), $output['queued'] );
        // One background job queues the audits, so the ability returns at once.
        $this->assertSame( array( array( 'statute_seo_bulk_audit_fan_out', array( 1 ) ) ), $this->queued );
        $this->assertSame(
            array(
                array(
                    'post_id' => 2,
                    'reason'  => 'not_editable',
                ),
                array(
                    'post_id' => 3,
                    'reason'  => 'not_tracked',
                ),
                array(
                    'post_id' => 99,
                    'reason'  => 'not_editable',
                ),
            ),
            $output['skipped']
        );
        $this->assertSame( 'partial', $this->db->rows[1]['result'] );
        $this->assertSame( 'post', $this->db->rows[1]['object_type'] );
        $this->assertSame( $output['job_id'], $this->db->rows[1]['job_id'] );
    }

    /**
     * A filter audits the first 500 posts find posts finds that the user may edit, and says how many matched.
     *
     * @return void
     */
    public function test_start_bulk_audit_by_filter(): void {
        $this->stub_find_posts();
        $this->post( 1 );
        $this->post( 2 );
        $this->editable    = array( 1 );
        WP_Query::$handler = static function (): array {
            return array(
                'posts'       => array( 1, 2 ),
                'found_posts' => 750,
            );
        };

        $this->assertFalse( $this->permit( 'start-bulk-audit', array( 'filter' => array( 'score_max' => 50 ) ) ) );
        $this->caps[] = 'statute_seo_optimizer';
        $this->assertTrue( $this->permit( 'start-bulk-audit', array( 'filter' => array( 'score_max' => 50 ) ) ) );

        $output = $this->call(
            'start-bulk-audit',
            array(
                'filter' => array(
                    'post_type' => 'post',
                    'score_max' => 50,
                ),
            )
        );

        $this->assertSame( SiteHealthAbilities::MAX_BULK_POSTS, WP_Query::$last_args['posts_per_page'] );
        $this->assertSame( 'ids', WP_Query::$last_args['fields'] );
        $this->assertSame( array( 'post' ), WP_Query::$last_args['post_type'] );
        $this->assertSame( array( 1 ), $output['queued'] );
        $this->assertSame(
            array(
                array(
                    'post_id' => 2,
                    'reason'  => 'not_editable',
                ),
            ),
            $output['skipped']
        );
        $this->assertSame( 750, $output['matched'] );
        $this->assertTrue( $output['capped'] );
        $this->assertSame( array( array( 'statute_seo_bulk_audit_fan_out', array( 1 ) ) ), $this->queued );
    }

    /**
     * A filter that finds 500 posts or fewer is not capped.
     *
     * @return void
     */
    public function test_start_bulk_audit_by_filter_under_the_cap(): void {
        $this->stub_find_posts();
        $this->caps[]      = 'statute_seo_optimizer';
        $this->editable    = array( 1 );
        WP_Query::$handler = static function (): array {
            return array( 1 );
        };
        $this->post( 1 );

        $output = $this->call( 'start-bulk-audit', array( 'filter' => array() ) );

        $this->assertSame( array( 1 ), $output['queued'] );
        $this->assertSame( 1, $output['matched'] );
        $this->assertFalse( $output['capped'] );
    }

    /**
     * The input must name the posts once, by IDs or by a filter on a tracked post type.
     *
     * @return void
     */
    public function test_start_bulk_audit_needs_one_post_selection(): void {
        $this->stub_find_posts();
        $this->caps[]   = 'statute_seo_optimizer';
        $this->editable = array( 1 );
        $this->post( 1 );

        $inputs = array(
            'give post_ids or filter to name the posts to audit' => array(),
            'give either post_ids or filter, not both' => array(
                'post_ids' => array( 1 ),
                'filter'   => array(),
            ),
            'post_type is not a post type Statute SEO tracks' => array( 'filter' => array( 'post_type' => 'attachment' ) ),
        );
        foreach ( $inputs as $reason => $input ) {
            $result = $this->call( 'start-bulk-audit', $input );
            $this->assertInstanceOf( WP_Error::class, $result );
            $this->assertSame( 'invalid_input', $result->get_error_code() );
            $this->assertStringStartsWith( $reason, $result->get_error_data()['reason'] );
        }
        $this->assertSame( array(), $this->queued );
    }

    /**
     * Stub what the find posts query reaches.
     *
     * @return void
     */
    private function stub_find_posts(): void {
        $this->caps[] = 'read_post';
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'get_post_type_object' )->justReturn( null );
        Functions\when( 'is_post_type_viewable' )->justReturn( true );
    }

    /**
     * The bulk audit job completes once every post has a fresh audit, with each new score.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_audit_job_status(): void {
        $this->post( 1 );
        $this->post( 2 );
        $this->editable = array( 1, 2 );
        $this->registrar()->register();
        $output    = $this->call( 'start-bulk-audit', array( 'post_ids' => array( 1, 2 ) ) );
        $queued_at = json_decode( $this->jobs->find( $output['job_id'] )['ref'], true )['queued_at'];

        $audits = array(
            1 => array(
                'score'     => 80,
                'stored_at' => $queued_at,
            ),
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id ) use ( &$audits ) {
                return isset( $audits[ $id ] ) ? wp_json_encode( $audits[ $id ] ) : '';
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'as_has_scheduled_action' )->justReturn( true );

        $running = $this->jobs->status( $output['job_id'] );
        $this->assertSame( 'running', $running['status'] );
        $this->assertSame(
            array(
                'done'  => 1,
                'total' => 2,
            ),
            $running['progress']
        );

        $audits[2] = array(
            'score'     => 40,
            'stored_at' => $queued_at + 5,
        );
        $complete  = $this->jobs->status( $output['job_id'] );

        $this->assertSame( 'complete', $complete['status'] );
        $this->assertSame(
            array(
                'posts' => array(
                    array(
                        'post_id' => 1,
                        'score'   => 80,
                    ),
                    array(
                        'post_id' => 2,
                        'score'   => 40,
                    ),
                ),
            ),
            $complete['result']
        );

        // Edit access to post 2 is revoked; post 1 still lets the reader follow the job.
        $this->editable = array( 1 );
        $revoked        = $this->jobs->status( $output['job_id'] );

        $this->assertSame( 'complete', $revoked['status'] );
        $this->assertSame( $complete['progress'], $revoked['progress'] );
        $this->assertSame(
            array(
                'posts' => array(
                    array(
                        'post_id' => 1,
                        'score'   => 80,
                    ),
                    array(
                        'post_id' => 2,
                        'score'   => null,
                        'reason'  => 'no_access',
                    ),
                ),
            ),
            $revoked['result'],
            'An audited post the reader can no longer edit reads no_access, not its score.'
        );
    }

    /**
     * An audit stored earlier in the same second the bulk audit was queued is not taken as its fresh audit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_audit_ignores_an_earlier_audit_from_the_same_second(): void {
        $this->post( 1 );
        $this->editable = array( 1 );
        $this->registrar()->register();
        $output    = $this->call( 'start-bulk-audit', array( 'post_ids' => array( 1 ) ) );
        $job       = $this->jobs->find( $output['job_id'] );
        $queued_at = json_decode( $job['ref'], true )['queued_at'];

        $audit = array(
            'score'      => 55,
            'audited_at' => $job['created_at'],
            'stored_at'  => $queued_at - 0.001,
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'get_post_meta' )->alias(
            static function () use ( &$audit ) {
                return wp_json_encode( $audit );
            }
        );
        Functions\when( 'as_has_scheduled_action' )->justReturn( true );

        $status = $this->jobs->status( $output['job_id'] );

        $this->assertSame( 'queued', $status['status'] );
        $this->assertNull( $status['result'] );

        $audit['stored_at'] = $queued_at + 0.001;
        $complete           = $this->jobs->status( $output['job_id'] );

        $this->assertSame( 'complete', $complete['status'] );
        $this->assertSame( 55, $complete['result']['posts'][0]['score'] );
    }

    /**
     * While the background job that queues the audits waits, the bulk audit job is queued, not complete.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_audit_job_waits_for_the_fan_out(): void {
        $this->post( 1 );
        $this->editable = array( 1 );
        $this->registrar()->register();
        $output = $this->call( 'start-bulk-audit', array( 'post_ids' => array( 1 ) ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'as_has_scheduled_action' )->alias(
            static function ( $hook ): bool {
                return 'statute_seo_bulk_audit_fan_out' === $hook;
            }
        );

        $status = $this->jobs->status( $output['job_id'] );

        $this->assertSame( 'queued', $status['status'] );
        $this->assertSame(
            array(
                'done'  => 0,
                'total' => 1,
            ),
            $status['progress']
        );
        $this->assertNull( $status['result'] );
    }

    /**
     * When the audit queue is empty, posts whose audit never ran count as done, so the job ends.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_audit_job_ends_when_the_queue_is_empty(): void {
        $this->post( 1 );
        $this->editable = array( 1 );
        $this->registrar()->register();
        $output = $this->call( 'start-bulk-audit', array( 'post_ids' => array( 1 ) ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );

        $status = $this->jobs->status( $output['job_id'] );

        $this->assertSame( 'complete', $status['status'] );
        $this->assertSame(
            array(
                'post_id' => 1,
                'score'   => null,
                'reason'  => 'not_audited',
            ),
            $status['result']['posts'][0]
        );
    }

    /**
     * A post neither audited nor editable by the reader any more reads no_access, so the answer does not tell whether it was audited.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_audit_post_not_audited_and_not_editable_reads_no_access(): void {
        $this->post( 1 );
        $this->post( 2 );
        $this->editable = array( 1, 2 );
        $this->registrar()->register();
        $output = $this->call( 'start-bulk-audit', array( 'post_ids' => array( 1, 2 ) ) );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );

        // Post 1 still lets the reader follow the job; post 2 was neither audited nor stays editable.
        $this->editable = array( 1 );
        $status         = $this->jobs->status( $output['job_id'] );

        $this->assertSame( 'complete', $status['status'] );
        $this->assertSame( 'not_audited', $status['result']['posts'][0]['reason'] );
        $this->assertSame(
            array(
                'post_id' => 2,
                'score'   => null,
                'reason'  => 'no_access',
            ),
            $status['result']['posts'][1]
        );
    }

    /**
     * Reads are not logged.
     *
     * @return void
     */
    public function test_reads_log_nothing(): void {
        $this->completed_audit();
        $this->call( 'get-site-audit' );

        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Point the database at broken links: link N belongs to post N * 10 for links below 100.
     *
     * @return void
     */
    private function broken_links_db(): void {
        $this->db        = new class( fn (): array => array_keys( $this->options ) ) extends FakeAbilityLogDb {
            /**
             * Answer the table check and the post of a link, or count log rows.
             *
             * @param mixed $prepared Prepared query.
             *
             * @return mixed Answer.
             */
            public function get_var( $prepared ) {
                list( $sql, $args ) = $prepared;
                if ( 0 === strpos( $sql, 'SHOW TABLES' ) ) {
                    return $args[0];
                }
                if ( false !== strpos( $sql, 'SELECT post_id' ) ) {
                    $link_id = (int) end( $args );
                    return $link_id < 100 ? $link_id * 10 : 0;
                }
                if ( false !== strpos( $sql, 'post_id IN' ) ) {
                    return count( $this->links( $args ) );
                }
                return parent::get_var( $prepared );
            }

            /**
             * Posts with broken links: links 4 and 5 are in posts 40 and 50.
             *
             * @param mixed $prepared Prepared query.
             *
             * @return array<int, mixed> Values.
             */
            public function get_col( $prepared ) {
                if ( false !== strpos( $prepared[0], 'DISTINCT post_id' ) ) {
                    return array( '40', '50' );
                }
                return parent::get_col( $prepared );
            }

            /**
             * Broken link rows of the posts in the query.
             *
             * @param mixed  $prepared Prepared query.
             * @param string $output   Output type.
             *
             * @return array<int, array<string, mixed>> Rows.
             */
            public function get_results( $prepared, $output = ARRAY_A ) {
                if ( false !== strpos( $prepared[0], 'post_id IN' ) ) {
                    return $this->links( $prepared[1] );
                }
                return parent::get_results( $prepared, $output );
            }

            /**
             * The link rows whose post is among the query arguments.
             *
             * @param array<int, mixed> $args Query arguments.
             *
             * @return array<int, array<string, mixed>> Rows.
             */
            private function links( array $args ): array {
                $rows = array();
                foreach ( array( 4, 5 ) as $link_id ) {
                    if ( in_array( $link_id * 10, array_slice( $args, 1 ), true ) ) {
                        $rows[] = array(
                            'id'             => (string) $link_id,
                            'post_id'        => (string) ( $link_id * 10 ),
                            'url'            => 'https://gone.test/' . $link_id,
                            'status_code'    => '404',
                            'error_message'  => null,
                            'first_detected' => '2026-11-01 00:00:00',
                            'last_checked'   => '2026-11-02 00:00:00',
                        );
                    }
                }
                return $rows;
            }

            /**
             * A broken link row.
             *
             * @param mixed $prepared Prepared query.
             *
             * @return array<string, mixed> Row.
             */
            public function get_row( $prepared ) {
                $link_id = (int) end( $prepared[1] );
                return array(
                    'id'       => $link_id,
                    'post_id'  => $link_id * 10,
                    'url'      => 'https://gone.test/' . $link_id,
                    'url_hash' => md5( (string) $link_id ),
                );
            }

            /**
             * Delete a row.
             *
             * @return int Rows deleted.
             */
            public function delete() {
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the tests.
        Functions\when( 'wp_safe_remote_head' )->justReturn( array( 'response' => array( 'code' => 200 ) ) );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['response']['code'];
            }
        );
        Functions\when( 'set_site_transient' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-11-30 00:00:00' );
    }

    /**
     * Recheck runs when one link is rechecked by its post's editor, skips the rest and logs a partial run with the posts.
     *
     * @return void
     */
    public function test_recheck_broken_links(): void {
        $this->broken_links_db();
        $this->editable = array( 20 );

        $this->assertFalse( $this->permit( 'recheck-broken-links', array( 'link_ids' => array( 1, 300 ) ) ) );
        $this->assertTrue( $this->permit( 'recheck-broken-links', array( 'link_ids' => array( 1, 2 ) ) ) );

        $output = $this->call( 'recheck-broken-links', array( 'link_ids' => array( 1, 2 ) ) );

        $this->assertSame( array( 2 ), array_column( $output['rechecked'], 'link_id' ) );
        $this->assertTrue( $output['rechecked'][0]['resolved'] );
        $this->assertSame(
            array(
                array(
                    'link_id' => 1,
                    'reason'  => 'not_found',
                ),
            ),
            $output['skipped']
        );
        $this->assertCount( 1, $this->db->rows );
        $this->assertSame( 'partial', $this->db->rows[1]['result'] );
        $this->assertSame( 'post', $this->db->rows[1]['object_type'] );
    }

    /**
     * Listing broken links casts GET strings, reports whether detection is on and leaves out posts the user may not read.
     *
     * @return void
     */
    public function test_list_broken_links(): void {
        $this->broken_links_db();
        $this->db->rows                  = array();
        $this->post( 40 )->post_password = '';
        $this->post( 50 )->post_status   = 'draft';
        Functions\when( 'is_post_type_viewable' )->justReturn( true );
        // The user may read published posts and edits none, so post 50, a draft, is hidden.
        $this->caps = array( 'read', 'read_post', 'statute_seo_site_auditor' );

        $this->assertTrue( $this->permit( 'list-broken-links' ) );

        $output = $this->call(
            'list-broken-links',
            array(
                'status_code' => '404',
                'page'        => '1',
                'per_page'    => '5',
            )
        );

        $this->assertTrue( $output['enabled'] );
        $this->assertSame( 1, $output['page'] );
        $this->assertSame( 5, $output['per_page'] );
        $this->assertSame( 1, $output['total'] );
        $this->assertSame( 1, $output['total_pages'] );
        $this->assertSame( array( 40 ), array_column( $output['links'], 'post_id' ) );
        $this->assertSame( 404, $output['links'][0]['status_code'] );

        $hidden = $this->call( 'list-broken-links', array( 'post_id' => '50' ) );
        $this->assertSame( 0, $hidden['total'] );
        $this->assertSame( 0, $hidden['total_pages'] );
        $this->assertSame( array(), $hidden['links'] );
        $this->assertCount( 0, $this->db->rows );
    }
}
