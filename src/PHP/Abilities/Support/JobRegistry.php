<?php
/**
 * Jobs started by abilities.
 *
 * @package StatuteSeo\Abilities\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Support;

use Closure;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the `job_id` a start ability returns to the work it started, and
 * reports that work's status for the `get-job-status` ability.
 *
 * Used by the start abilities of the site audit, the bulk audit, bulk
 * Optimize, bulk titles and descriptions, alt text, the article wizard, the
 * cloud audit and migrations. A start ability calls {@see self::create()}
 * with its job type, the ID of the underlying work (a batch ID, an Action
 * Scheduler action, an audit run or a writing job) and the user, and returns
 * the UUID. Its definition adds the resolver of its type with
 * the definition method `with_job_type()`;
 * the ability registrar hands every resolver of the
 * registered definitions to this registry.
 *
 * When the work is already running (for example a site audit another user
 * started), the start ability calls {@see self::create()} again with the same
 * type and ref for the current user and returns that new job ID. Both IDs
 * resolve to the same work, and each follows the read rule below.
 *
 * A resolver gets the job record (`job_id`, `type`, `ref`, `user_id`,
 * `created_at`) and returns `status` (`queued`, `running`, `complete`,
 * `failed` or `cancelled`), and optionally `progress` (`done`, `total`) and
 * `result` (an object, for example the final audit), or a `WP_Error`.
 *
 * Each job is one option, `statute_seo_ability_job_<uuid>`, not autoloaded,
 * removed on uninstall with the other plugin options. A job expires 7 days
 * after it starts: reads ignore it from then on and the daily agent log
 * prune deletes it. The ability runner stores the input of the run that
 * started the job with {@see self::remember_input()}; the status of a job
 * without it is not found. That input holds what the user typed, such as
 * seed keywords, so the WordPress personal data exporter and eraser export
 * and delete a user's jobs, expired or not.
 *
 * Only the user who started a job, or a user with `manage_options`, can
 * read it, and only while the permission check of the ability that started
 * it still allows that input for the reader. Revoking that access cuts off
 * old results. Anyone else gets `job_not_found`, as if the job did not exist.
 *
 * @since 1.0.0
 */
class JobRegistry {

    /**
     * Option name prefix, completed with the job ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION_PREFIX = 'statute_seo_ability_job_';

    /**
     * Seconds a job can be read after it starts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TTL = 7 * DAY_IN_SECONDS;

    /**
     * Statuses a resolver may report.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const STATUSES = array( 'queued', 'running', 'complete', 'failed', 'cancelled' );

    /**
     * Job status resolver and the permission check of the starting ability, by type.
     *
     * @since 1.0.0
     *
     * @var array<string, array{resolve: Closure, permit: Closure}>
     */
    private array $types = array();

    /**
     * Add the resolver of a job type.
     *
     * @since 1.0.0
     *
     * @param string  $type       Job type.
     * @param Closure $resolver   Resolver, see the class description.
     * @param Closure $permission Permission check of the ability that starts the type: given the input the
     *                            job was started with, returns whether the current user may run it.
     *
     * @return void
     */
    public function add_resolver( string $type, Closure $resolver, Closure $permission ): void {
        $this->types[ $type ] = array(
            'resolve' => $resolver,
            'permit'  => $permission,
        );
    }

    /**
     * Record a job and return its ID.
     *
     * @since 1.0.0
     *
     * @param string $type    Job type.
     * @param string $ref     ID of the underlying work.
     * @param int    $user_id User who started it.
     *
     * @return string Job ID, a UUID v4.
     */
    public function create( string $type, string $ref, int $user_id ): string {
        $job_id = wp_generate_uuid4();
        add_option(
            self::OPTION_PREFIX . $job_id,
            array(
                'type'       => $type,
                'ref'        => $ref,
                'user_id'    => $user_id,
                'created_at' => time(),
            ),
            '',
            false
        );

        return $job_id;
    }

    /**
     * Store the input of the run that started a job.
     *
     * The job's status is read only while the permission check of that
     * ability still allows this input.
     *
     * @since 1.0.0
     *
     * @param string                   $job_id Job ID from {@see self::create()}.
     * @param array<string|int, mixed> $input  Input the start ability ran with.
     *
     * @return void
     */
    public function remember_input( string $job_id, array $input ): void {
        $stored = get_option( self::OPTION_PREFIX . $job_id );
        if ( ! is_array( $stored ) ) {
            return;
        }

        $stored['input'] = $input;
        update_option( self::OPTION_PREFIX . $job_id, $stored, false );
    }

