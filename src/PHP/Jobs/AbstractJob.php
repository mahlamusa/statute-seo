<?php
/**
 * AbstractJob — base class for all background jobs.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Convenience base class implementing the boilerplate parts of JobInterface.
 *
 * Subclasses must implement get_hook(), get_group(), and handle().
 * Override get_args() and get_priority() only when the defaults don't fit.
 *
 * @since 1.0.0
 */
abstract class AbstractJob implements JobInterface {

    /**
     * Default arguments are empty; jobs taking parameters override this.
     *
     * @since 1.0.0
     *
     * @return array
     */
    public function get_args(): array {
        return array();
    }

    /**
     * Default Action Scheduler priority.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_priority(): int {
        return 10;
    }

    /**
     * Wire handle() onto the job's hook.
     *
     * The accepted_args count is bounded by the job's declared get_args()
     * arity, so handle() only receives the parameters it expects even if
     * other code fires the same hook with extra arguments.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register(): void {
        $accepted_args = max( 1, count( $this->get_args() ) );
        add_action( $this->get_hook(), array( $this, 'handle' ), 10, $accepted_args );
    }

    /**
     * Run a callable behind a transient-based execution lock.
     *
     * Action Scheduler's enqueue dedup only covers *pending* actions; if a
     * worker is already handling one, an adjacent worker can still pick up
     * the next. Non-idempotent jobs (audit writes, score snapshot) need a
     * second layer that protects the running phase too. The try/finally
     * ensures the lock is released even if $work throws — a missed release
     * would silently block this job for the full TTL.
     *
     * @since 1.0.0
     *
     * @param string        $key     Transient key.
     * @param int           $ttl     Lock lifetime in seconds (upper bound — released early on completion).
     * @param callable      $work    Callable invoked while the lock is held.
     * @param callable|null $on_held Optional callback invoked when the lock is held by another worker.
     *
     * @return void
     */
    protected function with_lock( string $key, int $ttl, callable $work, ?callable $on_held = null ): void {
        if ( get_transient( $key ) ) {
            if ( null !== $on_held ) {
                $on_held();
            }
            return;
        }
        set_transient( $key, 1, $ttl );
        try {
            $work();
        } finally {
            delete_transient( $key );
        }
    }
}
