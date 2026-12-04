<?php
namespace StatuteSeo\REST;

use ActionScheduler_Logger;
use ActionScheduler_Store;
use Exception;
use StatuteSeo\Services\SiteWideAccess;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoint for Statute SEO scheduled actions (Action Scheduler jobs).
 *
 * @since 1.0.0
 */
class ScheduledActionsController {

    /**
     * Action Scheduler hooks managed by this plugin.
     *
     * The listing endpoint already restricts to these; every mutating
     * endpoint (run/cancel/delete) re-checks per action so a client cannot
     * post an ID belonging to another plugin's queue.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const STATUTE_SEO_HOOKS = array(
        'statute_seo_run_audit_post',
        'statute_seo_migrate_plugin',
        'statute_seo_site_audit_batch',
        'statute_seo_indexnow_batch_submit',
        'statute_seo_record_score_snapshot',
        'statute_seo_hourly_maintenance',
    );

    /**
     * Hooks whose actions only users who can make site-wide changes may run.
     *
     * A migration action re-imports redirects, settings, role capabilities
     * and robots.txt from its stored args, so running it needs the same
     * permission as starting a migration. Cancelling or deleting it does not.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const SITE_WIDE_HOOKS = array(
        'statute_seo_migrate_plugin',
    );

    /**
     * Register routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/scheduled-actions',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_actions' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        $single_id_args = array(
            'id' => array(
                'type'              => 'integer',
                'required'          => true,
                'validate_callback' => function ( $v ) {
                    return is_numeric( $v ) && (int) $v > 0;
                },
            ),
        );

        $bulk_ids_args = array(
            'ids' => array(
                'type'              => 'array',
                'required'          => true,
                'items'             => array( 'type' => 'integer' ),
                'validate_callback' => function ( $v ) {
                    return is_array( $v ) && count( $v ) > 0;
                },
            ),
        );

        $single_routes = array(
            'run'    => 'run_action',
            'cancel' => 'cancel_action',
            'delete' => 'delete_action',
        );
        foreach ( $single_routes as $slug => $callback ) {
            register_rest_route(
                'statute-seo/v1',
                '/scheduled-actions/' . $slug,
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, $callback ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => $single_id_args,
                )
            );
        }

        $bulk_routes = array(
            'bulk-run'    => 'bulk_run',
            'bulk-cancel' => 'bulk_cancel',
            'bulk-delete' => 'bulk_delete',
        );
        foreach ( $bulk_routes as $slug => $callback ) {
            register_rest_route(
                'statute-seo/v1',
                '/scheduled-actions/' . $slug,
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, $callback ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => $bulk_ids_args,
                )
            );
        }
    }

    /**
     * Return Statute SEO scheduled actions from Action Scheduler.
     *
     * Pending actions carry their next run as an ISO 8601 UTC time with its
     * offset, which the page shows in the browser's time zone. Actions that
     * already ran or were cancelled have no next run and carry their last
     * Action Scheduler log message, such as action complete or the error a
     * failed action logged, as their last result. Each action says whether
     * the current user may run it, so the page hides Run where it would fail.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object.
     *
     * @return WP_REST_Response
     */
    public function get_actions( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $jobs  = array();
        $store = ActionScheduler_Store::instance();

        foreach ( self::STATUTE_SEO_HOOKS as $hook ) {
            $actions = as_get_scheduled_actions(
                array(
                    'hook'     => $hook,
                    'per_page' => 50,
                    'orderby'  => 'date',
                    'order'    => 'DESC',
                )
            );

            foreach ( $actions as $action_id => $action ) {
                // Action objects do not carry their status; the store does.
                $status = $store->get_status( $action_id );

                $schedule = $action->get_schedule();
                $next_run = '';
                if ( 'pending' === $status && method_exists( $schedule, 'get_date' ) && $schedule->get_date() ) {
                    $next_run = $schedule->get_date()->format( 'c' );
                }

                $jobs[] = array(
                    'id'          => $action_id,
                    'name'        => $hook,
                    'status'      => $status,
                    'next_run'    => $next_run,
                    'last_result' => '',
                    'args'        => $action->get_args(),
                    'can_run'     => $this->can_run( $hook ),
                );
            }
        }

        usort(
            $jobs,
            function ( $a, $b ) {
                return $b['id'] - $a['id'];
            }
        );

        $jobs   = array_slice( $jobs, 0, 100 );
        $logger = ActionScheduler_Logger::instance();
        foreach ( $jobs as $index => $job ) {
            if ( 'pending' !== $job['status'] ) {
                $jobs[ $index ]['last_result'] = $this->last_log_message( $logger, (int) $job['id'] );
            }
        }

        return new WP_REST_Response( array( 'jobs' => $jobs ), 200 );
    }

