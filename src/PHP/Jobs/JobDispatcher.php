<?php
/**
 * JobDispatcher — sole entry point for scheduling background work in the plugin.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Static facade over Action Scheduler for the entire plugin.
 *
 * No code outside src/PHP/Jobs/ should call as_*() or wp_*_event() directly.
 * Doing so re-introduces the dual-scheduler problem this refactor removes.
 *
 * Responsibilities:
 *   - Hold the registry of jobs (so activation knows what recurring jobs exist).
 *   - Dedup: skip enqueueing a job whose hook+args+group already has a pending action.
 *   - Forward to the right Action Scheduler primitive (async / single / recurring).
 *   - Provide unschedule helpers for deactivation/uninstall.
 *
 * @since 1.0.0
 */
class JobDispatcher {

    /**
     * Action Scheduler group for periodic email-report jobs.
     *
     * @since 1.0.0
     */
    public const GROUP_EMAIL_REPORTS = 'statute-seo-email-reports';

    /**
     * Action Scheduler group for jobs that fill SEO fields with Statute Cloud AI.
     *
     * @since 1.0.0
     */
    public const GROUP_AI = 'statute-seo-ai';

    /**
     * Action Scheduler groups owned by this plugin.
     *
     * Single source of truth for the per-subsystem buckets. Consumed by the
     * deactivation handler, uninstall.php, and RetryHandler — adding a new
     * group requires editing this constant only.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const PLUGIN_GROUPS = array(
        'statute-seo-audit',
        'statute-seo-indexnow',
        'statute-seo-scores',
        'statute-seo-maintenance',
        'statute-seo-broken-links',
        'statute-seo-gsc',
        'statute-seo-hub',
        self::GROUP_EMAIL_REPORTS,
        self::GROUP_AI,
    );

    /**
     * Registry of all jobs the plugin knows about, keyed by hook name.
     *
     * @since 1.0.0
     *
     * @var JobInterface[]
     */
    private static array $jobs = array();

    /**
     * Register a job and wire its handler into WordPress.
     *
     * Call once per job during plugin bootstrap. Idempotent: re-registering
     * the same hook replaces the prior instance.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job Job to register.
     *
     * @return void
     */
    public static function register( JobInterface $job ): void {
        self::$jobs[ $job->get_hook() ] = $job;
        $job->register();
    }

    /**
     * Enqueue a job to run as soon as the next Action Scheduler queue runner fires.
     *
     * No-op if a pending action already exists for the same hook+args+group.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job Job to enqueue.
     *
     * @return void
     */
    public static function async( JobInterface $job ): void {
        if ( as_has_scheduled_action( $job->get_hook(), $job->get_args(), $job->get_group() ) ) {
            return;
        }
        self::enqueue_async( $job );
    }

    /**
     * Enqueue a job without the dedup precheck.
     *
     * For hot paths where the caller already knows args are unique per
     * dispatch (bulk admin actions over distinct post IDs, the chained
     * site-audit batch loop, the per-post save_post drain). Skips one DB
     * query per dispatch — meaningful at hundreds of items per request.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job Job to enqueue.
     *
     * @return void
     */
    public static function async_unchecked( JobInterface $job ): void {
        self::enqueue_async( $job );
    }

    /**
     * Internal: hand a job to Action Scheduler.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job Job to enqueue.
     *
     * @return void
     */
    private static function enqueue_async( JobInterface $job ): void {
        as_enqueue_async_action(
            $job->get_hook(),
            $job->get_args(),
            $job->get_group(),
            false,
            $job->get_priority()
        );
    }

    /**
     * Schedule a single-shot job to run after a delay.
     *
     * No-op if a pending action already exists for the same hook+args+group.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job           Job to schedule.
     * @param int          $delay_seconds Delay in seconds before execution.
     *
     * @return void
     */
    public static function single( JobInterface $job, int $delay_seconds ): void {
        if ( as_has_scheduled_action( $job->get_hook(), $job->get_args(), $job->get_group() ) ) {
            return;
        }
        as_schedule_single_action(
            time() + max( 0, $delay_seconds ),
            $job->get_hook(),
            $job->get_args(),
            $job->get_group(),
            false,
            $job->get_priority()
        );
    }

