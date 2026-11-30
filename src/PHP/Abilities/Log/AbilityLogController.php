<?php
/**
 * AI agent log REST controller.
 *
 * @package StatuteSeo\Abilities\Log
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Log;

use StatuteSeo\Utils\UserOptions;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/ability-log`: the Status & Tools > Logs > AI agent tab.
 *
 * - `GET /ability-log` answers a page of rows, newest first:
 *   `{ items, total, page, per_page, pages }`. Filters: `user_id` and
 *   `ability`.
 * - `GET /ability-log/filters` answers the filter options: `{ users, abilities }`.
 *
 * Both need the Status & Tools capability or `manage_options`, like the
 * other logs. Registered whether or not the AI Agent Access module is on, so
 * the runs already logged stay visible.
 *
 * @since 1.0.0
 */
class AbilityLogController {

    /**
     * Rows per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 20;

    /**
     * Agent log.
     *
     * @since 1.0.0
     *
     * @var AbilityLogRepository
     */
    private AbilityLogRepository $log;

    /**
     * Presenter.
     *
     * @since 1.0.0
     *
     * @var AbilityLogPresenter
     */
    private AbilityLogPresenter $presenter;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param AbilityLogRepository $log       Agent log.
     * @param AbilityLogPresenter  $presenter Presenter.
     */
    public function __construct( AbilityLogRepository $log, AbilityLogPresenter $presenter ) {
        $this->log       = $log;
        $this->presenter = $presenter;
    }

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/ability-log',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'index' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'page'    => array(
                        'type'    => 'integer',
                        'minimum' => 1,
                        'default' => 1,
                    ),
                    'user_id' => array(
                        'type'    => 'integer',
                        'minimum' => 0,
                        'default' => 0,
                    ),
                    'ability' => array(
                        'type'      => 'string',
                        'maxLength' => 100,
                        'default'   => '',
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/ability-log/filters',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'filters' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Whether the current user may read the log.
     *
     * @since 1.0.0
     *
     * @return bool True with the Status & Tools capability or `manage_options`.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_status_tools' ) || current_user_can( 'manage_options' );
    }

    /**
     * A page of rows.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `page`, `user_id` and `ability`.
     *
     * @return WP_REST_Response 200 with `{ items, total, page, per_page, pages }`.
     */
    public function index( WP_REST_Request $request ): WP_REST_Response {
        $page  = max( 1, (int) $request->get_param( 'page' ) );
        $found = $this->log->search( max( 0, (int) $request->get_param( 'user_id' ) ), (string) $request->get_param( 'ability' ), $page, self::PER_PAGE );

        return new WP_REST_Response(
            array(
                'items'    => array_map( array( $this->presenter, 'present' ), $found['items'] ),
                'total'    => $found['total'],
                'page'     => $page,
                'per_page' => self::PER_PAGE,
                'pages'    => (int) ceil( $found['total'] / self::PER_PAGE ),
            ),
            200
        );
    }

    /**
     * The filter options.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response 200 with `{ users, abilities }`.
     */
    public function filters(): WP_REST_Response {
        return new WP_REST_Response(
            array(
                'users'     => UserOptions::from_ids( $this->log->user_ids() ),
                'abilities' => $this->log->abilities(),
            ),
            200
        );
    }
}