    /**
     * The newest Action Scheduler log message for an action.
     *
     * @since 1.0.0
     *
     * @param ActionScheduler_Logger $logger    Action Scheduler logger.
     * @param int                    $action_id Action ID.
     *
     * @return string The message, or an empty string when the action has no log entries.
     */
    private function last_log_message( ActionScheduler_Logger $logger, int $action_id ): string {
        $entries = $logger->get_logs( $action_id );
        $last    = $entries ? end( $entries ) : null;

        return $last ? (string) $last->get_message() : '';
    }

    /**
     * Whether the current user may run actions of a hook.
     *
     * @since 1.0.0
     *
     * @param string $hook Action Scheduler hook.
     *
     * @return bool False for a site-wide hook when the user cannot make site-wide changes.
     */
    private function can_run( string $hook ): bool {
        return ! in_array( $hook, self::SITE_WIDE_HOOKS, true ) || SiteWideAccess::can_manage();
    }

    /**
     * Run a single scheduled action immediately.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` integer param.
     *
     * @return WP_REST_Response
     */
    public function run_action( WP_REST_Request $request ) {
        return $this->single_action_response(
            (int) $request->get_param( 'id' ),
            'run',
            __( 'Action executed successfully.', 'statute-seo' )
        );
    }

    /**
     * Cancel a single scheduled action.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` integer param.
     *
     * @return WP_REST_Response
     */
    public function cancel_action( WP_REST_Request $request ) {
        return $this->single_action_response(
            (int) $request->get_param( 'id' ),
            'cancel',
            __( 'Action cancelled.', 'statute-seo' )
        );
    }

    /**
     * Delete a single scheduled action row.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` integer param.
     *
     * @return WP_REST_Response
     */
    public function delete_action( WP_REST_Request $request ) {
        return $this->single_action_response(
            (int) $request->get_param( 'id' ),
            'delete',
            __( 'Action deleted.', 'statute-seo' )
        );
    }

