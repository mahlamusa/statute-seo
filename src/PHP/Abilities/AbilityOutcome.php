<?php
/**
 * What one ability run produced.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * The answer of an execute callback: the output the agent receives, plus the
 * facts the agent log records for an ability that writes.
 *
 * Start with {@see self::of()} and add facts with the `with_*` methods and
 * {@see self::partial()}, each returning a changed copy:
 *
 * - {@see self::with_object_ids()}: the posts, terms, users, redirects or
 *   setting keys the run touched (the log keeps the first 500);
 * - {@see self::with_object_type()}: the type of those objects, when it
 *   depends on what the run did rather than on the ability;
 * - {@see self::with_credits()}: the credits Statute Cloud charged;
 * - {@see self::with_job_id()}: the job a start ability created;
 * - {@see self::partial()}: some items were skipped;
 * - {@see self::failed()}: the run answered but did not do what was asked.
 *
 * {@see AbilityRunner} returns only the output to WordPress. Read-only
 * abilities are never logged, so they just wrap their output.
 *
 * @since 1.0.0
 */
final class AbilityOutcome {

    /**
     * Output for the agent.
     *
     * @since 1.0.0
     *
     * @var array<string|int, mixed>
     */
    private array $output;

    /**
     * IDs of the objects the run touched.
     *
     * @since 1.0.0
     *
     * @var array<int, int|string>
     */
    private array $object_ids = array();

    /**
     * Object type of this run, or null for the ability's type.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    private ?string $object_type = null;

    /**
     * Credits charged.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $credits = 0;

    /**
     * Job ID the run created.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $job_id = '';

    /**
     * Whether some items were skipped.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $partial = false;

    /**
     * Error code the log records for a run that answered without doing what was asked, or an empty string.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $error_code = '';

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param array<string|int, mixed> $output Output for the agent.
     */
    private function __construct( array $output ) {
        $this->output = $output;
    }

    /**
     * An outcome with an output and no other facts.
     *
     * @since 1.0.0
     *
     * @param array<string|int, mixed> $output Output for the agent, shaped to the output schema.
     *
     * @return self Outcome.
     */
    public static function of( array $output ): self {
        return new self( $output );
    }

    /**
     * A copy that records the objects the run touched.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $ids Object IDs, or setting keys for settings.
     *
     * @return self Changed copy.
     */
    public function with_object_ids( array $ids ): self {
        $copy             = clone $this;
        $copy->object_ids = array_values( $ids );

        return $copy;
    }

    /**
     * A copy that records the type of the objects the run touched, in place
     * of the type the ability declares.
     *
     * @since 1.0.0
     *
     * @param string $object_type One of {@see AbilityDefinition::OBJECT_TYPES}.
     *
     * @return self Changed copy.
     */
    public function with_object_type( string $object_type ): self {
        $copy              = clone $this;
        $copy->object_type = $object_type;

        return $copy;
    }

    /**
     * A copy that records the credits charged.
     *
     * The log row is written when the call returns and is never updated, so
     * a start ability whose job is charged later records what was charged by
     * the time it returns, usually 0. The log keeps the credit guard's
     * estimate next to it, so the tab can show the most the run could charge.
     *
     * @since 1.0.0
     *
     * @param int $credits Credits Statute Cloud charged.
     *
     * @return self Changed copy.
     */
    public function with_credits( int $credits ): self {
        $copy          = clone $this;
        $copy->credits = max( 0, $credits );

        return $copy;
    }

    /**
     * A copy that records the job the run created.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID from {@see Support\JobRegistry::create()}.
     *
     * @return self Changed copy.
     */
    public function with_job_id( string $job_id ): self {
        $copy         = clone $this;
        $copy->job_id = $job_id;

        return $copy;
    }

    /**
     * A copy marked as a partial success.
     *
     * @since 1.0.0
     *
     * @return self Changed copy.
     */
    public function partial(): self {
        $copy          = clone $this;
        $copy->partial = true;

        return $copy;
    }

    /**
     * A copy the log records as failed, with an error code, though the agent still gets the output.
     *
     * @since 1.0.0
     *
     * @param string $error_code Error code the log records.
     *
     * @return self Changed copy.
     */
    public function failed( string $error_code ): self {
        $copy             = clone $this;
        $copy->error_code = $error_code;

        return $copy;
    }

    /**
     * Output for the agent.
     *
     * @since 1.0.0
     *
     * @return array<string|int, mixed> Output.
     */
    public function output(): array {
        return $this->output;
    }

    /**
     * IDs of the objects the run touched.
     *
     * @since 1.0.0
     *
     * @return array<int, int|string> IDs.
     */
    public function object_ids(): array {
        return $this->object_ids;
    }

    /**
     * Object type of this run.
     *
     * @since 1.0.0
     *
     * @return string|null Object type, or null for the ability's type.
     */
    public function object_type(): ?string {
        return $this->object_type;
    }

    /**
     * Credits charged.
     *
     * @since 1.0.0
     *
     * @return int Credits.
     */
    public function credits(): int {
        return $this->credits;
    }

    /**
     * Job ID the run created.
     *
     * @since 1.0.0
     *
     * @return string Job ID, or an empty string.
     */
    public function job_id(): string {
        return $this->job_id;
    }

    /**
     * Result recorded in the log.
     *
     * @since 1.0.0
     *
     * @return string `success`, `partial` or `error`.
     */
    public function result(): string {
        if ( '' !== $this->error_code ) {
            return 'error';
        }

        return $this->partial ? 'partial' : 'success';
    }

    /**
     * Error code recorded in the log.
     *
     * @since 1.0.0
     *
     * @return string Error code of a run marked {@see self::failed()}, or an empty string.
     */
    public function error_code(): string {
        return $this->error_code;
    }
}
