<?php
/**
 * Description of one Statute SEO ability.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use Closure;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Value object describing one ability: what {@see AbilityRegistrar} hands to
 * `wp_register_ability()` and what {@see AbilityRunner} needs to run it.
 *
 * Built by the `Definitions/*` providers (the job status ability here; post
 * SEO, site health and audits, redirects and indexing, settings, the AI tools
 * and search data in the feature providers) and by add-ons through the
 * `statute_seo_abilities` filter. A definition only describes: its callbacks
 * call services.
 *
 * Required at construction: the full name (`statute-seo/<name>`, or another
 * namespace such as `statute-seo-pro/<name>`), label, description, input and
 * output schemas, annotations (use {@see self::READ}, {@see self::WRITE} or
 * {@see self::DESTRUCTIVE}, or the same keys), the permission callback and
 * the execute callback. Labels, descriptions and schemas are listed to every
 * user with the `read` capability, so they never contain site data or
 * secrets.
 *
 * - The permission callback receives the input array and returns true,
 *   false or a `WP_Error`. Use the same check as the REST route.
 * - The execute callback receives the input array and returns an
 *   {@see AbilityOutcome} or a `WP_Error` (build it with
 *   {@see Support\AbilityError}).
 * - {@see AbilityRunner} casts the input to the types of the input schema
 *   before the permission callback, the guards, the credit guard and the
 *   execute callback get it, so an integer or boolean sent as a string (a
 *   query string, or an agent that quotes values) arrives as an integer or
 *   boolean. Declare a `type` for every property.
 *
 * Optional parts are added with the `with_*`, `for_module` and
 * `spends_credits` methods, each returning a changed copy:
 *
 * - {@see self::for_module()}: register only while that module is on.
 * - {@see self::with_object_type()}: the object type the agent log records.
 * - {@see self::with_guard()}: a check run before the credit guard, such as
 *   a confirmation or forbidden-setting check; a refusal is not logged.
 *   Checks that the objects in the input exist and have the right type
 *   belong here too, so a call naming a missing object is refused before
 *   any credit check and is not logged as a run.
 * - {@see self::spends_credits()}: the worst-case credit estimator and the
 *   Statute Cloud action of its plan gate. `max_credits` and `dry_run` are
 *   then added to the input schema and the dry run answer to the output
 *   schema, and {@see Support\CreditGuard} runs before the callback.
 * - {@see self::with_ceiling_message()}: the message of a refusal by the
 *   site ceiling, when the shared one cannot say how to ask for less work.
 * - {@see self::with_job_type()}: a job type this ability starts and the
 *   resolver `get-job-status` uses to report it.
 *
 * @since 1.0.0
 */
final class AbilityDefinition {

    /**
     * Annotations of an ability that only reads.
     *
     * @since 1.0.0
     *
     * @var array{readonly: bool, destructive: bool, idempotent: bool}
     */
    public const READ = array(
        'readonly'    => true,
        'destructive' => false,
        'idempotent'  => true,
    );

    /**
     * Annotations of an ability that writes without removing anything.
     *
     * @since 1.0.0
     *
     * @var array{readonly: bool, destructive: bool, idempotent: bool}
     */
    public const WRITE = array(
        'readonly'    => false,
        'destructive' => false,
        'idempotent'  => false,
    );

    /**
     * Annotations of an ability that may remove or overwrite.
     *
     * @since 1.0.0
     *
     * @var array{readonly: bool, destructive: bool, idempotent: bool}
     */
    public const DESTRUCTIVE = array(
        'readonly'    => false,
        'destructive' => true,
        'idempotent'  => false,
    );

    /**
     * Object types the agent log knows.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const OBJECT_TYPES = array( 'post', 'term', 'user', 'redirect', 'setting', 'job', 'none' );

    /**
     * Full ability name.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $name;

    /**
     * Label.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $label;

    /**
     * Description for agents.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $description;

    /**
     * JSON Schema of the input.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $input_schema;

    /**
     * JSON Schema of the output.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $output_schema;

    /**
     * Annotations.
     *
     * @since 1.0.0
     *
     * @var array{readonly: bool, destructive: bool, idempotent: bool}
     */
    private array $annotations;

