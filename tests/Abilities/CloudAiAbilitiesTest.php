<?php
/**
 * Tests for the AI fix abilities.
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
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\CloudAi\AiFixJobStatus;
use StatuteSeo\Abilities\CloudAi\AiFixService;
use StatuteSeo\Abilities\CloudAi\CreditBalance;
use StatuteSeo\Abilities\Definitions\CloudAiAbilities;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use WP_Error;
use WP_Post;

/**
 * Covers the four definitions (names, annotations, module gate, schemas,
 * job types), their permissions, the worst-case estimates and spec user
 * story 3 through the runner with a mocked cloud and a mocked AI fix
 * service: refusals and dry runs never reach the service and are not
 * logged; an accepted run is logged once.
 *
 * @covers \StatuteSeo\Abilities\Definitions\CloudAiAbilities
 * @covers \StatuteSeo\Abilities\CloudAi\AiFixEstimates
 * @covers \StatuteSeo\Abilities\CloudAi\CreditBalance
 */
class CloudAiAbilitiesTest extends AbilitiesTestCase {

    /**
     * Mocked AI fix service.
     *
     * @var AiFixService&MockInterface
     */
    private $fixes;

    /**
     * Alt text by attachment ID.
     *
     * @var array<int, string>
     */
    private array $alt = array();

    /**
     * Set up the post and attachment stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->fixes = Mockery::mock( AiFixService::class );
        $this->alt   = array();

        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                if ( (int) $id > 900 ) {
                    return null;
                }
                $post            = new WP_Post();
                $post->ID        = (int) $id;
                $post->post_type = (int) $id >= 500 ? 'attachment' : 'post';

                return $post;
            }
        );
        Functions\when( 'get_post_type' )->alias(
            static function ( $id ) {
                if ( (int) $id > 900 ) {
                    return false;
                }

                return (int) $id >= 500 ? 'attachment' : 'post';
            }
        );
        Functions\when( 'wp_attachment_is_image' )->alias(
            static function ( $id ): bool {
                return (int) $id < 800;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key = '' ) {
                return '_wp_attachment_image_alt' === $key ? ( $this->alt[ (int) $id ] ?? '' ) : '';
            }
        );
    }

    /**
     * The provider's definitions keyed by name.
     *
     * @param CloudRequirement|null $cloud Statute Cloud check for the balance report.
     *
     * @return array<string, AbilityDefinition> Definitions.
     */
    private function definitions( ?CloudRequirement $cloud = null ): array {
        $balance     = new CreditBalance( $cloud ?? new CloudRequirement( $this->cloud( $this->account() ) ) );
        $definitions = array();
        foreach ( ( new CloudAiAbilities( $this->fixes, $balance ) )->definitions( new JobRegistry() ) as $definition ) {
            $definitions[ $definition->name() ] = $definition;
        }

        return $definitions;
    }