    /**
     * A job that has not expired.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return array{job_id: string, type: string, ref: string, user_id: int, created_at: int, input: array<string|int, mixed>|null}|null The job, with a null input
     *                                                                                                                                 when its start input was
     *                                                                                                                                 not stored, or null when
     *                                                                                                                                 there is none.
     */
    public function find( string $job_id ): ?array {
        if ( ! wp_is_uuid( $job_id, 4 ) ) {
            return null;
        }

        $stored = get_option( self::OPTION_PREFIX . $job_id );
        if ( ! is_array( $stored ) || ! isset( $stored['type'], $stored['ref'], $stored['user_id'], $stored['created_at'] ) ) {
            return null;
        }
        if ( (int) $stored['created_at'] + self::TTL < time() ) {
            return null;
        }

        return array(
            'job_id'     => $job_id,
            'type'       => (string) $stored['type'],
            'ref'        => (string) $stored['ref'],
            'user_id'    => (int) $stored['user_id'],
            'created_at' => (int) $stored['created_at'],
            'input'      => is_array( $stored['input'] ?? null ) ? $stored['input'] : null,
        );
    }

    /**
     * The status of a job the current user may read.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return array{job_id: string, type: string, status: string, progress: array{done: int, total: int}|null, result: array<string|int, mixed>|null, started_at: string}|WP_Error Status, or `job_not_found`, `module_inactive` or the resolver's error.
     */
    public function status( string $job_id ) {
        $job = $this->find( $job_id );
        if ( null === $job || ( get_current_user_id() !== $job['user_id'] && ! current_user_can( 'manage_options' ) ) ) {
            return AbilityError::create( 'job_not_found' );
        }
        $type = $this->types[ $job['type'] ] ?? null;
        if ( null === $type ) {
            return AbilityError::create( 'module_inactive' );
        }
        // A reader who may no longer run the starting ability with this input is answered as if the job did not exist.
        if ( null === $job['input'] || true !== ( $type['permit'] )( $job['input'] ) ) {
            return AbilityError::create( 'job_not_found' );
        }

        $resolved = ( $type['resolve'] )( $job );
        if ( is_wp_error( $resolved ) ) {
            return $resolved;
        }

        $status   = $resolved['status'] ?? '';
        $progress = $resolved['progress'] ?? null;
        $result   = $resolved['result'] ?? null;

        return array(
            'job_id'     => $job['job_id'],
            'type'       => $job['type'],
            'status'     => in_array( $status, self::STATUSES, true ) ? $status : 'running',
            'progress'   => is_array( $progress ) && isset( $progress['done'], $progress['total'] ) ? array(
                'done'  => (int) $progress['done'],
                'total' => (int) $progress['total'],
            ) : null,
            'result'     => is_array( $result ) ? $result : null,
            'started_at' => gmdate( 'c', $job['created_at'] ),
        );
    }

    /**
     * Delete up to a number of expired jobs.
     *
     * @since 1.0.0
     *
     * @param int $limit Most jobs to look at.
     *
     * @return int Jobs deleted.
     */
    public function prune_expired( int $limit ): int {
        $deleted = 0;
        foreach ( $this->job_ids( $limit ) as $job_id ) {
            if ( null === $this->find( $job_id ) && delete_option( self::OPTION_PREFIX . $job_id ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }

    /**
     * The stored records of a user's jobs, oldest first.
     *
     * Includes expired jobs the prune has not deleted yet, because they still
     * hold the input the user started them with.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array<string, array<string, mixed>> Stored job records, by job ID.
     */
    public function stored_for_user( int $user_id ): array {
        // The user ID is inside the serialized option value, so every job is read and matched here.
        $jobs = array();
        foreach ( $this->job_ids() as $job_id ) {
            $stored = get_option( self::OPTION_PREFIX . $job_id );
            if ( is_array( $stored ) && (int) ( $stored['user_id'] ?? 0 ) === $user_id ) {
                $jobs[ $job_id ] = $stored;
            }
        }

        return $jobs;
    }

    /**
     * Delete up to a number of a user's jobs, oldest first, expired or not.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     * @param int $limit   Most jobs to delete.
     *
     * @return int Jobs deleted.
     */
    public function delete_for_user( int $user_id, int $limit ): int {
        $deleted = 0;
        foreach ( array_slice( array_keys( $this->stored_for_user( $user_id ) ), 0, $limit ) as $job_id ) {
            if ( delete_option( self::OPTION_PREFIX . $job_id ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }

    /**
     * The IDs of the stored jobs, oldest first, expired ones included.
     *
     * @since 1.0.0
     *
     * @param int|null $limit Most IDs to return, or null for all.
     *
     * @return string[] Job IDs.
     */
    private function job_ids( ?int $limit = null ): array {
        global $wpdb;

        $sql  = "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC";
        $args = array( $wpdb->esc_like( self::OPTION_PREFIX ) . '%' );
        if ( null !== $limit ) {
            $sql   .= ' LIMIT %d';
            $args[] = $limit;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Job options are found by their prefix, only by the daily prune and privacy requests.
        $names = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );

        return array_map(
            static function ( $name ): string {
                return substr( (string) $name, strlen( self::OPTION_PREFIX ) );
            },
            is_array( $names ) ? $names : array()
        );
    }
}
