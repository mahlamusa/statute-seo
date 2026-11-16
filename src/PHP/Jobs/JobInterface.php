<?php
/**
 * JobInterface — contract for every Action Scheduler-backed background job.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Contract every background job class must implement.
 *
 * Concrete jobs are typically built by extending {@see AbstractJob}, which
 * provides sensible defaults for everything except get_hook(), get_group(),
 * and handle().
 *
 * Job arguments must always be primitive scalars or arrays of scalars —
 * Action Scheduler serializes them as JSON for storage.
 *
 * @since 1.0.0
 */
interface JobInterface {

    /**
     * Action Scheduler hook name this job is registered against.
     *
     * Convention: snake_case, prefixed with "statute_seo_".
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string;

    /**
     * Action Scheduler group this job belongs to.
     *
     * Convention: kebab-case subsystem name, prefixed with "statute-seo-".
     * Used for filtering in Tools > Scheduled Actions.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string;

    /**
     * Arguments passed to the handler when this job fires.
     *
     * Must contain only primitive scalars or arrays of scalars.
     * Default for parameterless jobs is an empty array.
     *
     * @since 1.0.0
     *
     * @return array
     */
    public function get_args(): array;

    /**
     * Action Scheduler priority (lower = higher priority). Default 10.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_priority(): int;

    /**
     * Wire this job's action handler into WordPress.
     *
     * Implementations call add_action() to bind handle() to get_hook().
     * Called once during plugin bootstrap from JobDispatcher::register().
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register(): void;

    /**
     * Execute the job.
     *
     * Receives the args originally passed to dispatch as variadic params.
     * Throw a {@see JobException} (or any Throwable) on failure to let
     * Action Scheduler record the failure and trigger the retry handler.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Job arguments expanded from get_args().
     *
     * @return void
     * @throws JobException When the job cannot complete.
     */
    public function handle( ...$args ): void;
}
