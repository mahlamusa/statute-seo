<?php
/**
 * Tests for the ability registrar, the provider folder and the module wiring.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use RuntimeException;
use StatuteSeo\Abilities\AbilitiesModule;
use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\AbilityRegistrar;
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\Definitions\JobAbilities;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\ProviderDirectory;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Services\ModuleRegistry;
use WP_Error;

/**
 * Covers the module gate, the `statute_seo_abilities` filter, the arguments
 * given to `wp_register_ability()`, the category, provider discovery and the
 * module's hooks on and off.
 *
 * @covers \StatuteSeo\Abilities\AbilityRegistrar
 * @covers \StatuteSeo\Abilities\ProviderDirectory
 * @covers \StatuteSeo\Abilities\AbilitiesModule
 */
class AbilityRegistrarTest extends AbilitiesTestCase {

    /**
     * Arguments of each `wp_register_ability()` call, by name.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $registered = array();

    /**
     * Stub the core registration functions.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->registered = array();
        Functions\when( 'wp_register_ability' )->alias(
            function ( string $name, array $args ) {
                $this->registered[ $name ] = $args;
                return null;
            }
        );
    }

    /**
     * Registrar over providers.
     *
     * @param AbilityProvider[] $providers Providers.
     * @param JobRegistry       $jobs      Job registry.
     *
     * @return AbilityRegistrar Registrar.
     */
    private function registrar( array $providers, JobRegistry $jobs ): AbilityRegistrar {
        return new AbilityRegistrar(
            $providers,
            new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( null ) ) ), new AbilityLogRepository(), new JobRegistry() ),
            $jobs
        );
    }

    /**
     * Provider of a free ability and one gated by the Redirections module.
     *
     * @return AbilityProvider Provider.
     */
    private function provider(): AbilityProvider {
        return new class() implements AbilityProvider {
            /**
             * The abilities.
             *
             * @param JobRegistry $jobs Job registry.
             *
             * @return AbilityDefinition[] Definitions.
             */
            public function definitions( JobRegistry $jobs ): array {
                unset( $jobs );

                return array(
                    AbilityDefinitionTest::definition( 'statute-seo/free' )->with_job_type(
                        'free_job',
                        static function (): array {
                            return array( 'status' => 'complete' );
                        }
                    ),
                    AbilityDefinitionTest::definition( 'statute-seo/create-redirect' )->for_module( 'redirections' ),
                );
            }
        };
    }

    /**
     * Abilities of a module that is off are dropped before the filter sees them.
     *
     * @return void
     */
    public function test_module_gate(): void {
        $this->enable_modules( array( 'ai-agent-access' ) );
        $jobs = new JobRegistry();

        $names = array_map(
            static function ( AbilityDefinition $definition ): string {
                return $definition->name();
            },
            $this->registrar( array( $this->provider() ), $jobs )->definitions()
        );
        $this->assertSame( array( 'statute-seo/free' ), $names );

        $this->enable_modules( array( 'ai-agent-access', 'redirections' ) );
        $this->assertCount( 2, $this->registrar( array( $this->provider() ), $jobs )->definitions() );
    }

    /**
     * The filter can add an add-on ability and remove one; anything that is not a definition is ignored.
     *
     * @return void
     */
    public function test_filter_adds_and_removes(): void {
        $this->enable_modules( array( 'ai-agent-access', 'redirections' ) );
        Filters\expectApplied( AbilityRegistrar::FILTER )->once()->andReturnUsing(
            static function ( array $definitions ): array {
                $kept   = array_values(
                    array_filter(
                        $definitions,
                        static function ( AbilityDefinition $definition ): bool {
                            return 'statute-seo/create-redirect' !== $definition->name();
                        }
                    )
                );
                $kept[] = AbilityDefinitionTest::definition( 'statute-seo-pro/regex-redirect' );
                $kept[] = 'not a definition';

                return $kept;
            }
        );

        $this->registrar( array( $this->provider() ), new JobRegistry() )->register();

        $this->assertSame( array( 'statute-seo/free', 'statute-seo-pro/regex-redirect' ), array_keys( $this->registered ) );
        $this->assertSame( 'statute-seo', $this->registered['statute-seo-pro/regex-redirect']['category'] );
    }

    /**
     * Each ability is registered public for REST and MCP, with its annotations and wrapped callbacks.
     *
     * @return void
     */
    public function test_registration_arguments(): void {
        $jobs = new JobRegistry();
        $this->registrar( array( new JobAbilities() ), $jobs )->register();

        $args = $this->registered['statute-seo/get-job-status'];
        $this->assertSame( 'statute-seo', $args['category'] );
        $this->assertSame( 'Get job status', $args['label'] );
        $this->assertNotSame( '', $args['description'] );
        $this->assertTrue( $args['meta']['show_in_rest'] );
        $this->assertSame( array( 'public' => true ), $args['meta']['mcp'] );
        $this->assertSame( AbilityDefinition::READ, $args['meta']['annotations'] );
        $this->assertFalse( $args['input_schema']['additionalProperties'] );
        $this->assertSame( 'object', $args['output_schema']['type'] );

        // Core calls both callbacks without arguments when it sees no input schema.
        $this->assertTrue( $args['permission_callback']() );
        $this->assertSame( 'job_not_found', $args['execute_callback']( array( 'job_id' => 'x' ) )->get_error_code() );

        $job_id = $jobs->create( 'free_job', '1', 3 );
        $this->assertSame( 'module_inactive', $args['execute_callback']( array( 'job_id' => $job_id ) )->get_error_code() );
    }

    /**
     * Job types of registered definitions reach the registry.
     *
     * @return void
     */
    public function test_job_resolvers_reach_the_registry(): void {
        $this->enable_modules( array( 'ai-agent-access' ) );
        $jobs = new JobRegistry();
        $this->registrar( array( $this->provider(), new JobAbilities() ), $jobs )->register();

        $job_id = $jobs->create( 'free_job', '1', 3 );
        $jobs->remember_input( $job_id, array() );
        $output = $this->registered['statute-seo/get-job-status']['execute_callback']( array( 'job_id' => $job_id ) );

        $this->assertSame( 'complete', $output['status'] );
    }

    /**
     * Each job type reaches the registry with the permission check of the ability that starts it.
     *
     * @return void
     */
    public function test_job_types_carry_the_starting_permission(): void {
        $this->enable_modules( array( 'ai-agent-access' ) );
        $jobs     = new JobRegistry();
        $provider = new class() implements AbilityProvider {
            /**
             * The abilities.
             *
             * @param JobRegistry $jobs Job registry.
             *
             * @return AbilityDefinition[] Definitions.
             */
            public function definitions( JobRegistry $jobs ): array {
                unset( $jobs );

                return array(
                    ( new AbilityDefinition(
                        'statute-seo/start-thing',
                        'Start thing',
                        'Starts a thing.',
                        array(
                            'type'       => 'object',
                            'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
                        ),
                        array( 'type' => 'object' ),
                        AbilityDefinition::WRITE,
                        static function ( array $input ): bool {
                            return current_user_can( 'edit_post_' . ( $input['post_id'] ?? 0 ) );
                        },
                        static function (): AbilityOutcome {
                            return AbilityOutcome::of( array() );
                        }
                    ) )->with_job_type(
                        'thing',
                        static function (): array {
                            return array( 'status' => 'complete' );
                        }
                    ),
                );
            }
        };
        $this->registrar( array( $provider, new JobAbilities() ), $jobs )->register();
        $status = $this->registered['statute-seo/get-job-status']['execute_callback'];

        $job_id = $jobs->create( 'thing', '1', 3 );
        $jobs->remember_input( $job_id, array( 'post_id' => '7' ) );
        $this->caps[] = 'edit_post_7';
        $this->assertSame( 'complete', $status( array( 'job_id' => $job_id ) )['status'] );

        $this->caps = array( 'read' );
        $this->assertSame( 'job_not_found', $status( array( 'job_id' => $job_id ) )->get_error_code() );
    }

    /**
     * A starting permission check that throws or answers an error hides the job.
     *
     * @return void
     */
    public function test_job_status_fails_closed_when_the_starting_permission_fails(): void {
        $this->enable_modules( array( 'ai-agent-access' ) );
        $jobs     = new JobRegistry();
        $provider = new class() implements AbilityProvider {
            /**
             * The abilities.
             *
             * @param JobRegistry $jobs Job registry.
             *
             * @return AbilityDefinition[] Definitions.
             */
            public function definitions( JobRegistry $jobs ): array {
                unset( $jobs );

                $definitions = array();
                foreach ( array(
                    'throws' => static function (): bool {
                        throw new RuntimeException( 'Permission boom.' );
                    },
                    'errors' => static function (): WP_Error {
                        return new WP_Error( 'denied', 'Denied.' );
                    },
                ) as $type => $permission ) {
                    $definitions[] = ( new AbilityDefinition(
                        'statute-seo/start-' . $type,
                        'Start',
                        'Starts a thing.',
                        array( 'type' => 'object' ),
                        array( 'type' => 'object' ),
                        AbilityDefinition::WRITE,
                        $permission,
                        static function (): AbilityOutcome {
                            return AbilityOutcome::of( array() );
                        }
                    ) )->with_job_type(
                        $type,
                        static function (): array {
                            return array( 'status' => 'complete' );
                        }
                    );
                }

                return $definitions;
            }
        };
        $this->registrar( array( $provider, new JobAbilities() ), $jobs )->register();
        $status = $this->registered['statute-seo/get-job-status']['execute_callback'];

        foreach ( array( 'throws', 'errors' ) as $type ) {
            $job_id = $jobs->create( $type, '1', 3 );
            $jobs->remember_input( $job_id, array() );
            $this->assertSame( 'job_not_found', $status( array( 'job_id' => $job_id ) )->get_error_code(), $type );
        }
    }

    /**
     * The category is registered with a label and description and no site data.
     *
     * @return void
     */
    public function test_category(): void {
        Functions\expect( 'wp_register_ability_category' )->once()->with( 'statute-seo', Mockery::on( 'is_array' ) );

        $this->registrar( array(), new JobRegistry() )->register_category();

        $this->addToAssertionCount( 1 );
    }

    /**
     * The provider folder yields the job abilities provider.
     *
     * @return void
     */
    public function test_provider_directory_finds_providers(): void {
        $classes = array_map( 'get_class', ProviderDirectory::plugin()->providers() );

        $this->assertContains( JobAbilities::class, $classes );
        $this->assertSame( array(), ( new ProviderDirectory( __DIR__ . '/missing' ) )->providers() );
    }

    /**
     * The module is on by default and registers the category and abilities hooks plus the log.
     *
     * @return void
     */
    public function test_module_on_registers_ability_hooks(): void {
        $this->assertContains( AbilitiesModule::SLUG, ModuleRegistry::DEFAULT_ENABLED );
        $this->assertTrue( ModuleRegistry::is_enabled( AbilitiesModule::SLUG ) );
        $this->assertSame( AbilitiesModule::DOCS_URL, ModuleRegistry::get_definitions()[ AbilitiesModule::SLUG ]['docs_url'] );

        Actions\expectAdded( 'wp_abilities_api_categories_init' )->once();
        Actions\expectAdded( 'wp_abilities_api_init' )->once();
        Actions\expectAdded( 'rest_api_init' )->once();
        Actions\expectAdded( 'statute_seo_ability_log_prune' )->once();
        Filters\expectAdded( 'wp_privacy_personal_data_exporters' )->twice();
        Filters\expectAdded( 'wp_privacy_personal_data_erasers' )->twice();

        ( new AbilitiesModule() )->register_hooks();
    }

    /**
     * Switched off, no ability is registered but the log, its privacy tools and the prune stay.
     *
     * @return void
     */
    public function test_module_off_keeps_only_the_log(): void {
        $this->enable_modules( array( 'sitemap' ) );

        Actions\expectAdded( 'wp_abilities_api_categories_init' )->never();
        Actions\expectAdded( 'wp_abilities_api_init' )->never();
        Actions\expectAdded( 'rest_api_init' )->once();
        Actions\expectAdded( 'statute_seo_ability_log_prune' )->once();
        Filters\expectAdded( 'wp_privacy_personal_data_exporters' )->twice();
        Filters\expectAdded( 'wp_privacy_personal_data_erasers' )->twice();

        $this->assertFalse( ModuleRegistry::is_enabled( AbilitiesModule::SLUG ) );
        ( new AbilitiesModule() )->register_hooks();
    }
}
