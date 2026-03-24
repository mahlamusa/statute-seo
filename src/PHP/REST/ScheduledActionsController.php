<?php
namespace SeoMaestro\REST;

/**
 * REST endpoint for SEO Maestro scheduled actions (Action Scheduler jobs).
 */
class ScheduledActionsController {

	/**
	 * Register GET /scheduled-actions route.
	 */
	public function register_routes(): void {
		register_rest_route(
			'seo-maestro/v1',
			'/scheduled-actions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_actions' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	/**
	 * Return SEO Maestro scheduled actions from Action Scheduler.
	 *
	 * @param \WP_REST_Request $_request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_actions( \WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$jobs = array();

		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return new \WP_REST_Response( array( 'jobs' => $jobs ), 200 );
		}

		$hooks = array(
			'seo_maestro_optimize_post',
			'seo_maestro_run_audit_post',
			'seo_maestro_migrate_plugin',
			'seo_maestro_site_audit_batch',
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

				$schedule   = $action->get_schedule();
				$next_run   = '';
				$last_run   = '';
				if ( method_exists( $schedule, 'get_date' ) && $schedule->get_date() ) {
					$next_run = $schedule->get_date()->format( 'Y-m-d H:i:s' );
				}

				$args = $action->get_args();

				$jobs[] = array(
					'id'       => $action_id,
					'name'     => $hook,
					'status'   => $status,
					'nextRun'  => $next_run,
					'lastRun'  => $last_run,
					'args'     => $args,
				);
			}
		}

		// Sort by ID descending (most recent first).
		usort(
			$jobs,
			function ( $a, $b ) {
				return $b['id'] - $a['id'];
			}
		);

		return new \WP_REST_Response( array( 'jobs' => array_slice( $jobs, 0, 100 ) ), 200 );
	}

	/**
	 * Permission callback; requires manage_options.
	 *
	 * @param \WP_REST_Request $_request Request object.
	 * @return bool
	 */
	public function check_permission( \WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return current_user_can( 'manage_options' );
	}
}
