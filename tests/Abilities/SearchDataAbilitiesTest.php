<?php
/**
 * Tests for the search data abilities.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use Mockery\MockInterface;
use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityRegistrar;
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\Definitions\SearchDataAbilities;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\SearchData\RankTrackingAbilityService;
use StatuteSeo\Abilities\SearchData\SearchConsoleReport;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\RankingsClient;
use StatuteSeo\REST\GscController;
use StatuteSeo\REST\RankTrackingController;
use StatuteSeo\Services\GscService;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use WP_Error;
use WP_REST_Request;

/**
 * Covers the four definitions (names, annotations, schemas), permissions
 * that match the REST routes, the two layers of `not_connected`, the 30-day
 * rank check estimate and the keyword limit, and the agent log: one row for
 * an accepted track call, none for reads, refusals or dry runs. Search
 * Console and Statute Cloud are mocked; nothing leaves the test.
 *
 * @covers \StatuteSeo\Abilities\Definitions\SearchDataAbilities
 * @covers \StatuteSeo\Abilities\SearchData\SearchConsoleReport
 * @covers \StatuteSeo\Abilities\SearchData\RankTrackingAbilityService
 * @covers \StatuteSeo\Abilities\SearchData\RankCheckEstimate
 * @covers \StatuteSeo\Services\SearchConsoleAccess
 * @covers \StatuteSeo\Services\RankTracking\KeywordAccess::can_add
 */
class SearchDataAbilitiesTest extends AbilitiesTestCase {

    use MatchesSchema;

    /**
     * Mocked Search Console service.
     *
     * @var GscService&MockInterface
     */
    private $gsc;

    /**
     * Mocked Statute Cloud rank tracking client.
     *
     * @var RankingsClient&MockInterface
     */
    private $client;

    /**
     * Posts the current user may edit.
     *
     * @var int[]
     */
    private array $editable = array();

    /**
     * Set up the mocks and the WordPress stubs rank tracking reads.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->gsc      = Mockery::mock( GscService::class );
        $this->client   = Mockery::mock( RankingsClient::class );
        $this->editable = array();

        Functions\when( 'current_user_can' )->alias(
            function ( $cap, $object_id = null ): bool {
                if ( 'edit_post' === $cap ) {
                    return in_array( (int) $object_id, $this->editable, true );
                }

                return in_array( $cap, $this->caps, true );
            }
        );
        Functions\when( 'sanitize_text_field' )->alias(
            static function ( $value ): string {
                return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_post' )->justReturn( null );
    }

    /**
     * The provider's definitions keyed by name.
     *
     * @param array<string, mixed>|null $account Account response the services' cloud answers, or null when not connected.
     *
     * @return array<string, AbilityDefinition> Definitions.
     */
    private function definitions( ?array $account ): array {
        $cloud       = new CloudRequirement( $this->cloud( $account ) );
        $provider    = new SearchDataAbilities( new SearchConsoleReport( $this->gsc, $cloud ), new RankTrackingAbilityService( $this->client, $cloud ) );
        $definitions = array();
        foreach ( $provider->definitions( new JobRegistry() ) as $definition ) {
            $definitions[ $definition->name() ] = $definition;
        }

        return $definitions;
    }

