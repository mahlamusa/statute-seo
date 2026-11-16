<?php
/**
 * RetryHandler — re-enqueues failed plugin jobs with exponential backoff.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use ActionScheduler;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks Action Scheduler's failure callback and retries plugin jobs with backoff.
 *
 * Retry schedule (in seconds): 60, 300, 900. After three attempts the action
 * is left as failed and a "statute_seo_job_failed" do_action() fires so other
 * code (logging, notifications) can react.
 *
 * Only actions whose group is one of the plugin groups are retried —
 * unrelated failed actions from WooCommerce or other plugins are ignored.
 * Jobs that pay for a Statute Cloud run are never retried: see
 * NON_RETRYABLE_HOOKS.
 *
 * @since 1.0.0
 */
class RetryHandler {

    /**
     * Hooks of jobs that must never be resubmitted after a failure.
     *
     * The publish-time titles and descriptions job pays for a Statute Cloud
     * run. Its expected failures (no connection, no credits) are returned as
     * errors, so a failure that reaches this handler is an exception, which
     * can come after the paid cloud call already succeeded. The post fields
     * stay empty until the cloud job finishes, so a retry would send the post
     * again and pay a second time.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const NON_RETRYABLE_HOOKS = array( GenerateMetaOnPublishJob::HOOK );

    /**
     * Backoff schedule in seconds, indexed by attempt number (1-based).
     *
     * Array length implicitly defines the maximum number of retries.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private const BACKOFF_SECONDS = array( 60, 300, 900 );

    /**
     * Wire the failure callback and the success hook that clears the retry counter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register(): void {
        add_action( 'action_scheduler_failed_execution', array( $this, 'handle_failure' ), 10, 3 );
        add_action( 'action_scheduler_after_execute', array( $this, 'handle_success' ), 10, 2 );
    }

    /**
     * Clear the retry counter once a job in a plugin group runs to completion.
     *
     * Without this, a successful run after a previous failure would leave a
     * stale counter behind that could short-circuit retries the next time the
     * same job hook+args+group fails.
     *
     * @since 1.0.0
     *
     * @param int                     $action_id Action ID that just executed (unused — counter is keyed by job, not action ID).
     * @param \ActionScheduler_Action $action   The executed action.
     *
     * @return void
     */
    public function handle_success( $action_id, $action ): void {
        unset( $action_id );

        if ( ! is_object( $action ) || ! method_exists( $action, 'get_group' ) ) {
            return;
        }
        $group = (string) $action->get_group();
        if ( ! in_array( $group, JobDispatcher::PLUGIN_GROUPS, true ) ) {
            return;
        }
        $this->clear_attempt_counter( self::counter_key( (string) $action->get_hook(), (array) $action->get_args(), $group ) );
    }

    /**
     * Re-enqueue a failed plugin action with exponential backoff.
     *
     * Triggered by Action Scheduler's "action_scheduler_failed_execution"
     * hook whenever a job throws. A job listed in NON_RETRYABLE_HOOKS is
     * given up on straight away.
     *
     * @since 1.0.0
     *
     * @param int       $action_id Action ID of the failed action.
     * @param Throwable $exception Exception thrown by the handler.
     * @param mixed     $context   Action Scheduler runtime context (unused).
     *
     * @return void
     */
    public function handle_failure( $action_id, $exception, $context = null ): void {
        unset( $context );

        $action = self::get_action( (int) $action_id );
        if ( null === $action ) {
            return;
        }

        $group = (string) $action->get_group();
        if ( ! in_array( $group, JobDispatcher::PLUGIN_GROUPS, true ) ) {
            return;
        }

        $hook = (string) $action->get_hook();
        $args = (array) $action->get_args();
        if ( in_array( $hook, self::NON_RETRYABLE_HOOKS, true ) ) {
            /** This action is documented in src/PHP/Jobs/RetryHandler.php */
            do_action( 'statute_seo_job_failed', $hook, $args, $exception );

            return;
        }

        $priority = method_exists( $action, 'get_priority' ) ? (int) $action->get_priority() : 10;
        // Key the counter on hook+args+group, NOT on action_id — every retry
        // is a fresh action with a new ID, so an action_id-keyed counter would
        // reset to 1 on every retry and never give up.
        $key     = self::counter_key( $hook, $args, $group );
        $attempt = $this->next_attempt_number( $key );

        if ( $attempt > count( self::BACKOFF_SECONDS ) ) {
            $this->clear_attempt_counter( $key );

            /**
             * Fires when a plugin job has failed and will not run again.
             *
             * Either every retry was used up, or the job is never retried.
             *
             * @since 1.0.0
             *
             * @param string    $hook      Failed action hook.
             * @param array     $args      Failed action arguments.
             * @param Throwable $exception Final exception thrown.
             */
            do_action( 'statute_seo_job_failed', $hook, $args, $exception );

            return;
        }

        $delay = self::BACKOFF_SECONDS[ $attempt - 1 ];
        as_schedule_single_action( time() + $delay, $hook, $args, $group, false, $priority );
    }

    /**
     * Build a stable retry-counter key from the job's identity.
     *
     * Hashes hook+args+group with sha1 to keep the key length bounded — the
     * WP transient option_name has a 191-char limit on most installs, and
     * args can be arbitrarily large.
     *
     * @since 1.0.0
     *
     * @param string $hook  Action hook.
     * @param array  $args  Action arguments.
     * @param string $group Action group.
     *
     * @return string
     */
    private static function counter_key( string $hook, array $args, string $group ): string {
        return sha1( $hook . '|' . wp_json_encode( $args ) . '|' . $group );
    }

    /**
     * Retrieve an Action Scheduler action by ID. Returns null if not found.
     *
     * Wrapped to keep the dependency on AS internals localized.
     *
     * @since 1.0.0
     *
     * @param int $action_id Action ID.
     *
     * @return \ActionScheduler_Action|null
     */
    private static function get_action( int $action_id ) {
        if ( ! class_exists( 'ActionScheduler' ) ) {
            return null;
        }
        try {
            return ActionScheduler::store()->fetch_action( $action_id );
        } catch ( Throwable $e ) {
            return null;
        }
    }

    /**
     * Increment and return the attempt counter for a job identity.
     *
     * Keyed by the hash of hook+args+group (NOT by action_id) because every
     * retry creates a brand-new action with a brand-new ID — an action_id-keyed
     * counter would reset to 1 on every retry and the chain would never give up.
     *
     * @since 1.0.0
     *
     * @param string $key Stable key from counter_key().
     *
     * @return int Next attempt number (1-based).
     */
    private function next_attempt_number( string $key ): int {
        $transient = 'statute_seo_retry_' . $key;
        $current   = (int) get_transient( $transient );
        $next      = $current + 1;
        $lifetime  = HOUR_IN_SECONDS + max( self::BACKOFF_SECONDS );
        set_transient( $transient, $next, $lifetime );

        return $next;
    }

    /**
     * Remove the attempt counter for a job that has given up or succeeded.
     *
     * @since 1.0.0
     *
     * @param string $key Stable key from counter_key().
     *
     * @return void
     */
    private function clear_attempt_counter( string $key ): void {
        delete_transient( 'statute_seo_retry_' . $key );
    }
}
