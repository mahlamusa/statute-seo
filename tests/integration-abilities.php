<?php
/**
 * Integration checks of the Statute SEO abilities on a real WordPress.
 *
 * Run by tests/integration-abilities.sh through `wp eval-file`, in two steps:
 *
 * - `setup` switches on the modules the checks need and creates the test
 *   users and post. It runs in its own request, so the abilities register
 *   with those modules on.
 * - `check` goes through the core REST routes of the Abilities API with
 *   `rest_do_request()`: the `statute-seo` list for an administrator and an
 *   editor, `/run` allowed and denied for a read and a write ability, and a
 *   site audit and a bulk audit run through Action Scheduler until
 *   `get-job-status` reports them complete. Statute Cloud is never called:
 *   no check runs an ability that needs it.
 *
 * Prints one PASS or FAIL line per check and exits 1 when any check fails.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Jobs\BulkAuditFanOutJob;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Jobs\SiteAuditBatchJob;
use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Login of the test editor.
 *
 * @since 1.0.0
 */
const STATUTE_SEO_IT_EDITOR = 'abilities-editor';

/**
 * Login of the test subscriber.
 *
 * @since 1.0.0
 */
const STATUTE_SEO_IT_SUBSCRIBER = 'abilities-subscriber';

/**
 * Title of the test post.
 *
 * @since 1.0.0
 */
const STATUTE_SEO_IT_POST = 'Abilities integration check';

/**
 * Print a check result and count failures.
 *
 * @since 1.0.0
 *
 * @param bool   $passed Whether the check passed.
 * @param string $label  What was checked.
 * @param mixed  $detail Shown on failure.
 *
 * @return void
 */
function statute_seo_it_check( bool $passed, string $label, $detail = null ): void {
    global $statute_seo_it_failures;

    if ( $passed ) {
        WP_CLI::line( 'PASS ' . $label );
        return;
    }

    ++$statute_seo_it_failures;
    WP_CLI::line( 'FAIL ' . $label . ( null === $detail ? '' : ' :: ' . wp_json_encode( $detail ) ) );
}

/**
 * ID of a user by login.
 *
 * @since 1.0.0
 *
 * @param string $login Login.
 *
 * @return int User ID, or 0.
 */
function statute_seo_it_user( string $login ): int {
    $user = get_user_by( 'login', $login );

    return $user ? (int) $user->ID : 0;
}

/**
 * ID of the first administrator.
 *
 * @since 1.0.0
 *
 * @return int User ID.
 */
function statute_seo_it_admin(): int {
    $admins = get_users(
        array(
            'role'   => 'administrator',
            'number' => 1,
            'fields' => 'ID',
        )
    );

    return (int) ( $admins[0] ?? 0 );
}

/**
 * Send a REST request as a user.
 *
 * @since 1.0.0
 *
 * @param int                       $user_id User.
 * @param string                    $method  HTTP method.
 * @param string                    $route   Route.
 * @param array<string, mixed>      $query   Query parameters.
 * @param array<string, mixed>|null $body    JSON body, or null.
 *
 * @return array{status: int, data: mixed} Status and the data as decoded JSON.
 */
function statute_seo_it_rest( int $user_id, string $method, string $route, array $query = array(), ?array $body = null ): array {
    // Through user 0, so a capability change since the last request is loaded.
    wp_set_current_user( 0 );
    wp_set_current_user( $user_id );
    $request = new WP_REST_Request( $method, $route );
    $request->set_query_params( $query );
    if ( null !== $body ) {
        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( (string) wp_json_encode( $body ) );
    }
    $response = rest_do_request( $request );

    return array(
        'status' => $response->get_status(),
        'data'   => json_decode( (string) wp_json_encode( $response->get_data() ), true ),
    );
}

/**
 * Run an ability through the core run route.
 *
 * Read-only abilities are sent with GET, the others with POST, as core
 * requires.
 *
 * @since 1.0.0
 *
 * @param int                  $user_id User.
 * @param string               $name    Ability name without the namespace.
 * @param array<string, mixed> $input   Input.
 * @param bool                 $read    Whether the ability is read-only.
 *
 * @return array{status: int, data: mixed} Status and output or error.
 */