    /**
     * Permission callback.
     *
     * @since 1.0.0
     *
     * @var Closure
     */
    private Closure $permission;

    /**
     * Execute callback.
     *
     * @since 1.0.0
     *
     * @var Closure
     */
    private Closure $execute;

    /**
     * Module slug the ability needs, or an empty string.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $module = '';

    /**
     * Object type the agent log records.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $object_type = 'none';

    /**
     * Checks run before the credit guard.
     *
     * @since 1.0.0
     *
     * @var Closure[]
     */
    private array $guards = array();

    /**
     * Worst-case credit estimator, or null when the ability is free.
     *
     * @since 1.0.0
     *
     * @var Closure|null
     */
    private ?Closure $credit_estimator = null;

    /**
     * Statute Cloud action whose plan gate applies, or an empty string; or a
     * callable that picks it from the input.
     *
     * @since 1.0.0
     *
     * @var string|Closure
     */
    private $plan_action = '';

    /**
     * Message of a `credit_ceiling_exceeded` refusal, or an empty string for the shared one.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $ceiling_message = '';

    /**
     * Job status resolvers by job type.
     *
     * @since 1.0.0
     *
     * @var array<string, Closure>
     */
    private array $job_resolvers = array();

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string               $name          Full name, `namespace/name`, lowercase letters, digits and dashes.
     * @param string               $label         Label.
     * @param string               $description   Description written for an AI agent.
     * @param array<string, mixed> $input_schema  JSON Schema of the input, an object.
     * @param array<string, mixed> $output_schema JSON Schema of the output.
     * @param array<string, mixed> $annotations   `readonly`, `destructive` and `idempotent`, each a boolean.
     * @param callable             $permission    Permission callback, given the input array.
     * @param callable             $execute       Execute callback, given the input array.
     *
     * @throws InvalidArgumentException When the name, schema or annotations are malformed.
     */
    public function __construct( string $name, string $label, string $description, array $input_schema, array $output_schema, array $annotations, callable $permission, callable $execute ) {
        if ( ! preg_match( '#^[a-z0-9]+(?:-[a-z0-9]+)*/[a-z0-9]+(?:-[a-z0-9]+)*$#', $name ) ) {
            throw new InvalidArgumentException( sprintf( 'Ability name %s must be namespace/name in lowercase letters, digits and dashes.', $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer message, never shown.
        }
        if ( 'object' !== ( $input_schema['type'] ?? null ) ) {
            throw new InvalidArgumentException( sprintf( 'The input schema of %s must be an object.', $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer message, never shown.
        }
        foreach ( array_keys( self::READ ) as $key ) {
            if ( ! isset( $annotations[ $key ] ) || ! is_bool( $annotations[ $key ] ) ) {
                throw new InvalidArgumentException( sprintf( 'The annotation %1$s of %2$s must be a boolean.', $key, $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer message, never shown.
            }
        }

        $this->name          = $name;
        $this->label         = $label;
        $this->description   = $description;
        $this->input_schema  = $input_schema;
        $this->output_schema = $output_schema;
        $this->annotations   = array(
            'readonly'    => $annotations['readonly'],
            'destructive' => $annotations['destructive'],
            'idempotent'  => $annotations['idempotent'],
        );
        $this->permission    = Closure::fromCallable( $permission );
        $this->execute       = Closure::fromCallable( $execute );
    }

    /**
     * A copy registered only while a module is on.
     *
     * @since 1.0.0
     *
     * @param string $module Module slug from the module registry.
     *
     * @return self Changed copy.
     */
    public function for_module( string $module ): self {
        $copy         = clone $this;
        $copy->module = $module;

        return $copy;
    }

    /**
     * A copy whose log rows record an object type.
     *
     * @since 1.0.0
     *
     * @param string $object_type One of {@see self::OBJECT_TYPES}.
     *
     * @return self Changed copy.
     * @throws InvalidArgumentException When the type is not one the log knows.
     */
    public function with_object_type( string $object_type ): self {
        if ( ! in_array( $object_type, self::OBJECT_TYPES, true ) ) {
            throw new InvalidArgumentException( sprintf( 'Unknown object type %s.', $object_type ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer message, never shown.
        }

        $copy              = clone $this;
        $copy->object_type = $object_type;

        return $copy;
    }

    /**
     * A copy with one more check run before the credit guard.
     *
     * @since 1.0.0
     *
     * @param callable $guard Given the input array; returns null to go on or a `WP_Error` to refuse.
     *
     * @return self Changed copy.
     */
    public function with_guard( callable $guard ): self {
        $copy           = clone $this;
        $copy->guards[] = Closure::fromCallable( $guard );

        return $copy;
    }

    /**
     * A copy that spends Statute Cloud credits.
     *
     * @since 1.0.0
     *
     * @param callable        $estimator   Given the input array and the Statute Cloud context; returns the worst-case credits, or null when the prices it needs are unknown.
     * @param string|callable $plan_action Statute Cloud action whose minimum plan (`pricing.required_plans`) applies, or an empty string;
     *                                     or, when the action depends on the input, a callable given the input array that returns it.
     *                                     A string is always an action name, never a function name.
     *
     * @return self Changed copy.
     */
    public function spends_credits( callable $estimator, $plan_action ): self {
        $copy                   = clone $this;
        $copy->credit_estimator = Closure::fromCallable( $estimator );
        $copy->plan_action      = is_string( $plan_action ) ? $plan_action : Closure::fromCallable( $plan_action );

        return $copy;
    }

    /**
     * A copy whose refusals by the site ceiling carry its own message.
     *
     * @since 1.0.0
     *
     * @param string $message Translated message telling the agent how to fit the call under the ceiling.
     *
     * @return self Changed copy.
     */
    public function with_ceiling_message( string $message ): self {
        $copy                  = clone $this;
        $copy->ceiling_message = $message;

        return $copy;
    }

    /**
     * A copy that starts jobs of a type.
     *
     * @since 1.0.0
     *
     * @param string   $type     Job type, lowercase letters, digits and underscores.
     * @param callable $resolver Given the job record from {@see Support\JobRegistry}; returns `status`, and optionally `progress` and `result`, or a `WP_Error`.
     *
     * @return self Changed copy.
     */
    public function with_job_type( string $type, callable $resolver ): self {
        $copy                         = clone $this;
        $copy->job_resolvers[ $type ] = Closure::fromCallable( $resolver );

        return $copy;
    }

    /**
     * Full name.
     *
     * @since 1.0.0
     *
     * @return string Name.
     */
    public function name(): string {
        return $this->name;
    }

    /**
     * Label.
     *
     * @since 1.0.0
     *
     * @return string Label.
     */
    public function label(): string {
        return $this->label;
    }

    /**
     * Description.
     *
     * @since 1.0.0
     *
     * @return string Description.
     */
    public function description(): string {
        return $this->description;
    }

    /**
     * The input schema as registered.
     *
     * Unknown properties are refused unless the definition allows them. An
     * input with no required property defaults to an empty object, so the
     * ability can be called without input. An ability that spends credits
     * also takes `max_credits` (required) and `dry_run`.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> JSON Schema.
     */
    public function input_schema(): array {
        $schema = $this->input_schema + array( 'additionalProperties' => false );
        if ( ! $this->spends() ) {
            // WordPress validates a call made without input as null, which an object schema refuses.
            return empty( $schema['required'] ) ? $schema + array( 'default' => array() ) : $schema;
        }

        $schema['properties'] = ( $schema['properties'] ?? array() ) + array(
            'max_credits' => array(
                'type'        => 'integer',
                'minimum'     => 0,
                'description' => __( 'The most credits you allow this call to spend. The call is refused, and nothing is charged, when its worst-case cost is higher.', 'statute-seo' ),
            ),
            'dry_run'     => array(
                'type'        => 'boolean',
                'default'     => false,
                'description' => __( 'When true, nothing runs: the answer is the worst-case cost and the balance.', 'statute-seo' ),
            ),
        );
        $schema['required']   = array_values( array_unique( array_merge( $schema['required'] ?? array(), array( 'max_credits' ) ) ) );

        return $schema;
    }

    /**
     * The output schema as registered.
     *
     * An ability that spends credits may also answer a dry run.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> JSON Schema.
     */
    public function output_schema(): array {
        if ( ! $this->spends() ) {
            return $this->output_schema;
        }

        return array(
            'anyOf' => array(
                array(
                    'type'                 => 'object',
                    'required'             => array( 'dry_run', 'estimate' ),
                    'properties'           => array(
                        'dry_run'     => array(
                            'type' => 'boolean',
                            'enum' => array( true ),
                        ),
                        'estimate'    => array( 'type' => 'integer' ),
                        'max_credits' => array( 'type' => 'integer' ),
                        'ceiling'     => array( 'type' => 'integer' ),
                        'balance'     => array( 'type' => array( 'integer', 'null' ) ),
                    ),
                    'additionalProperties' => false,
                ),
                $this->output_schema,
            ),
        );
    }

    /**
     * Annotations.
     *
     * @since 1.0.0
     *
     * @return array{readonly: bool, destructive: bool, idempotent: bool} Annotations.
     */
    public function annotations(): array {
        return $this->annotations;
    }

    /**
     * Whether the ability only reads.
     *
     * @since 1.0.0
     *
     * @return bool True for a read-only ability.
     */
    public function is_readonly(): bool {
        return $this->annotations['readonly'];
    }

    /**
     * The permission callback.
     *
     * @since 1.0.0
     *
     * @return Closure Callback.
     */
    public function permission(): Closure {
        return $this->permission;
    }

    /**
     * The execute callback.
     *
     * @since 1.0.0
     *
     * @return Closure Callback.
     */
    public function execute(): Closure {
        return $this->execute;
    }

    /**
     * Module slug the ability needs.
     *
     * @since 1.0.0
     *
     * @return string Slug, or an empty string when no module gates it.
     */
    public function module(): string {
        return $this->module;
    }

    /**
     * Object type the agent log records.
     *
     * @since 1.0.0
     *
     * @return string Object type.
     */
    public function object_type(): string {
        return $this->object_type;
    }

    /**
     * Checks run before the credit guard.
     *
     * @since 1.0.0
     *
     * @return Closure[] Guards.
     */
    public function guards(): array {
        return $this->guards;
    }

    /**
     * Whether the ability spends credits.
     *
     * @since 1.0.0
     *
     * @return bool True when it has a credit estimator.
     */
    public function spends(): bool {
        return null !== $this->credit_estimator;
    }

    /**
     * The worst-case credit estimator.
     *
     * @since 1.0.0
     *
     * @return Closure|null Estimator, or null when the ability is free.
     */
    public function credit_estimator(): ?Closure {
        return $this->credit_estimator;
    }

    /**
     * Statute Cloud action whose plan gate applies to a call.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input of the call, for an action that depends on it.
     *
     * @return string Action, or an empty string.
     */
    public function plan_action( array $input ): string {
        return is_string( $this->plan_action ) ? $this->plan_action : (string) ( $this->plan_action )( $input );
    }

    /**
     * Message of a `credit_ceiling_exceeded` refusal.
     *
     * @since 1.0.0
     *
     * @return string Message, or an empty string for the shared one.
     */
    public function ceiling_message(): string {
        return $this->ceiling_message;
    }

    /**
     * Job status resolvers by job type.
     *
     * @since 1.0.0
     *
     * @return array<string, Closure> Resolvers.
     */
    public function job_resolvers(): array {
        return $this->job_resolvers;
    }
}
