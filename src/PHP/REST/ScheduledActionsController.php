<?php
namespace SeoMaestro\REST;

use ActionScheduler_Store;
use Exception;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoint for SEO Maestro scheduled actions (Action Scheduler jobs).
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
    private const SEO_MAESTRO_HOOKS = array(
        'seo_maestro_optimize_post',
        'seo_maestro_run_audit_post',
        'seo_maestro_migrate_plugin',
        'seo_maestro_site_audit_batch',
        'seo_maestro_indexnow_batch_submit',
    );

    /**
     * Register routes.
     *
     * @since 1.0.0 Added single cancel/delete and bulk run/cancel/delete endpoints.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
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
                'seo-maestro/v1',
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
                'seo-maestro/v1',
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
     * Return SEO Maestro scheduled actions from Action Scheduler.
     *
     * @param WP_REST_Request $_request Request object.
     * @return WP_REST_Response
     */
    public function get_actions( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $jobs = array();

        if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
            return new WP_REST_Response( array( 'jobs' => $jobs ), 200 );
        }

        foreach ( self::SEO_MAESTRO_HOOKS as $hook ) {
            $actions = as_get_scheduled_actions(
                array(
                    'hook'     => $hook,
                    'per_page' => 50,
                    'orderby'  => 'date',
                    'order'    => 'DESC',
                )
            );

            foreach ( $actions as $action_id => $action ) {
                $status = 'pending';
                if ( method_exists( $action, 'get_status' ) ) {
                    $status = $action->get_status();
                }

                $schedule = $action->get_schedule();
                $next_run = '';
                if ( method_exists( $schedule, 'get_date' ) && $schedule->get_date() ) {
                    $next_run = $schedule->get_date()->format( 'Y-m-d H:i:s' );
                }

                $jobs[] = array(
                    'id'      => $action_id,
                    'name'    => $hook,
                    'status'  => $status,
                    'nextRun' => $next_run,
                    'lastRun' => '',
                    'args'    => $action->get_args(),
                );
            }
        }

        usort(
            $jobs,
            function ( $a, $b ) {
                return $b['id'] - $a['id'];
            }
        );

        return new WP_REST_Response( array( 'jobs' => array_slice( $jobs, 0, 100 ) ), 200 );
    }

    /**
     * Run a single scheduled action immediately.
     *
     * @since 1.0.0 Refactored to share implementation with cancel/delete.
     *
     * @param WP_REST_Request $request Request with `id` integer param.
     *
     * @return WP_REST_Response
     */
    public function run_action( WP_REST_Request $request ) {
        return $this->single_action_response(
            (int) $request->get_param( 'id' ),
            'run',
            __( 'Action executed successfully.', 'seo-maestro' )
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
            __( 'Action cancelled.', 'seo-maestro' )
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
            __( 'Action deleted.', 'seo-maestro' )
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
                'message' => $result['error'] ?? __( 'Operation failed.', 'seo-maestro' ),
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
     * and the bulk loop share one implementation.
     *
     * @since 1.0.0
     *
     * @param int    $action_id Action Scheduler action ID.
     * @param string $operation One of `run`, `cancel`, `delete`.
     *
     * @return array<string, mixed> `success` bool, plus `error`/`status` on failure.
     */
    private function apply_action_operation( int $action_id, string $operation ): array {
        if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
            return array(
                'success' => false,
                'status'  => 400,
                'error'   => __( 'Action Scheduler is not available.', 'seo-maestro' ),
            );
        }

        $store = ActionScheduler_Store::instance();
        try {
            $action = $store->fetch_action( $action_id );
        } catch ( Exception $e ) {
            return array(
                'success' => false,
                'status'  => 404,
                'error'   => __( 'Action not found.', 'seo-maestro' ),
            );
        }

        if ( ! $action || ! $action->get_hook() ) {
            return array(
                'success' => false,
                'status'  => 404,
                'error'   => __( 'Action not found.', 'seo-maestro' ),
            );
        }

        if ( ! in_array( $action->get_hook(), self::SEO_MAESTRO_HOOKS, true ) ) {
            return array(
                'success' => false,
                'status'  => 403,
                'error'   => __( 'This action does not belong to SEO Maestro.', 'seo-maestro' ),
            );
        }

        try {
            switch ( $operation ) {
                case 'run':
                    do_action_ref_array( $action->get_hook(), $action->get_args() );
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
                        'error'   => __( 'Unknown operation.', 'seo-maestro' ),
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
     * Permission callback; requires manage_options.
     *
     * @param WP_REST_Request $_request Request object.
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return current_user_can( 'seo_maestro_status_tools' ) || current_user_can( 'manage_options' );
    }
}
