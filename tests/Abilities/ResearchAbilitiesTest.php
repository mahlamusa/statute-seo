<?php
/**
 * Tests for the research abilities.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use Mockery\MockInterface;
use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityRegistrar;
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\Definitions\JobAbilities;
use StatuteSeo\Abilities\Definitions\ResearchAbilities;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Research\CloudAuditJobs;
use StatuteSeo\Abilities\Research\JobStart;
use StatuteSeo\Abilities\Research\PostAiService;
use StatuteSeo\Abilities\Research\UserResearchService;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use WP_Error;
use WP_Post;

/**
 * Covers the five definitions (names, annotations, module gate, schemas, job
 * types), their permissions against the REST route checks, the worst-case
 * estimates, the plan gates and the runner path with a mocked cloud and
 * mocked services: refusals and dry runs never reach a service and are not
 * logged; an accepted run is logged once and matches its output schema.
 *
 * @covers \StatuteSeo\Abilities\Definitions\ResearchAbilities
 * @covers \StatuteSeo\Abilities\Research\ResearchEstimates
 * @covers \StatuteSeo\Abilities\AbilityDefinition::plan_action
 */
class ResearchAbilitiesTest extends AbilitiesTestCase {

    use MatchesSchema;

    /**
     * Mocked keyword research and content briefs.
     *
     * @var UserResearchService&MockInterface
     */
    private $research;

    /**
     * Mocked FAQ and link suggestions.
     *
     * @var PostAiService&MockInterface
     */
    private $posts;

    /**
     * Mocked cloud audit.
     *
     * @var CloudAuditJobs&MockInterface
     */
    private $audits;

    /**
     * Account response the mocked cloud answers, or null when not connected.
     *
     * @var array<string, mixed>|null
     */
    private ?array $account;

    /**
     * Posts that exist, by ID.
     *
     * @var array<int, WP_Post>
     */
    private array $existing = array();

    /**
     * Posts the current user may edit.
     *
     * @var int[]
     */
    private array $editable = array();

    /**
     * Set up the mocked services and the WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->research = Mockery::mock( UserResearchService::class );
        $this->posts    = Mockery::mock( PostAiService::class );
        $this->audits   = Mockery::mock( CloudAuditJobs::class );
        $this->account  = $this->priced();
        $this->existing = array();
        $this->editable = array();
        $this->enable_modules( array( 'ai-agent-access', 'seo-analysis' ) );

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
                return $this->existing[ (int) $id ] ?? null;
            }
        );
        Functions\when( 'wp_register_ability' )->justReturn( null );
    }

    /**
     * An account response with the research prices.
     *
     * @param array<string, mixed> $pricing Prices to change.
     * @param string               $plan    Plan slug.
     * @param int                  $balance Credit balance.
     *
     * @return array<string, mixed> Account response.
     */
    private function priced( array $pricing = array(), string $plan = 'starter', int $balance = 500 ): array {
        return array(
            'billing' => array(
                'plan'           => $plan,
                'credit_balance' => $balance,
            ),
            'pricing' => $pricing + array(
                'actions'        => array(
                    'keyword_research'         => 1,
                    'dataforseo_keyword_ideas' => 2,
                    'dataforseo_keywords'      => array( 'per_10_keywords' => 1 ),
                    'content_brief'            => 5,
                    'faq'                      => 2,
                    'internal_links'           => 3,
                    'cloud_audit'              => 4,
                ),
                'required_plans' => array(
                    'internal_links'           => 'starter',
                    'content_brief'            => 'starter',
                    'cloud_audit'              => 'starter',
                    'dataforseo_keyword_ideas' => 'starter',
                ),
                'plan_order'     => array( 'free', 'payg', 'starter', 'business', 'agency' ),
            ),
        );
    }

