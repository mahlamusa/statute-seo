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
     * Register routes.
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

        register_rest_route(
            'seo-maestro/v1',
            '/scheduled-actions/run',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'run_action' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'id' => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'validate_callback' => function ( $v ) {
                            return is_numeric( $v ) && (int) $v > 0;
                        },
                    ),
                ),
            )
        );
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

        $hooks = array(
            'seo_maestro_optimize_post',
            'seo_maestro_run_audit_post',
            'seo_maestro_migrate_plugin',
            'seo_maestro_site_audit_batch',
            'seo_maestro_indexnow_batch_submit',
        );

        foreach ( $hooks as $hook ) {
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
     * Run a scheduled action immediately.
     *
     * @param WP_REST_Request $request Request with id param.
     * @return WP_REST_Response
     */
    public function run_action( WP_REST_Request $request ) {
        $action_id = (int) $request->get_param( 'id' );

        if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
            return new WP_REST_Response(
                array( 'error' => __( 'Action Scheduler is not available.', 'seo-maestro' ) ),
                400
            );
        }

        $store = ActionScheduler_Store::instance();
        try {
            $action = $store->fetch_action( $action_id );
        } catch ( Exception $e ) {
            return new WP_REST_Response(
                array( 'error' => __( 'Action not found.', 'seo-maestro' ) ),
                404
            );
        }

        if ( ! $action || ! $action->get_hook() ) {
            return new WP_REST_Response(
                array( 'error' => __( 'Action not found.', 'seo-maestro' ) ),
                404
            );
        }

        // Execute the action's hook with its arguments.
        try {
            do_action_ref_array( $action->get_hook(), $action->get_args() );
            $store->mark_complete( $action_id );
        } catch ( Throwable $e ) {
            $store->mark_failure( $action_id );
            return new WP_REST_Response(
                array(
                    'error'   => __( 'Action failed to execute.', 'seo-maestro' ),
                    'message' => $e->getMessage(),
                ),
                500
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Action executed successfully.', 'seo-maestro' ),
            ),
            200
        );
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