function statute_seo_it_run( int $user_id, string $name, array $input, bool $read ): array {
    $route = '/wp-abilities/v1/abilities/statute-seo/' . $name . '/run';
    if ( $read ) {
        return statute_seo_it_rest( $user_id, 'GET', $route, $input ? array( 'input' => $input ) : array() );
    }

    return statute_seo_it_rest( $user_id, 'POST', $route, array(), array( 'input' => (object) $input ) );
}

/**
 * Agent log rows of an ability.
 *
 * @since 1.0.0
 *
 * @param string $name Ability name without the namespace.
 *
 * @return int Rows.
 */
function statute_seo_it_log_rows( string $name ): int {
    return ( new AbilityLogRepository() )->search( 0, 'statute-seo/' . $name, 1, 1 )['total'];
}

/**
 * Read a job through get-job-status.
 *
 * @since 1.0.0
 *
 * @param int    $user_id User.
 * @param string $job_id  Job ID.
 *
 * @return array{status: int, data: mixed} Status and the job status or error.
 */
function statute_seo_it_job( int $user_id, string $job_id ): array {
    return statute_seo_it_run( $user_id, 'get-job-status', array( 'job_id' => $job_id ), true );
}

/**
 * ID of the test post.
 *
 * @since 1.0.0
 *
 * @return int Post ID, or 0.
 */
function statute_seo_it_post(): int {
    $posts = get_posts(
        array(
            'title'       => STATUTE_SEO_IT_POST,
            'post_type'   => 'post',
            'post_status' => 'publish',
            'fields'      => 'ids',
        )
    );

    return (int) ( $posts[0] ?? 0 );
}

/**
 * Run the Action Scheduler queue until no action of the given hooks is pending.
 *
 * @since 1.0.0
 *
 * @param string[] $hooks Hooks.
 *
 * @return int Runs of the queue.
 */
function statute_seo_it_run_queue( array $hooks ): int {
    $runs = 0;
    while ( $runs < 50 ) {
        $pending = 0;
        foreach ( $hooks as $hook ) {
            $pending += count(
                as_get_scheduled_actions(
                    array(
                        'hook'     => $hook,
                        'status'   => ActionScheduler_Store::STATUS_PENDING,
                        'per_page' => 1,
                    ),
                    'ids'
                )
            );
        }
        if ( 0 === $pending ) {
            break;
        }
        ActionScheduler_QueueRunner::instance()->run( 'Statute SEO integration check' );
        ++$runs;
    }

    return $runs;
}

/**
 * Switch on the modules and create the users and post the checks need.
 *
 * @since 1.0.0
 *
 * @return void
 */
function statute_seo_it_setup(): void {
    foreach ( array( 'ai-agent-access', 'seo-analysis', 'redirections' ) as $slug ) {
        ModuleRegistry::toggle( $slug, true );
    }

    foreach ( array(
        STATUTE_SEO_IT_EDITOR     => 'editor',
        STATUTE_SEO_IT_SUBSCRIBER => 'subscriber',
    ) as $login => $role ) {
        if ( 0 === statute_seo_it_user( $login ) ) {
            wp_insert_user(
                array(
                    'user_login' => $login,
                    'user_pass'  => wp_generate_password( 24 ),
                    'user_email' => $login . '@example.test',
                    'role'       => $role,
                )
            );
        }
    }

    if ( 0 === statute_seo_it_post() ) {
        wp_insert_post(
            array(
                'post_title'   => STATUTE_SEO_IT_POST,
                'post_content' => str_repeat( 'Statute SEO abilities let an AI agent read and improve the SEO of this site. ', 30 ),
                'post_status'  => 'publish',
                'post_author'  => statute_seo_it_admin(),
            )
        );
    }

    WP_CLI::line( 'setup done' );
}

/**
 * Run every check.
 *
 * @since 1.0.0
 *
 * @return void
 */