    /**
     * Runner over a cloud answering an account and the fake log table.
     *
     * @param array<string, mixed>|null $account Account response, or null when not connected.
     *
     * @return AbilityRunner Runner.
     */
    private function runner( ?array $account ): AbilityRunner {
        return new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( $account ) ) ), new AbilityLogRepository() );
    }

    /**
     * An account response with the prices of the AI fixes.
     *
     * @param array<string, mixed> $pricing Prices to change.
     * @param int                  $balance Credit balance.
     *
     * @return array<string, mixed> Account response.
     */
    private function priced( array $pricing = array(), int $balance = 500 ): array {
        return array(
            'billing' => array(
                'plan'           => 'free',
                'credit_balance' => $balance,
            ),
            'pricing' => $pricing + array(
                'actions'  => array(
                    'generate_meta' => 1,
                    'image_alt'     => 1,
                ),
                'optimize' => array(
                    'base'       => 2,
                    'per_metric' => 1,
                    'max'        => 10,
                ),
            ),
        );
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
        return $this->runner( $account )->run( $this->definitions()[ 'statute-seo/' . $name ], $input );
    }

    /**
     * Each ability is registered with no module gate, the right annotations and job types.
     *
     * @return void
     */
    public function test_definitions(): void {
        $definitions = $this->definitions();

        $this->assertSame( array( 'statute-seo/get-credit-balance', 'statute-seo/generate-titles-descriptions', 'statute-seo/optimize-posts', 'statute-seo/generate-alt-text' ), array_keys( $definitions ) );
        foreach ( $definitions as $definition ) {
            $this->assertSame( '', $definition->module() );
        }

        $balance = $definitions['statute-seo/get-credit-balance'];
        $this->assertTrue( $balance->is_readonly() );
        $this->assertFalse( $balance->spends() );

        $types = array(
            'statute-seo/generate-titles-descriptions' => AiFixJobStatus::META,
            'statute-seo/optimize-posts'               => AiFixJobStatus::OPTIMIZE,
            'statute-seo/generate-alt-text'            => AiFixJobStatus::ALT_TEXT,
        );
        foreach ( $types as $name => $type ) {
            $definition = $definitions[ $name ];
            $this->assertSame( AbilityDefinition::WRITE, $definition->annotations() );
            $this->assertTrue( $definition->spends() );
            $this->assertSame( 'post', $definition->object_type() );
            $this->assertSame( array( $type ), array_keys( $definition->job_resolvers() ) );
            $this->assertContains( 'max_credits', $definition->input_schema()['required'] );
            $this->assertArrayHasKey( 'dry_run', $definition->input_schema()['properties'] );
            $this->assertFalse( $definition->input_schema()['additionalProperties'] );
        }

        $this->assertSame( 50, $definitions['statute-seo/optimize-posts']->input_schema()['properties']['post_ids']['maxItems'] );
        $this->assertSame( 50, $definitions['statute-seo/generate-alt-text']->input_schema()['properties']['attachment_ids']['maxItems'] );
    }

    /**
     * Permissions match the REST routes: edit_posts, the optimizer capability or manage_options, upload_files.
     *
     * @return void
     */
    public function test_permissions(): void {
        $runner      = $this->runner( $this->priced() );
        $definitions = $this->definitions();
        $expected    = array(
            'get-credit-balance'           => array( 'edit_posts' ),
            'generate-titles-descriptions' => array( 'statute_seo_optimizer', 'manage_options' ),
            'optimize-posts'               => array( 'statute_seo_optimizer', 'manage_options' ),
            'generate-alt-text'            => array( 'upload_files' ),
        );

        foreach ( $expected as $name => $caps ) {
            $this->caps = array( 'read' );
            $this->assertFalse( $runner->permit( $definitions[ 'statute-seo/' . $name ], array() ), $name . ' denied' );
            foreach ( $caps as $cap ) {
                $this->caps = array( 'read', $cap );
                $this->assertTrue( $runner->permit( $definitions[ 'statute-seo/' . $name ], array() ), $name . ' allowed with ' . $cap );
            }
        }
    }

    /**
     * Spec user story 3: Optimize on 20 posts costs at most 200; a budget of 150 is refused with the estimate and balance.
     *
     * @return void
     */
    public function test_optimize_budget_refused_and_nothing_runs(): void {
        $this->fixes->shouldNotReceive( 'optimize' );

        $result = $this->call(
            'optimize-posts',
            array(
                'post_ids'    => range( 1, 20 ),
                'max_credits' => 150,
            ),
            $this->priced()
        );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'credit_budget_exceeded', $result->get_error_code() );
        $this->assertSame( 200, $result->get_error_data()['estimate'] );
        $this->assertSame( 500, $result->get_error_data()['balance'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Spec user story 3: a budget of 300 over the ceiling of 50 is refused by the ceiling.
     *
     * @return void
     */
    public function test_optimize_ceiling_refused(): void {
        $this->fixes->shouldNotReceive( 'optimize' );

        $result = $this->call(
            'optimize-posts',
            array(
                'post_ids'    => range( 1, 20 ),
                'max_credits' => 300,
            ),
            $this->priced()
        );

        $this->assertSame( 'credit_ceiling_exceeded', $result->get_error_code() );
        $this->assertSame( 200, $result->get_error_data()['estimate'] );
        $this->assertSame( 50, $result->get_error_data()['ceiling'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Spec user story 3: a dry run answers the estimate without running or logging.
     *
     * @return void
     */
    public function test_optimize_dry_run(): void {
        $this->fixes->shouldNotReceive( 'optimize' );
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;

        $result = $this->call(
            'optimize-posts',
            array(
                'post_ids'    => range( 1, 20 ),
                'max_credits' => 300,
                'dry_run'     => true,
            ),
            $this->priced()
        );

        $this->assertSame(
            array(
                'dry_run'     => true,
                'estimate'    => 200,
                'max_credits' => 300,
                'ceiling'     => 500,
                'balance'     => 500,
            ),
            $result
        );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Titles and descriptions cost the per-post price times the posts.
     *
     * @return void
     */
    public function test_titles_estimate(): void {
        $result = $this->call(
            'generate-titles-descriptions',
            array(
                'post_ids'    => array( 1, 2, 3 ),
                'max_credits' => 10,
                'dry_run'     => true,
            ),
            $this->priced( array( 'actions' => array( 'generate_meta' => 2 ) ) )
        );

        $this->assertSame( 6, $result['estimate'] );
    }

    /**
     * Alt text costs the per-image price times the images without alt text.
     *
     * @return void
     */
    public function test_alt_text_estimate_counts_images_without_alt(): void {
        $this->alt[501] = 'A cat';

        $result = $this->call(
            'generate-alt-text',
            array(
                'attachment_ids' => array( 500, 501, 502 ),
                'max_credits'    => 10,
                'dry_run'        => true,
            ),
            $this->priced()
        );

        $this->assertSame( 2, $result['estimate'] );
    }

    /**
     * A price the cloud does not report refuses with pricing_unavailable, for each fix.
     *
     * @return void
     */
    public function test_missing_price_refused(): void {
        $account = $this->priced(
            array(
                'actions'  => array(),
                'optimize' => null,
            )
        );
        $calls   = array(
            'generate-titles-descriptions' => array( 'post_ids' => array( 1 ) ),
            'optimize-posts'               => array( 'post_ids' => array( 1 ) ),
            'generate-alt-text'            => array( 'attachment_ids' => array( 500 ) ),
        );

        foreach ( $calls as $name => $input ) {
            $result = $this->call( $name, $input + array( 'max_credits' => 50 ), $account );
            $this->assertSame( 'pricing_unavailable', $result->get_error_code(), $name );
        }
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * Not connected answers not_connected with the connect URL, for the fixes and the balance.
     *
     * @return void
     */
    public function test_not_connected(): void {
        $result = $this->call(
            'optimize-posts',
            array(
                'post_ids'    => array( 1 ),
                'max_credits' => 50,
            ),
            null
        );
        $this->assertSame( 'not_connected', $result->get_error_code() );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai', $result->get_error_data()['connect_url'] );

        $balance = $this->runner( null )->run( $this->definitions( new CloudRequirement( $this->cloud( null ) ) )['statute-seo/get-credit-balance'], array() );
        $this->assertSame( 'not_connected', $balance->get_error_code() );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai', $balance->get_error_data()['connect_url'] );
        $this->assertCount( 0, $this->db->rows );
    }

    /**
     * A missing ID is priced and passed on like one the user cannot edit: no not_found tells whether it exists.
     *
     * The services skip it at no cost, as they skip posts and images the user cannot edit.
     *
     * @return void
     */
    public function test_missing_ids_are_not_revealed(): void {
        $titles = array(
            'post_ids'    => array( 1, 999 ),
            'max_credits' => 50,
        );
        $images = array(
            'attachment_ids' => array( 500, 850, 3, 999 ),
            'max_credits'    => 50,
        );

        $this->assertSame( 2, $this->call( 'generate-titles-descriptions', $titles + array( 'dry_run' => true ), $this->priced() )['estimate'] );
        $this->assertSame( 20, $this->call( 'optimize-posts', array( 'dry_run' => true ) + $titles, $this->priced() )['estimate'] );
        $this->assertSame( 4, $this->call( 'generate-alt-text', $images + array( 'dry_run' => true ), $this->priced() )['estimate'] );

        $this->fixes->shouldReceive( 'titles_descriptions' )->once()->with( $titles )->andReturn( AbilityOutcome::of( array( 'job_id' => 'job-1' ) ) );
        $this->fixes->shouldReceive( 'alt_text' )->once()->with( $images )->andReturn( AbilityOutcome::of( array( 'job_id' => 'job-2' ) ) );

        $this->assertSame( array( 'job_id' => 'job-1' ), $this->call( 'generate-titles-descriptions', $titles, $this->priced() ) );
        $this->assertSame( array( 'job_id' => 'job-2' ), $this->call( 'generate-alt-text', $images, $this->priced() ) );
    }

    /**
     * An accepted run calls the service with the input and is logged once with its job.
     *
     * @return void
     */
    public function test_accepted_run_is_logged(): void {
        $input = array(
            'post_ids'    => array( 1, 2 ),
            'max_credits' => 2,
        );
        $this->fixes->shouldReceive( 'titles_descriptions' )->once()->with( $input )->andReturn(
            AbilityOutcome::of( array( 'job_id' => 'job-1' ) )->with_object_ids( array( 1, 2 ) )->with_job_id( 'job-1' )
        );

        $result = $this->call( 'generate-titles-descriptions', $input, $this->priced() );

        $this->assertSame( array( 'job_id' => 'job-1' ), $result );
        $this->assertCount( 1, $this->db->rows );
        $row = $this->db->rows[1];
        $this->assertSame( 'statute-seo/generate-titles-descriptions', $row['ability'] );
        $this->assertSame( 'post', $row['object_type'] );
        $this->assertSame( '[1,2]', $row['object_ids'] );
        $this->assertSame( 0, $row['credits'] );
        $this->assertSame( 'job-1', $row['job_id'] );
    }

    /**
     * The balance reports the plan, balance and prices, is not logged, and matches its output schema.
     *
     * @return void
     */
    public function test_credit_balance(): void {
        $definition = $this->definitions( new CloudRequirement( $this->cloud( $this->priced() ) ) )['statute-seo/get-credit-balance'];

        $result = $this->runner( $this->priced() )->run( $definition, array() );

        $this->assertTrue( $result['connected'] );
        $this->assertSame( 'free', $result['plan'] );
        $this->assertSame( 500, $result['credit_balance'] );
        $this->assertSame(
            array(
                'generate_meta' => 1,
                'image_alt'     => 1,
            ),
            $result['prices']['actions']
        );
        $this->assertSame( 10, $result['prices']['optimize']['max'] );
        $this->assertSame( $definition->output_schema()['required'], array_keys( $result ) );
        $this->assertCount( 0, $this->db->rows );
    }
}
