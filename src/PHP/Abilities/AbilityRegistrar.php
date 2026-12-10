<?php
/**
 * Registers the Statute SEO abilities with WordPress.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the ability definitions and registers them with the core
 * Abilities API, in the `statute-seo` category.
 *
 * How to add abilities (the post SEO, site health and audits, redirects and
 * 404s, search data, research and Statute Cloud AI features each do this):
 *
 * 1. Add a class to `src/PHP/Abilities/Definitions/` that implements
 *    {@see AbilityProvider} and has a constructor without required
 *    arguments. {@see ProviderDirectory} finds it; no other file changes.
 * 2. Return one {@see AbilityDefinition} per ability from `definitions()`.
 *    Gate it with `for_module()`, name its log object type with
 *    `with_object_type()`, add guards with `with_guard()`, a credit estimator
 *    with `spends_credits()` and job types with `with_job_type()`.
 * 3. Make the execute callback call a service and return an
 *    {@see AbilityOutcome} or an error from
 *    {@see Support\AbilityError}. {@see AbilityRunner} applies the guards,
 *    the credit guard and the agent log around it.
 *
 * On `wp_abilities_api_init` the registrar:
 *
 * 1. collects the definitions of every provider;
 * 2. drops those whose module is off;
 * 3. applies the `statute_seo_abilities` filter, where add-ons such as
 *    Statute SEO Pro add `statute-seo-pro/*` definitions to the same
 *    category, or remove ones;
 * 4. hands the job types of the remaining definitions to the
 *    {@see JobRegistry}, each with the permission check of the ability that
 *    starts it;
 * 5. registers each with `wp_register_ability()`: label, description,
 *    category, schemas, the permission and execute callbacks through
 *    {@see AbilityRunner}, and `meta` with the annotations,
 *    `show_in_rest => true` and `mcp.public => true` so the MCP Adapter
 *    exposes it.
 *
 * Registration reads module state from the settings option only and runs no
 * database query of its own.
 *
 * @since 1.0.0
 */
class AbilityRegistrar {

    /**
     * Ability category slug.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CATEGORY = 'statute-seo';

    /**
     * Filter applied to the definitions before they are registered.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FILTER = 'statute_seo_abilities';

    /**
     * Ability providers.
     *
     * @since 1.0.0
     *
     * @var AbilityProvider[]
     */
    private array $providers;

    /**
     * Runner every ability goes through.
     *
     * @since 1.0.0
     *
     * @var AbilityRunner
     */
    private AbilityRunner $runner;

    /**
     * Job registry.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param AbilityProvider[] $providers Ability providers.
     * @param AbilityRunner     $runner    Runner every ability goes through.
     * @param JobRegistry       $jobs      Job registry shared with the providers.
     */
    public function __construct( array $providers, AbilityRunner $runner, JobRegistry $jobs ) {
        $this->providers = $providers;
        $this->runner    = $runner;
        $this->jobs      = $jobs;
    }

    /**
     * Register the `statute-seo` category.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_category(): void {
        wp_register_ability_category(
            self::CATEGORY,
            array(
                'label'       => __( 'Statute SEO', 'statute-seo' ),
                'description' => __( 'Read and improve the SEO of this WordPress site: post SEO, site health and audits, redirects and 404s, search data, research and Statute Cloud AI tools.', 'statute-seo' ),
            )
        );
    }

    /**
     * Register every definition that survives the module gate and the filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register(): void {
        $runner = $this->runner;
        foreach ( $this->definitions() as $definition ) {
            foreach ( $definition->job_resolvers() as $type => $resolver ) {
                $this->jobs->add_resolver(
                    $type,
                    $resolver,
                    static function ( array $input ) use ( $runner, $definition ): bool {
                        return true === $runner->permit( $definition, $input );
                    }
                );
            }

            wp_register_ability(
                $definition->name(),
                array(
                    'label'               => $definition->label(),
                    'description'         => $definition->description(),
                    'category'            => self::CATEGORY,
                    'input_schema'        => $definition->input_schema(),
                    'output_schema'       => $definition->output_schema(),
                    'permission_callback' => static function ( $input = null ) use ( $runner, $definition ) {
                        return $runner->permit( $definition, $input );
                    },
                    'execute_callback'    => static function ( $input = null ) use ( $runner, $definition ) {
                        return $runner->run( $definition, $input );
                    },
                    'meta'                => array(
                        'annotations'  => $definition->annotations(),
                        'show_in_rest' => true,
                        'mcp'          => array( 'public' => true ),
                    ),
                )
            );
        }
    }

    /**
     * The definitions to register.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition[] Definitions whose module is on, after the filter.
     */
    public function definitions(): array {
        $definitions = array();
        foreach ( $this->providers as $provider ) {
            foreach ( $provider->definitions( $this->jobs ) as $definition ) {
                if ( '' === $definition->module() || ModuleRegistry::is_enabled( $definition->module() ) ) {
                    $definitions[] = $definition;
                }
            }
        }

        /**
         * Filters the Statute SEO abilities before they are registered.
         *
         * Add an {@see AbilityDefinition} to register another ability in the
         * `statute-seo` category (Statute SEO Pro adds `statute-seo-pro/*`
         * ones), or remove one so it is not registered. Definitions whose
         * module is off are already gone. Anything that is not a definition
         * is ignored.
         *
         * @since 1.0.0
         *
         * @param AbilityDefinition[] $definitions Definitions to register.
         */
        $filtered = apply_filters( self::FILTER, $definitions ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER is statute_seo_abilities, which carries the prefix.

        return array_values(
            array_filter(
                (array) $filtered,
                static function ( $definition ): bool {
                    return $definition instanceof AbilityDefinition;
                }
            )
        );
    }
}