    /**
     * Run a single action operation and shape the response.
     *
     * @since 1.0.0
     *
     * @param int    $action_id       Action Scheduler ID.
     * @param string $operation       One of `run`, `cancel`, `delete`.
     * @param string $success_message Localised success message.
     *
     * @return WP_REST_Response
     */
    private function single_action_response( int $action_id, string $operation, string $success_message ): WP_REST_Response {
        $result = $this->apply_action_operation( $action_id, $operation );
        if ( true === $result['success'] ) {
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'message' => $success_message,
                ),
                200
            );
        }
        return new WP_REST_Response( array( 'error' => $result['error'] ?? '' ), $result['status'] );
    }

    /**
     * Run several scheduled actions immediately.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `ids` integer array param.
     *
     * @return WP_REST_Response
     */
    public function bulk_run( WP_REST_Request $request ) {
        return new WP_REST_Response( $this->apply_bulk_operation( $request->get_param( 'ids' ), 'run' ), 200 );
    }

    /**
     * Cancel several scheduled actions.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `ids` integer array param.
     *
     * @return WP_REST_Response
     */
    public function bulk_cancel( WP_REST_Request $request ) {
        return new WP_REST_Response( $this->apply_bulk_operation( $request->get_param( 'ids' ), 'cancel' ), 200 );
    }

    /**
     * Delete several scheduled action rows.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `ids` integer array param.
     *
     * @return WP_REST_Response
     */
    public function bulk_delete( WP_REST_Request $request ) {
        return new WP_REST_Response( $this->apply_bulk_operation( $request->get_param( 'ids' ), 'delete' ), 200 );
    }

    /**
     * Iterate IDs and apply the chosen operation, collecting per-row results.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $ids       Raw IDs from the request.
     * @param string            $operation One of `run`, `cancel`, `delete`.
     *
     * @return array<string, mixed> Summary with `processed`, `succeeded`, `failed`, `errors`.
     */
    private function apply_bulk_operation( $ids, string $operation ): array {
        $ids       = array_filter( array_map( 'intval', is_array( $ids ) ? $ids : array() ) );
        $ids       = array_values( array_unique( $ids ) );
        $succeeded = 0;
        $errors    = array();

        foreach ( $ids as $action_id ) {
            $result = $this->apply_action_operation( $action_id, $operation );
            if ( true === $result['success'] ) {
                ++$succeeded;
                continue;
            }
            $errors[] = array(
                'id'      => $action_id,
                'message' => $result['error'] ?? __( 'Operation failed.', 'statute-seo' ),
            );
        }

        return array(
            'processed' => count( $ids ),
            'succeeded' => $succeeded,
            'failed'    => count( $errors ),
            'errors'    => $errors,
        );
    }

    /**
     * Apply one of `run`, `cancel`, `delete` to a single Action Scheduler row.
     *
     * Centralises Action Scheduler availability check, row fetch, and the
     * try/catch around the underlying operation so the single-action endpoints
     * and the bulk loop share one implementation. Running an action of a
     * site-wide hook without manage_options fails with a 403.
     *
     * @since 1.0.0
     *
     * @param int    $action_id Action Scheduler action ID.
     * @param string $operation One of `run`, `cancel`, `delete`.
     *
     * @return array<string, mixed> `success` bool, plus `error`/`status` on failure.
     */
    private function apply_action_operation( int $action_id, string $operation ): array {
        $store = ActionScheduler_Store::instance();
        try {
            $action = $store->fetch_action( $action_id );
        } catch ( Exception $e ) {
            return array(
                'success' => false,
                'status'  => 404,
                'error'   => __( 'Action not found.', 'statute-seo' ),
            );
        }

        if ( ! $action || ! $action->get_hook() ) {
            return array(
                'success' => false,
                'status'  => 404,
                'error'   => __( 'Action not found.', 'statute-seo' ),
            );
        }

        if ( ! in_array( $action->get_hook(), self::STATUTE_SEO_HOOKS, true ) ) {
            return array(
                'success' => false,
                'status'  => 403,
                'error'   => __( 'This action does not belong to Statute SEO.', 'statute-seo' ),
            );
        }

        if ( 'run' === $operation && ! $this->can_run( $action->get_hook() ) ) {
            return array(
                'success' => false,
                'status'  => 403,
                'error'   => __( 'Sorry, you are not allowed to run this action.', 'statute-seo' ),
            );
        }

        try {
            switch ( $operation ) {
                case 'run':
                    // Every allowed hook starts with statute_seo_, so the name is rebuilt on that literal prefix.
                    do_action_ref_array( 'statute_seo_' . substr( $action->get_hook(), strlen( 'statute_seo_' ) ), $action->get_args() );
                    $store->mark_complete( $action_id );
                    break;
                case 'cancel':
                    $store->cancel_action( $action_id );
                    break;
                case 'delete':
                    $store->delete_action( $action_id );
                    break;
                default:
                    return array(
                        'success' => false,
                        'status'  => 400,
                        'error'   => __( 'Unknown operation.', 'statute-seo' ),
                    );
            }
        } catch ( Throwable $e ) {
            if ( 'run' === $operation ) {
                $store->mark_failure( $action_id );
            }
            return array(
                'success' => false,
                'status'  => 500,
                'error'   => $e->getMessage(),
            );
        }

        return array( 'success' => true );
    }

    /**
     * Permission callback: Status & Tools or manage_options.
     *
     * Running a migration action also needs manage_options; that is checked
     * per action, because only the action says which hook it runs.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object.
     *
     * @return bool True when the current user may manage Statute SEO scheduled actions.
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return current_user_can( 'statute_seo_status_tools' ) || current_user_can( 'manage_options' );
    }
}