    /**
     * Registrar over this provider and the job status provider.
     *
     * @return AbilityRegistrar Registrar.
     */
    private function registrar(): AbilityRegistrar {
        $provider = new ResearchAbilities( $this->research, $this->posts, $this->audits, new CloudRequirement( $this->cloud( $this->account ) ) );

        return new AbilityRegistrar( array( $provider, new JobAbilities() ), $this->runner(), new JobRegistry() );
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
     * Runner over the mocked cloud and the fake log table.
     *
     * @return AbilityRunner Runner.
     */
    private function runner(): AbilityRunner {
        return new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( $this->account ) ) ), new AbilityLogRepository(), new JobRegistry() );
    }

    /**
     * Run an ability as WordPress would after the permission check.
     *
     * @param string               $name  Ability name without the namespace.
     * @param array<string, mixed> $input Input.
     *
     * @return mixed Output or error.
     */
    private function call( string $name, array $input ) {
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
     * Add a post.
     *
     * @param int $id Post ID.
     *
     * @return void
     */
    private function post( int $id ): void {
        $post                  = new WP_Post();
        $post->ID              = $id;
        $this->existing[ $id ] = $post;
    }

    /**
     * Each ability writes, spends credits, starts its own job type and logs its object type.
     *
     * @return void
     */
    public function test_definitions(): void {
        $definitions = $this->registered();
        $expected    = array(
            'keyword-research'       => array( 'job', UserResearchService::KEYWORD_RESEARCH, '' ),
            'create-content-brief'   => array( 'job', UserResearchService::CONTENT_BRIEF, '' ),
            'generate-faq'           => array( 'post', PostAiService::FAQ, '' ),
            'suggest-internal-links' => array( 'post', PostAiService::INTERNAL_LINKS, '' ),
            'run-cloud-audit'        => array( 'job', CloudAuditJobs::TYPE, 'seo-analysis' ),
        );

        foreach ( $expected as $name => list( $object_type, $job_type, $module ) ) {
            $definition = $definitions[ 'statute-seo/' . $name ];
            $this->assertSame( AbilityDefinition::WRITE, $definition->annotations(), $name );
            $this->assertTrue( $definition->spends(), $name );
            $this->assertSame( $object_type, $definition->object_type(), $name );
            $this->assertSame( array( $job_type ), array_keys( $definition->job_resolvers() ), $name );
            $this->assertSame( $module, $definition->module(), $name );
            $this->assertContains( 'max_credits', $definition->input_schema()['required'], $name );
            $this->assertFalse( $definition->input_schema()['additionalProperties'], $name );
        }

        // The plan gate of keyword research follows the source.
        $this->assertSame( 'keyword_research', $definitions['statute-seo/keyword-research']->plan_action( array( 'source' => 'ai' ) ) );
        $this->assertSame( 'dataforseo_keyword_ideas', $definitions['statute-seo/keyword-research']->plan_action( array( 'source' => 'dataforseo' ) ) );
        $this->assertSame( 'cloud_audit', $definitions['statute-seo/run-cloud-audit']->plan_action( array() ) );

        $keywords = $definitions['statute-seo/keyword-research']->input_schema()['properties'];
        $this->assertSame( 80, $keywords['seed']['maxLength'] );
        $this->assertSame( 200, $keywords['limit']['maximum'] );
        $this->assertSame( array( 'ai', 'dataforseo' ), $keywords['source']['enum'] );
        $brief = $definitions['statute-seo/create-content-brief']->input_schema()['properties'];
        $this->assertSame( 80, $brief['keyword']['maxLength'] );
        $this->assertSame( 2, $brief['country']['maxLength'] );
    }

    /**
     * The cloud audit goes with the Site Auditor module; the others have no module gate.
     *
     * @return void
     */
    public function test_module_gate(): void {
        $this->enable_modules( array( 'ai-agent-access' ) );
        $names = array_keys( $this->registered() );

        $this->assertNotContains( 'statute-seo/run-cloud-audit', $names );
        foreach ( array( 'keyword-research', 'create-content-brief', 'generate-faq', 'suggest-internal-links' ) as $name ) {
            $this->assertContains( 'statute-seo/' . $name, $names );
        }
    }

    /**
     * Unknown keys are refused by the input schemas.
     *
     * @return void
     */
    public function test_unknown_input_is_refused(): void {
        $definitions = $this->registered();

        $faq = $definitions['statute-seo/generate-faq']->input_schema();
        $this->assertNotSame(
            array(),
            self::schema_errors(
                (object) array(
                    'post_id'     => 5,
                    'max_credits' => 2,
                    'force'       => true,
                ),
                $faq,
                'input'
            )
        );
        $this->assertSame(
            array(),
            self::schema_errors(
                (object) array(
                    'post_id'     => 5,
                    'max_credits' => 2,
                ),
                $faq,
                'input'
            )
        );
        $this->assertNotSame(
            array(),
            self::schema_errors(
                (object) array(
                    'seed'        => 'divorce',
                    'max_credits' => 2,
                    'country'     => 'US',
                ),
                $definitions['statute-seo/keyword-research']->input_schema(),
                'input'
            )
        );
        $this->assertNotSame(
            array(),
            self::schema_errors(
                (object) array(
                    'max_credits' => 2,
                    'depth'       => 'site',
                ),
                $definitions['statute-seo/run-cloud-audit']->input_schema(),
                'input'
            )
        );
        $this->assertNotSame( array(), self::schema_errors( (object) array( 'keyword' => 'divorce' ), $definitions['statute-seo/create-content-brief']->input_schema(), 'input' ), 'max_credits is required.' );
    }

    /**
     * Permissions match the REST routes the abilities mirror.
     *
     * @return void
     */
    public function test_permissions(): void {
        $this->caps = array( 'read' );
        foreach ( array( 'keyword-research', 'create-content-brief', 'run-cloud-audit' ) as $name ) {
            $this->assertFalse( $this->permit( $name ), $name . ' denied' );
        }

        // KeywordResearchController: the optimizer capability or manage_options.
        $this->caps = array( 'read', 'statute_seo_optimizer' );
        $this->assertTrue( $this->permit( 'keyword-research' ) );
        // ContentBriefController draft check: that and edit_posts.
        $this->assertFalse( $this->permit( 'create-content-brief' ) );
        $this->caps = array( 'read', 'statute_seo_optimizer', 'edit_posts' );
        $this->assertTrue( $this->permit( 'create-content-brief' ) );
        // CloudAuditController: CloudAuditTool::CAPABILITY, manage_options.
        $this->assertFalse( $this->permit( 'run-cloud-audit' ) );
        $this->caps = array( 'read', 'manage_options' );
        $this->assertTrue( $this->permit( 'keyword-research' ) );
        $this->assertTrue( $this->permit( 'run-cloud-audit' ) );

        // FaqController and InternalLinksController: edit_post on the post, given as a string too.
        foreach ( array( 'generate-faq', 'suggest-internal-links' ) as $name ) {
            $this->editable = array();
            $this->assertFalse( $this->permit( $name, array( 'post_id' => 5 ) ), $name . ' denied' );
            $this->editable = array( 5 );
            $this->assertTrue( $this->permit( $name, array( 'post_id' => '5' ) ), $name . ' allowed' );
        }
    }

    /**
     * Dry runs answer each worst-case estimate and reach no service.
     *
     * @return void
     */
    public function test_estimates(): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 100;
        $this->post( 5 );
        foreach ( array( 'keyword_research', 'content_brief', 'faq', 'internal_links' ) as $method ) {
            ( 'faq' === $method || 'internal_links' === $method ? $this->posts : $this->research )->shouldNotReceive( $method );
        }
        $this->audits->shouldNotReceive( 'start' );
        $dry = array(
            'max_credits' => 100,
            'dry_run'     => true,
        );

        // Keyword research costs the flat price of its source, whatever the limit.
        $this->assertSame( 1, $this->call( 'keyword-research', array( 'seed' => 'divorce' ) + $dry )['estimate'] );
        $this->assertSame(
            2,
            $this->call(
                'keyword-research',
                array(
                    'seed'   => 'divorce',
                    'source' => 'dataforseo',
                    'limit'  => 15,
                ) + $dry
            )['estimate']
        );
        $this->assertSame(
            1,
            $this->call(
                'keyword-research',
                array(
                    'seed'  => 'divorce',
                    'limit' => 200,
                ) + $dry
            )['estimate']
        );
        $this->assertSame( 5, $this->call( 'create-content-brief', array( 'keyword' => 'divorce' ) + $dry )['estimate'] );
        $this->assertSame( 2, $this->call( 'generate-faq', array( 'post_id' => 5 ) + $dry )['estimate'] );
        $this->assertSame( 3, $this->call( 'suggest-internal-links', array( 'post_id' => 5 ) + $dry )['estimate'] );
        $this->assertSame( 4, $this->call( 'run-cloud-audit', $dry )['estimate'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * A budget below the estimate is refused with the estimate, before any service runs, and not logged.
     *
     * @return void
     */
    public function test_budget_refused(): void {
        $this->research->shouldNotReceive( 'keyword_research' );

        $result = $this->call(
            'keyword-research',
            array(
                'seed'        => 'divorce',
                'max_credits' => 0,
            )
        );

        $this->assertSame( 'credit_budget_exceeded', $result->get_error_code() );
        $this->assertSame( 1, $result->get_error_data()['estimate'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * An unknown flat price refuses with pricing_unavailable.
     *
     * @return void
     */
    public function test_unknown_prices_refused(): void {
        $this->research->shouldNotReceive( 'keyword_research' );
        $this->audits->shouldNotReceive( 'start' );
        $this->account = $this->priced( array( 'actions' => array( 'keyword_research' => 1 ) ) );

        $this->assertSame(
            'pricing_unavailable',
            $this->call(
                'keyword-research',
                array(
                    'seed'        => 'divorce',
                    'source'      => 'dataforseo',
                    'max_credits' => 50,
                )
            )->get_error_code()
        );
        $this->assertSame( 'pricing_unavailable', $this->call( 'run-cloud-audit', array( 'max_credits' => 50 ) )->get_error_code() );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Plan-gated actions answer plan_required with the plan from pricing.required_plans, live keyword data included.
     *
     * @return void
     */
    public function test_plan_gates(): void {
        $this->account = $this->priced( array(), 'payg' );
        $this->post( 5 );
        $this->research->shouldNotReceive( 'keyword_research', 'content_brief' );
        $this->posts->shouldNotReceive( 'internal_links' );
        $this->audits->shouldNotReceive( 'start' );
        $budget = array( 'max_credits' => 50 );

        $calls = array(
            'keyword-research'       => array(
                'seed'   => 'divorce',
                'source' => 'dataforseo',
            ),
            'create-content-brief'   => array( 'keyword' => 'divorce' ),
            'suggest-internal-links' => array( 'post_id' => 5 ),
            'run-cloud-audit'        => array(),
        );
        foreach ( $calls as $name => $input ) {
            $result = $this->call( $name, $input + $budget );
            $this->assertInstanceOf( WP_Error::class, $result, $name );
            $this->assertSame( 'plan_required', $result->get_error_code(), $name );
            $this->assertSame( 'starter', $result->get_error_data()['plan'], $name );
        }
        $this->assertCount( 0, $this->db->rows );

        // AI keyword research and the FAQ are open to every plan.
        $this->research->shouldReceive( 'keyword_research' )->once()->andReturn( AbilityOutcome::of( array( 'job_id' => 'job-1' ) ) );
        $this->assertSame( array( 'job_id' => 'job-1' ), $this->call( 'keyword-research', array( 'seed' => 'divorce' ) + $budget ) );
    }

    /**
     * Live keyword data while the site is not connected answers not_connected, as the credit guard would.
     *
     * @return void
     */
    public function test_live_keyword_data_not_connected(): void {
        $this->account = null;
        $this->research->shouldNotReceive( 'keyword_research' );

        $result = $this->call(
            'keyword-research',
            array(
                'seed'        => 'divorce',
                'source'      => 'dataforseo',
                'max_credits' => 50,
            )
        );

        $this->assertSame( 'not_connected', $result->get_error_code() );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * A post that does not exist is refused by the guard before any charge and not logged.
     *
     * @return void
     */
    public function test_missing_post_is_not_found(): void {
        $this->posts->shouldNotReceive( 'faq', 'internal_links' );

        foreach ( array( 'generate-faq', 'suggest-internal-links' ) as $name ) {
            $result = $this->call(
                $name,
                array(
                    'post_id'     => 404,
                    'max_credits' => 50,
                )
            );
            $this->assertSame( 'not_found', $result->get_error_code(), $name );
        }
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Accepted runs call their service with the input, match the output schema and log one row each.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_accepted_runs_are_logged_once(): void {
        $this->post( 5 );
        $budget = array( 'max_credits' => 50 );
        $runs   = array(
            'keyword-research'       => array( $this->research, 'keyword_research', array( 'seed' => 'divorce' ), array() ),
            'create-content-brief'   => array( $this->research, 'content_brief', array( 'keyword' => 'divorce' ), array() ),
            'generate-faq'           => array( $this->posts, 'faq', array( 'post_id' => 5 ), array( 5 ) ),
            'suggest-internal-links' => array( $this->posts, 'internal_links', array( 'post_id' => 5 ), array( 5 ) ),
        );

        $row = 0;
        foreach ( $runs as $name => list( $service, $method, $input, $ids ) ) {
            $job_id  = 'job-' . $name;
            $outcome = JobStart::outcome( $job_id, false )->with_object_ids( $ids );
            $service->shouldReceive( $method )->once()->with( Mockery::subset( $input ) )->andReturn( $outcome );

            $result = $this->call( $name, $input + $budget );

            $this->assertSame(
                array(
                    'job_id'          => $job_id,
                    'already_running' => false,
                ),
                $result,
                $name
            );
            $this->assertMatchesSchema( $result, $this->registered()[ 'statute-seo/' . $name ]->output_schema() );
            $this->assertCount( ++$row, $this->db->rows, $name );
            $logged = $this->db->rows[ $row ];
            $this->assertSame( 'statute-seo/' . $name, $logged['ability'] );
            $this->assertSame( $job_id, $logged['job_id'] );
            $this->assertSame( (string) wp_json_encode( $ids ), $logged['object_ids'] );
        }

        $this->audits->shouldReceive( 'start' )->once()->andReturn(
            AbilityOutcome::of(
                array(
                    'job_id'          => 'job-audit',
                    'already_running' => false,
                )
            )->with_job_id( 'job-audit' )
        );
        $result = $this->call( 'run-cloud-audit', $budget );
        $this->assertMatchesSchema( $result, $this->registered()['statute-seo/run-cloud-audit']->output_schema() );
        $this->assertCount( 5, $this->db->rows );
        $this->assertSame( 4, $this->db->rows[5]['credit_estimate'] );
    }

    /**
     * A service error is answered as it is and logged as a failed run.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_run_is_logged_as_error(): void {
        $this->post( 5 );
        $this->posts->shouldReceive( 'faq' )->once()->andReturn( new WP_Error( 'job_running', 'Still starting.', array( 'status' => 409 ) ) );

        $result = $this->call(
            'generate-faq',
            array(
                'post_id'     => 5,
                'max_credits' => 50,
            )
        );

        $this->assertSame( 'job_running', $result->get_error_code() );
        $this->assertCount( 1, $this->db->rows );
        $this->assertSame( 'error', $this->db->rows[1]['result'] );
        $this->assertSame( 'job_running', $this->db->rows[1]['error_code'] );
    }

    /**
     * A started job is read back through statute-seo/get-job-status, from the resolver the registrar hands the job registry.
     *
     * @return void
     */
    public function test_job_is_read_through_get_job_status(): void {
        $jobs       = new JobRegistry();
        $registered = array();
        Functions\when( 'wp_register_ability' )->alias(
            static function ( $name, $args ) use ( &$registered ) {
                $registered[ $name ] = $args;
                return null;
            }
        );
        $provider = new ResearchAbilities( $this->research, $this->posts, $this->audits, new CloudRequirement( $this->cloud( $this->account ) ) );
        ( new AbilityRegistrar( array( $provider, new JobAbilities() ), $this->runner(), $jobs ) )->register();

        $this->research->shouldReceive( 'keyword_research' )->once()->andReturnUsing(
            static function () use ( $jobs ): AbilityOutcome {
                $job_id = $jobs->create( UserResearchService::KEYWORD_RESEARCH, '50:cloud-1', 3 );
                return AbilityOutcome::of( array( 'job_id' => $job_id ) )->with_job_id( $job_id );
            }
        );
        $this->caps = array( 'read', 'statute_seo_optimizer' );
        $this->research->shouldReceive( 'keyword_research_status' )->once()->with( Mockery::on( static fn ( $job ) => '50:cloud-1' === $job['ref'] && 3 === $job['user_id'] ) )->andReturn(
            array(
                'status' => 'complete',
                'result' => array( 'keywords' => array( array( 'term' => 'divorce lawyer' ) ) ),
            )
        );

        $started = ( $registered['statute-seo/keyword-research']['execute_callback'] )(
            array(
                'seed'        => 'divorce',
                'max_credits' => 50,
            )
        );
        $status  = ( $registered['statute-seo/get-job-status']['execute_callback'] )( array( 'job_id' => $started['job_id'] ) );

        $this->assertSame( 'complete', $status['status'] );
        $this->assertSame( UserResearchService::KEYWORD_RESEARCH, $status['type'] );
        $this->assertSame( array( array( 'term' => 'divorce lawyer' ) ), $status['result']['keywords'] );
        $this->assertMatchesSchema( $status, $registered['statute-seo/get-job-status']['output_schema'] );

        // Without the starting ability's capability, the job and its result are gone.
        $this->caps = array( 'read' );
        $revoked    = ( $registered['statute-seo/get-job-status']['execute_callback'] )( array( 'job_id' => $started['job_id'] ) );
        $this->assertSame( 'job_not_found', $revoked->get_error_code() );
    }
}