    /**
     * Run an ability through the runner.
     *
     * @param string                    $name    Ability name without the namespace.
     * @param array<string, mixed>      $input   Input.
     * @param array<string, mixed>|null $account Account response, or null when not connected.
     *
     * @return mixed Output or error.
     */
    private function call( string $name, array $input, ?array $account ) {
        // A new account each call: the cached Statute Cloud context of the last one is dropped.
        $this->transients = array();
        $runner           = new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( $account ) ) ), new AbilityLogRepository(), new JobRegistry() );

        return $runner->run( $this->definitions( $account )[ 'statute-seo/' . $name ], $input );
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
        $runner = new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( null ) ) ), new AbilityLogRepository(), new JobRegistry() );

        return $runner->permit( $this->definitions( null )[ 'statute-seo/' . $name ], $input );
    }

    /**
     * An account with the rank check price and the plan's keyword limit.
     *
     * @param int|null $limit   Keyword limit, or null when the cloud does not send it.
     * @param int      $balance Credit balance.
     *
     * @return array<string, mixed> Account response.
     */
    private function ranked( ?int $limit = 50, int $balance = 500 ): array {
        $account = array(
            'billing' => array(
                'plan'           => 'starter',
                'credit_balance' => $balance,
            ),
            'pricing' => array(
                'actions' => array(
                    'rank_check' => array(
                        'credits'      => 1,
                        'per_keywords' => 10,
                    ),
                ),
            ),
        );
        if ( null !== $limit ) {
            $account['rankings'] = array( 'keyword_limit' => $limit );
        }

        return $account;
    }

    /**
     * Store tracked keywords.
     *
     * @param string[] $keywords Normalised keywords.
     *
     * @return void
     */
    private function track_locally( array $keywords ): void {
        foreach ( $keywords as $keyword ) {
            $this->options[ RankTrackingStore::OPTION ][ $keyword ] = array(
                'post_id'       => 0,
                'added_at'      => 1,
                'location_code' => 2840,
                'language_code' => 'en',
            );
        }
    }

    /**
     * The abilities register with the AI Agent Access module and no module of their own.
     *
     * @return void
     */
    public function test_registration(): void {
        $registered = array();
        Functions\when( 'wp_register_ability' )->alias(
            static function ( string $name ) use ( &$registered ) {
                $registered[] = $name;
                return null;
            }
        );
        $this->enable_modules( array( 'ai-agent-access' ) );

        ( new AbilityRegistrar(
            array( new SearchDataAbilities() ),
            new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( null ) ) ), new AbilityLogRepository(), new JobRegistry() ),
            new JobRegistry()
        ) )->register();

        $this->assertSame( array( 'statute-seo/get-search-performance', 'statute-seo/get-index-coverage', 'statute-seo/get-rankings', 'statute-seo/track-keywords' ), $registered );
        foreach ( $this->definitions( null ) as $definition ) {
            $this->assertSame( '', $definition->module() );
        }
    }

    /**
     * The reads are read-only; tracking writes, spends credits and logs no object type of its own.
     *
     * @return void
     */
    public function test_annotations_and_schemas(): void {
        $definitions = $this->definitions( null );
        foreach ( array( 'get-search-performance', 'get-index-coverage', 'get-rankings' ) as $name ) {
            $this->assertSame( AbilityDefinition::READ, $definitions[ 'statute-seo/' . $name ]->annotations(), $name );
            $this->assertFalse( $definitions[ 'statute-seo/' . $name ]->spends(), $name );
        }

        $track = $definitions['statute-seo/track-keywords'];
        $this->assertSame( AbilityDefinition::WRITE, $track->annotations() );
        $this->assertTrue( $track->spends() );
        $this->assertSame( 'none', $track->object_type() );
        $this->assertSame( array( 'keywords', 'max_credits' ), $track->input_schema()['required'] );
        $this->assertSame( 100, $track->input_schema()['properties']['keywords']['maxItems'] );
        $this->assertSame( 255, $track->input_schema()['properties']['keywords']['items']['maxLength'] );
        $this->assertSame( 0, $track->input_schema()['properties']['post_id']['minimum'] );
        $this->assertStringContainsString( '30-day estimate', $track->description() );

        $performance = $definitions['statute-seo/get-search-performance']->input_schema();
        $this->assertSame( 100, $performance['properties']['row_limit']['maximum'] );
        $this->assertNotSame( array(), self::schema_errors( (object) array( 'days' => 14 ), $performance, 'input' ) );
        $this->assertNotSame( array(), self::schema_errors( (object) array( 'dimension' => 'country' ), $performance, 'input' ) );
        $this->assertNotSame( array(), self::schema_errors( (object) array( 'property' => 'x' ), $performance, 'input' ) );
        $this->assertSame( array(), self::schema_errors( (object) array( 'days' => 90 ), $performance, 'input' ) );
        $this->assertNotSame( array(), self::schema_errors( (object) array( 'days' => 60 ), $definitions['statute-seo/get-rankings']->input_schema(), 'input' ) );
        $this->assertNotSame( array(), self::schema_errors( (object) array( 'from' => 'x' ), $definitions['statute-seo/get-index-coverage']->input_schema(), 'input' ) );

        foreach ( $definitions as $definition ) {
            $this->assertFalse( $definition->input_schema()['additionalProperties'] );
        }
    }

    /**
     * Each ability allows and refuses the users its REST route does.
     *
     * Search Console reads need the Settings capability or manage_options;
     * rank tracking needs the Content Optimizer capability or manage_options.
     *
     * @return void
     */
    public function test_permissions_match_rest_routes(): void {
        $request = new WP_REST_Request();
        $sets    = array(
            array( 'read' ),
            array( 'read', 'statute_seo_settings' ),
            array( 'read', 'statute_seo_optimizer' ),
            array( 'read', 'manage_options' ),
        );

        foreach ( $sets as $caps ) {
            $this->caps = $caps;
            $gsc        = ( new GscController() )->check_permission( $request );
            $rank       = ( new RankTrackingController() )->check_permission();
            $label      = implode( ',', $caps );

            $this->assertSame( $gsc, $this->permit( 'get-search-performance' ), $label );
            $this->assertSame( $gsc, $this->permit( 'get-index-coverage' ), $label );
            $this->assertSame( $rank, $this->permit( 'get-rankings' ), $label );
            $this->assertSame( $rank, $this->permit( 'track-keywords', array( 'keywords' => array( 'law' ) ) ), $label );
        }

        $this->caps = array( 'read', 'statute_seo_optimizer' );
        $this->assertFalse( $this->permit( 'get-search-performance' ) );
        $this->caps = array( 'read', 'statute_seo_settings' );
        $this->assertFalse( $this->permit( 'get-rankings' ) );
        $this->assertTrue( $this->permit( 'get-index-coverage' ) );
    }

    /**
     * Keywords for a post need edit_post on it, as the REST route checks.
     *
     * @return void
     */
    public function test_track_for_post_needs_edit_post(): void {
        $this->caps = array( 'read', 'statute_seo_optimizer' );
        $input      = array(
            'keywords' => array( 'law' ),
            'post_id'  => 7,
        );

        $this->assertFalse( $this->permit( 'track-keywords', $input ) );
        $this->editable = array( 7 );
        $this->assertTrue( $this->permit( 'track-keywords', $input ) );

        $this->caps = array( 'read' );
        $this->assertFalse( $this->permit( 'track-keywords', $input ) );
    }

    /**
     * While the site is not connected to Statute Cloud, every ability answers not_connected with the connect URL and calls nothing.
     *
     * @return void
     */
    public function test_not_connected_to_statute_cloud(): void {
        $this->gsc->shouldNotReceive( 'get_search_performance', 'get_index_coverage' );
        $this->client->shouldNotReceive( 'tracked', 'positions', 'track' );
        $calls = array(
            'get-search-performance' => array(),
            'get-index-coverage'     => array(),
            'get-rankings'           => array(),
            'track-keywords'         => array(
                'keywords'    => array( 'law' ),
                'max_credits' => 50,
            ),
        );

        foreach ( $calls as $name => $input ) {
            $result = $this->call( $name, $input, null );
            $this->assertInstanceOf( WP_Error::class, $result, $name );
            $this->assertSame( 'not_connected', $result->get_error_code(), $name );
            $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai', $result->get_error_data()['connect_url'], $name );
        }
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * With Statute Cloud connected but Search Console not, the reads answer not_connected with the Search Console page.
     *
     * @return void
     */
    public function test_search_console_not_connected(): void {
        $this->gsc->shouldReceive( 'get_search_performance' )->andReturn( new WP_Error( 'not_connected', 'Search Console is not connected or no property is selected.' ) );
        $this->gsc->shouldReceive( 'get_index_coverage' )->andReturn( new WP_Error( GscService::PROPERTY_REQUIRED, 'Choose the property.', array( 'status' => 409 ) ) );

        foreach ( array( 'get-search-performance', 'get-index-coverage' ) as $name ) {
            $result = $this->call( $name, array(), $this->ranked() );
            $this->assertSame( 'not_connected', $result->get_error_code(), $name );
            $this->assertSame( 409, $result->get_error_data()['status'], $name );
            $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-search-console', $result->get_error_data()['connect_url'], $name );
            $this->assertStringStartsWith( 'Search Console is not connected', $result->get_error_message(), $name );
        }
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Another Search Console error keeps only its Connect code, message and status.
     *
     * @return void
     */
    public function test_other_search_console_error_is_trimmed(): void {
        $this->gsc->shouldReceive( 'get_index_coverage' )->andReturn(
            new WP_Error(
                'api_error',
                'Quota exceeded.',
                array(
                    'status'  => 429,
                    'code'    => 'gsc_quota',
                    'details' => 'internal',
                )
            )
        );

        $result = $this->call( 'get-index-coverage', array(), $this->ranked() );

        $this->assertSame( 'gsc_quota', $result->get_error_code() );
        $this->assertSame( 'Quota exceeded.', $result->get_error_message() );
        $this->assertSame( array( 'status' => 429 ), $result->get_error_data() );
    }

    /**
     * Connect's own Search Console not connected code also answers not_connected with the Search Console page.
     *
     * @return void
     */
    public function test_connect_search_console_not_connected_code(): void {
        $this->gsc->shouldReceive( 'get_search_performance' )->andReturn(
            new WP_Error(
                'api_error',
                'No Google connection.',
                array(
                    'status' => 400,
                    'code'   => GscService::NOT_CONNECTED,
                )
            )
        );

        $result = $this->call( 'get-search-performance', array(), $this->ranked() );

        $this->assertSame( 'not_connected', $result->get_error_code() );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-search-console', $result->get_error_data()['connect_url'] );
    }

    /**
     * Performance asks for the preset counted back from today and casts the rows to the output schema.
     *
     * @return void
     */
    public function test_search_performance(): void {
        $end   = gmdate( 'Y-m-d' );
        $start = gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS );
        $this->gsc->shouldReceive( 'get_search_performance' )->once()->with( $start, $end, 'page', 5 )->andReturn(
            array(
                'rows' => array(
                    array(
                        'keys'        => array( 'https://example.test/a/' ),
                        'clicks'      => 12,
                        'impressions' => 340,
                        'ctr'         => 0.035,
                        'position'    => 4.2,
                    ),
                    'not a row',
                ),
            )
        );
        $definition = $this->definitions( $this->ranked() )['statute-seo/get-search-performance'];

        $output = $this->call(
            'get-search-performance',
            array(
                'days'      => 7,
                'dimension' => 'page',
                'row_limit' => 5,
            ),
            $this->ranked()
        );

        $this->assertMatchesSchema( $output, $definition->output_schema() );
        $this->assertSame( $start, $output['start_date'] );
        $this->assertSame( 'page', $output['dimension'] );
        $this->assertCount( 1, $output['rows'] );
        $this->assertSame( 12.0, $output['rows'][0]['clicks'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Without input, performance covers the last 28 days by query, 10 rows; totals have no keys.
     *
     * @return void
     */
    public function test_search_performance_defaults(): void {
        $this->gsc->shouldReceive( 'get_search_performance' )->once()->with( gmdate( 'Y-m-d', time() - 28 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ), 'query', 10 )->andReturn(
            array(
                'rows' => array(
                    array(
                        'clicks'      => 3,
                        'impressions' => 9,
                    ),
                ),
            )
        );

        $output = $this->call( 'get-search-performance', array(), $this->ranked() );

        $this->assertSame( array(), $output['rows'][0]['keys'] );
        $this->assertSame( 0.0, $output['rows'][0]['position'] );
        $this->assertMatchesSchema( $output, $this->definitions( null )['statute-seo/get-search-performance']->output_schema() );
    }

    /**
     * Coverage casts the summary and the error rows to the output schema.
     *
     * @return void
     */
    public function test_index_coverage(): void {
        $this->gsc->shouldReceive( 'get_index_coverage' )->once()->andReturn(
            array(
                'indexed'  => 40,
                'error'    => '2',
                'excluded' => 5,
                'errors'   => array(
                    array(
                        'url'        => 'https://example.test/b/',
                        'error_type' => 'Server error (5xx)',
                        'secret'     => 'dropped',
                    ),
                ),
                'extra'    => 'dropped',
            )
        );

        $output = $this->call( 'get-index-coverage', array(), $this->ranked() );

        $this->assertMatchesSchema( $output, $this->definitions( null )['statute-seo/get-index-coverage']->output_schema() );
        $this->assertSame(
            array(
                'indexed'  => 40,
                'error'    => 2,
                'warning'  => 0,
                'excluded' => 5,
                'errors'   => array(
                    array(
                        'url'        => 'https://example.test/b/',
                        'error_type' => 'Server error (5xx)',
                        'reason'     => null,
                        'last_crawl' => null,
                    ),
                ),
            ),
            $output
        );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Rankings sync the keyword list first, then answer the positions, matching the output schema, unlogged.
     *
     * @return void
     */
    public function test_get_rankings(): void {
        $this->client->shouldReceive( 'tracked' )->once()->andReturn(
            array(
                array(
                    'keyword'       => 'Divorce Lawyer',
                    'location_code' => 2840,
                    'language_code' => 'en',
                ),
            )
        );
        $this->client->shouldReceive( 'positions' )->once()->with( array( 'divorce lawyer' ), Mockery::type( 'string' ) )->andReturn(
            array(
                'keywords' => array(
                    'divorce lawyer' => array(
                        'current_position'  => 4,
                        'previous_position' => 6,
                        'delta'             => 2,
                        'url'               => 'https://example.test/divorce/',
                        'history'           => array(
                            array(
                                'date'     => '2026-12-01',
                                'position' => 6,
                            ),
                        ),
                    ),
                ),
                'tracking' => null,
            )
        );

        $output = $this->call( 'get-rankings', array( 'days' => 90 ), $this->ranked() );

        $this->assertMatchesSchema( $output, $this->definitions( null )['statute-seo/get-rankings']->output_schema() );
        $this->assertSame( 1, $output['count'] );
        $this->assertTrue( $output['data_available'] );
        $this->assertSame( 4, $output['keywords'][0]['current_position'] );
        $this->assertSame( 'US', $output['keywords'][0]['country'] );
        $this->assertSame(
            array(
                'country'  => 'US',
                'language' => 'en',
            ),
            $output['locale']
        );
        $this->assertArrayHasKey( 'divorce lawyer', $this->options[ RankTrackingStore::OPTION ] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * The estimate is the rank check price per started batch of new keywords times 30 days, counting comma separated keywords and leaving out tracked ones.
     *
     * @return void
     */
    public function test_track_estimate_is_thirty_days_of_batches(): void {
        $this->client->shouldNotReceive( 'track' );
        $this->track_locally( array( 'k0' ) );
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;

        $one = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'k0', 'K1 ', 'k1' ),
                'max_credits' => 100,
                'dry_run'     => true,
            ),
            $this->ranked()
        );
        $this->assertSame( 30, $one['estimate'] );

        $packed = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( implode( ',', array_map( 'strval', range( 1, 11 ) ) ) ),
                'max_credits' => 100,
                'dry_run'     => true,
            ),
            $this->ranked()
        );
        $this->assertSame( 60, $packed['estimate'] );

        $tracked = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'K0' ),
                'max_credits' => 0,
                'dry_run'     => true,
            ),
            $this->ranked()
        );
        $this->assertSame( 0, $tracked['estimate'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * The 30-day estimate is checked against max_credits and the site ceiling, and nothing is added.
     *
     * The ceiling refusal carries the shared message, which says to ask for less work.
     *
     * @return void
     */
    public function test_track_budget_and_ceiling(): void {
        $this->client->shouldNotReceive( 'track' );
        $keywords = array( implode( ',', array_map( 'strval', range( 1, 20 ) ) ) );

        $budget = $this->call(
            'track-keywords',
            array(
                'keywords'    => $keywords,
                'max_credits' => 30,
            ),
            $this->ranked()
        );
        $this->assertSame( 'credit_budget_exceeded', $budget->get_error_code() );
        $this->assertSame( 60, $budget->get_error_data()['estimate'] );

        $ceiling = $this->call(
            'track-keywords',
            array(
                'keywords'    => $keywords,
                'max_credits' => 100,
            ),
            $this->ranked()
        );
        $this->assertSame( 'credit_ceiling_exceeded', $ceiling->get_error_code() );
        $this->assertSame( 50, $ceiling->get_error_data()['ceiling'] );
        $this->assertStringContainsString( 'Ask for less work', $ceiling->get_error_message() );
        $this->assertStringEndsWith( '(estimate: 60; ceiling: 50)', $ceiling->get_error_message() );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * A context without the rank check price refuses with pricing_unavailable.
     *
     * @return void
     */
    public function test_track_without_price(): void {
        $account                       = $this->ranked();
        $account['pricing']['actions'] = array();

        $result = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'law' ),
                'max_credits' => 50,
            ),
            $account
        );

        $this->assertSame( 'pricing_unavailable', $result->get_error_code() );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Keywords over the plan's keyword limit, a plan without rank tracking and blank keywords are refused before any cost check, unlogged.
     *
     * @return void
     */
    public function test_track_refused_over_keyword_limit(): void {
        $this->client->shouldNotReceive( 'track' );
        $this->track_locally( array( 'a', 'b' ) );

        $over = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'a', 'c', 'd' ),
                'max_credits' => 50,
            ),
            $this->ranked( 3 )
        );
        $this->assertSame( 'invalid_input', $over->get_error_code() );
        $this->assertStringContainsString( 'up to 3 keywords; 2 are tracked on this site and this call adds 2', $over->get_error_data()['reason'] );

        $none = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'c' ),
                'max_credits' => 50,
            ),
            $this->ranked( 0 )
        );
        $this->assertSame( 'invalid_input', $none->get_error_code() );
        $this->assertStringContainsString( 'does not include rank tracking', $none->get_error_data()['reason'] );

        $gated                              = $this->ranked( 0 );
        $gated['pricing']['required_plans'] = array( 'rank_check' => 'starter' );
        $gated['billing']['plan']           = 'free';
        $plan                               = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'c' ),
                'max_credits' => 50,
            ),
            $gated
        );
        $this->assertSame( 'plan_required', $plan->get_error_code() );
        $this->assertSame( 'starter', $plan->get_error_data()['plan'] );

        $blank = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( ' , ' ),
                'max_credits' => 50,
            ),
            $this->ranked()
        );
        $this->assertSame( 'invalid_input', $blank->get_error_code() );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * A plan below the rank check plan gate is refused with plan_required by the credit guard, unlogged.
     *
     * @return void
     */
    public function test_track_below_rank_check_plan(): void {
        $this->client->shouldNotReceive( 'track' );
        $account                              = $this->ranked( null );
        $account['billing']['plan']           = 'free';
        $account['pricing']['required_plans'] = array( 'rank_check' => 'starter' );
        $account['pricing']['plan_order']     = array( 'free', 'starter', 'pro' );

        $result = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'law' ),
                'max_credits' => 50,
            ),
            $account
        );

        $this->assertSame( 'plan_required', $result->get_error_code() );
        $this->assertSame( 'starter', $result->get_error_data()['plan'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * An accepted call adds only the new keywords, for the post, and logs one row with them and the 30-day estimate.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_track_adds_and_logs_once(): void {
        $this->caps     = array( 'read', 'statute_seo_optimizer' );
        $this->editable = array( 7 );
        $this->track_locally( array( 'a' ) );
        $this->client->shouldReceive( 'track' )->once()->with( array( 'b', 'c' ), 'https://example.test/', 2840, 'en' )->andReturn( array( 'tracked' => array( 'b', 'c' ) ) );
        $definition = $this->definitions( null )['statute-seo/track-keywords'];

        $output = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'A', 'b, C' ),
                'post_id'     => 7,
                'max_credits' => 30,
            ),
            $this->ranked( null )
        );

        $this->assertMatchesSchema( $output, $definition->output_schema() );
        $this->assertSame(
            array(
                'keywords' => array( 'a', 'b', 'c' ),
                'added'    => array( 'b', 'c' ),
                'count'    => 3,
            ),
            $output
        );
        $this->assertSame( 7, $this->options[ RankTrackingStore::OPTION ]['b']['post_id'] );
        $this->assertCount( 1, $this->db->rows );
        $row = $this->db->rows[1];
        $this->assertSame( 'statute-seo/track-keywords', $row['ability'] );
        $this->assertSame( 'none', $row['object_type'] );
        $this->assertSame( '[]', $row['object_ids'], 'Keywords are not object IDs, so none are logged.' );
        $this->assertSame( 0, $row['credits'] );
        $this->assertSame( 30, $row['credit_estimate'] );
        $this->assertSame( 'success', $row['result'] );
    }

    /**
     * Statute Cloud's keyword limit refusal is answered and logged as a failed run.
     *
     * @return void
     */
    public function test_track_cloud_limit_refusal_is_logged(): void {
        $this->client->shouldReceive( 'track' )->once()->andReturn(
            new WP_Error(
                'api_error',
                'Limit',
                array(
                    'status' => 429,
                    'code'   => 'keyword_limit_reached',
                    'limit'  => 10,
                )
            )
        );

        $result = $this->call(
            'track-keywords',
            array(
                'keywords'    => array( 'law' ),
                'max_credits' => 30,
            ),
            $this->ranked()
        );

        $this->assertSame( 'keyword_limit_reached', $result->get_error_code(), $result->get_error_message() );
        $this->assertSame(
            array(
                'status' => 429,
                'limit'  => 10,
            ),
            $result->get_error_data()
        );
        $this->assertCount( 1, $this->db->rows );
        $this->assertSame( 'error', $this->db->rows[1]['result'] );
        $this->assertSame( 'keyword_limit_reached', $this->db->rows[1]['error_code'] );
    }
}