    /**
     * Schedule a single-shot job after a delay, replacing a pending one with the same hook+args+group.
     *
     * Each call pushes the run back, so the job runs once, the delay after
     * the last call. Unlike single(), a run of the same job that is already
     * in progress does not stop the new one from being scheduled, so a
     * change made while it runs is not missed.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job           Job to schedule.
     * @param int          $delay_seconds Delay in seconds before execution.
     *
     * @return void
     */
    public static function debounce( JobInterface $job, int $delay_seconds ): void {
        as_unschedule_all_actions( $job->get_hook(), $job->get_args(), $job->get_group() );
        as_schedule_single_action(
            time() + max( 0, $delay_seconds ),
            $job->get_hook(),
            $job->get_args(),
            $job->get_group(),
            false,
            $job->get_priority()
        );
    }

    /**
     * Schedule a recurring job. Typically called from activation.
     *
     * No-op if a pending action already exists for the same hook+args+group,
     * which makes this safe to call on every activation.
     *
     * @since 1.0.0
     *
     * @param RecurringJobInterface $job                 Recurring job to schedule.
     * @param int|null              $first_run_timestamp Optional unix timestamp for the first fire. When null, falls back to time() + $job->get_initial_delay_seconds().
     *
     * @return void
     */
    public static function recurring( RecurringJobInterface $job, ?int $first_run_timestamp = null ): void {
        if ( as_has_scheduled_action( $job->get_hook(), $job->get_args(), $job->get_group() ) ) {
            return;
        }
        $first_run = null === $first_run_timestamp
            ? time() + $job->get_initial_delay_seconds()
            : $first_run_timestamp;
        as_schedule_recurring_action(
            $first_run,
            $job->get_interval_seconds(),
            $job->get_hook(),
            $job->get_args(),
            $job->get_group(),
            false,
            $job->get_priority()
        );
    }

    /**
     * Unschedule all pending actions matching this job's hook+args+group.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job Job to unschedule.
     *
     * @return void
     */
    public static function unschedule( JobInterface $job ): void {
        as_unschedule_all_actions( $job->get_hook(), $job->get_args(), $job->get_group() );
    }

    /**
     * Unschedule every pending action belonging to a group, regardless of hook or args.
     *
     * Used on deactivation/uninstall to clear all of a subsystem's queued work.
     *
     * Action Scheduler treats an empty `$args` array as a literal "match
     * args == []" filter; pass `null` for "any args" semantics. Skipping that
     * here would silently leave actions whose args are non-empty in place.
     *
     * @since 1.0.0
     *
     * @param string $group Action Scheduler group name.
     *
     * @return void
     */
    public static function unschedule_group( string $group ): void {
        as_unschedule_all_actions( '', null, $group );
    }

    /**
     * Clear every pending action across all plugin-owned groups.
     *
     * Convenience wrapper used by deactivation and uninstall so they don't
     * each re-list the four groups inline.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function unschedule_all_plugin_groups(): void {
        foreach ( self::PLUGIN_GROUPS as $group ) {
            self::unschedule_group( $group );
        }
    }

    /**
     * Unschedule every pending action for a job's hook regardless of args.
     *
     * Useful for cancelling chained jobs like SiteAuditBatchJob where each
     * link in the chain has different args and the caller wants to nuke all
     * of them at once.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job Job whose hook+group define the bucket to clear.
     *
     * @return void
     */
    public static function unschedule_all_for_hook( JobInterface $job ): void {
        as_unschedule_all_actions( $job->get_hook(), null, $job->get_group() );
    }

    /**
     * Whether an action of a job's hook is waiting or running, whatever its args.
     *
     * @since 1.0.0
     *
     * @param JobInterface $job Job whose hook+group define the bucket to look in.
     *
     * @return bool True when one is waiting or running.
     */
    public static function has_pending_for_hook( JobInterface $job ): bool {
        // @phpstan-ignore function.notFound (Action Scheduler is loaded from the vendor folder at run time.)
        return as_has_scheduled_action( $job->get_hook(), null, $job->get_group() );
    }

    /**
     * All registered jobs.
     *
     * @since 1.0.0
     *
     * @return JobInterface[]
     */
    public static function get_jobs(): array {
        return self::$jobs;
    }

    /**
     * All registered recurring jobs.
     *
     * Used by activation to schedule recurring work.
     *
     * @since 1.0.0
     *
     * @return RecurringJobInterface[]
     */
    public static function get_recurring_jobs(): array {
        return array_filter(
            self::$jobs,
            static function ( JobInterface $job ): bool {
                return $job instanceof RecurringJobInterface;
            }
        );
    }
}