function statute_seo_it_checks(): void {
    $admin      = statute_seo_it_admin();
    $editor     = statute_seo_it_user( STATUTE_SEO_IT_EDITOR );
    $subscriber = statute_seo_it_user( STATUTE_SEO_IT_SUBSCRIBER );
    $post_id    = statute_seo_it_post();
    statute_seo_it_check( $admin > 0 && $editor > 0 && $subscriber > 0 && $post_id > 0, 'setup: users and post exist' );

    // 1. The statute-seo list, for an administrator and an editor.
    $names = array();
    foreach ( array(
        'administrator' => $admin,
        'editor'        => $editor,
    ) as $role => $user_id ) {
        $list           = statute_seo_it_rest(
            $user_id,
            'GET',
            '/wp-abilities/v1/abilities',
            array(
                'category' => 'statute-seo',
                'per_page' => 100,
            )
        );
        $names[ $role ] = array_column( is_array( $list['data'] ) ? $list['data'] : array(), 'name' );
        sort( $names[ $role ] );
        statute_seo_it_check( 200 === $list['status'] && count( $names[ $role ] ) > 0, 'list as ' . $role . ': 200, ' . count( $names[ $role ] ) . ' abilities', $list );
    }
    foreach ( array( 'get-job-status', 'get-site-overview', 'find-posts', 'get-post-seo', 'update-post-seo', 'audit-post', 'start-site-audit', 'get-site-audit', 'start-bulk-audit', 'list-redirects', 'create-redirect', 'get-credit-balance' ) as $name ) {
        statute_seo_it_check( in_array( 'statute-seo/' . $name, $names['administrator'], true ), 'list as administrator includes ' . $name );
    }
    statute_seo_it_check( $names['administrator'] === $names['editor'], 'the editor sees the same list as the administrator, as core lists every ability to read users', array_diff( $names['administrator'], $names['editor'] ) );

    // 2. /run allowed and denied, for a read ability and a write ability.
    $overview = statute_seo_it_run( $admin, 'get-site-overview', array(), true );
    statute_seo_it_check( 200 === $overview['status'] && isset( $overview['data']['authority_score'] ), 'read get-site-overview as administrator: 200 with authority_score', $overview );
    $overview = statute_seo_it_run( $editor, 'get-site-overview', array(), true );
    statute_seo_it_check( 200 === $overview['status'], 'read get-site-overview as editor: 200', $overview );
    $overview = statute_seo_it_run( $subscriber, 'get-site-overview', array(), true );
    statute_seo_it_check( 403 === $overview['status'] && 'rest_ability_cannot_execute' === ( $overview['data']['code'] ?? '' ), 'read get-site-overview as subscriber: 403 rest_ability_cannot_execute', $overview );
    statute_seo_it_check( 0 === statute_seo_it_log_rows( 'get-site-overview' ), 'reads add no agent log row' );

    $rows   = statute_seo_it_log_rows( 'update-post-seo' );
    $update = statute_seo_it_run(
        $editor,
        'update-post-seo',
        array(
            'post_id' => $post_id,
            'fields'  => array( 'description' => 'Set by the abilities integration check at ' . gmdate( 'c' ) . '.' ),
        ),
        false
    );
    statute_seo_it_check( 200 === $update['status'] && ( $update['data']['post_id'] ?? 0 ) === $post_id, 'write update-post-seo as editor on an administrator post: 200', $update );
    $denied = statute_seo_it_run(
        $subscriber,
        'update-post-seo',
        array(
            'post_id' => $post_id,
            'fields'  => array( 'description' => 'Denied.' ),
        ),
        false
    );
    statute_seo_it_check( 403 === $denied['status'] && 'rest_ability_cannot_execute' === ( $denied['data']['code'] ?? '' ), 'write update-post-seo as subscriber: 403 rest_ability_cannot_execute', $denied );
    statute_seo_it_check( statute_seo_it_log_rows( 'update-post-seo' ) === $rows + 1, 'the allowed write adds one agent log row, the denied one none' );

    $redirect = array(
        'source_url' => '/abilities-integration-check-' . time(),
        'target_url' => '/',
    );
    $denied   = statute_seo_it_run( $editor, 'create-redirect', $redirect, false );
    statute_seo_it_check( 403 === $denied['status'], 'write create-redirect as editor: 403, it needs manage_options like its REST route', $denied );
    $created = statute_seo_it_run( $admin, 'create-redirect', $redirect, false );
    statute_seo_it_check( 200 === $created['status'] && isset( $created['data']['redirect'] ), 'write create-redirect as administrator: 200', $created );

    // 3. Jobs through Action Scheduler: a site audit and a bulk audit.
    $started = statute_seo_it_run( $editor, 'start-site-audit', array(), false );
    $job_id  = (string) ( $started['data']['job_id'] ?? '' );
    statute_seo_it_check( 200 === $started['status'] && '' !== $job_id, 'start-site-audit as editor: 200 with a job_id', $started );
    $status = statute_seo_it_job( $editor, $job_id );
    statute_seo_it_check( in_array( $status['data']['status'] ?? '', array( 'queued', 'running' ), true ), 'site audit job before the queue runs: ' . ( $status['data']['status'] ?? '?' ), $status );
    $runs = statute_seo_it_run_queue( array( ( new SiteAuditBatchJob() )->get_hook() ) );
    statute_seo_it_check( $runs > 0, 'Action Scheduler ran the site audit batches (' . $runs . ' queue runs)' );
    $status = statute_seo_it_job( $editor, $job_id );
    $report = statute_seo_it_run( $editor, 'get-site-audit', array(), true );
    statute_seo_it_check( 'complete' === ( $status['data']['status'] ?? '' ), 'site audit job after the queue: complete', $status );
    statute_seo_it_check( 200 === $report['status'] && ( $status['data']['result'] ?? null ) === $report['data'], 'the complete job result equals get-site-audit' );

    $other = statute_seo_it_job( $subscriber, $job_id );
    statute_seo_it_check( 'job_not_found' === ( $other['data']['code'] ?? '' ), 'another user reading the job: job_not_found', $other );
    $by_admin = statute_seo_it_job( $admin, $job_id );
    statute_seo_it_check( 'complete' === ( $by_admin['data']['status'] ?? '' ), 'an administrator reads the job', $by_admin );

    $user = get_user_by( 'id', $editor );
    $user->add_cap( 'statute_seo_site_auditor', false );
    $revoked = statute_seo_it_job( $editor, $job_id );
    $user->remove_cap( 'statute_seo_site_auditor' );
    statute_seo_it_check( 'job_not_found' === ( $revoked['data']['code'] ?? '' ), 'the starting editor without the Site Auditor capability: job_not_found', $revoked );
    $restored = statute_seo_it_job( $editor, $job_id );
    statute_seo_it_check( 'complete' === ( $restored['data']['status'] ?? '' ), 'the capability back: the job reads again', $restored );

    // A bulk audit counts an audit from the second it was queued in as done; the update above audited the post.
    sleep( 1 );
    $bulk    = statute_seo_it_run( $editor, 'start-bulk-audit', array( 'post_ids' => array( $post_id ) ), false );
    $bulk_id = (string) ( $bulk['data']['job_id'] ?? '' );
    statute_seo_it_check( 200 === $bulk['status'] && array( $post_id ) === ( $bulk['data']['queued'] ?? null ), 'start-bulk-audit as editor: 200, the post queued', $bulk );
    $status = statute_seo_it_job( $editor, $bulk_id );
    statute_seo_it_check( 'queued' === ( $status['data']['status'] ?? '' ), 'bulk audit job before the queue runs: queued', $status );
    $runs   = statute_seo_it_run_queue( array( ( new BulkAuditFanOutJob() )->get_hook(), ( new RunAuditJob() )->get_hook() ) );
    $status = statute_seo_it_job( $editor, $bulk_id );
    statute_seo_it_check( 'complete' === ( $status['data']['status'] ?? '' ) && is_int( $status['data']['result']['posts'][0]['score'] ?? null ), 'bulk audit job after ' . $runs . ' queue runs: complete with the post score', $status );
}

$GLOBALS['statute_seo_it_failures'] = 0;

if ( 'setup' === ( $args[0] ?? 'check' ) ) {
    statute_seo_it_setup();
    return;
}

statute_seo_it_checks();
if ( $GLOBALS['statute_seo_it_failures'] > 0 ) {
    WP_CLI::error( $GLOBALS['statute_seo_it_failures'] . ' check(s) failed.' );
}
WP_CLI::success( 'All checks passed.' );
