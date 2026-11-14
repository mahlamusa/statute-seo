<?php
/**
 * Writing history REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Writing\HistoryFilter;
use StatuteSeo\Writing\HistoryPresenter;
use StatuteSeo\Writing\HistoryRepository;
use StatuteSeo\Writing\RunKinds;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/write/history`: the Content AI history of the AI page and the drawer.
 *
 * - `GET /write/history` answers a page of runs, newest first:
 *   `{ items, total, page, per_page, pages }`. Filters: `user_id` (administrators
 *   only), `post_id`, `kind`, `tool`, `from` and `to` (`Y-m-d`), `search`.
 * - `GET /write/history/filters` answers the filter options:
 *   `{ can_view_all, kinds, tools, users }` (`users` only for administrators).
 * - `GET /write/history/{id}` answers one run with its full output, input and sources.
 *
 * Every route needs the Content Optimizer capability or `manage_options`,
 * like the writing routes. A user sees their own runs; a user with
 * `manage_options` sees everyone's. Another user's run answers 404, as if
 * it did not exist.
 *
 * @since 1.0.0
 */
class WritingHistoryController {

    /**
     * Runs per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 20;

    /**
     * Request parameters that filter the list.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const FILTERS = array( 'user_id', 'post_id', 'kind', 'tool', 'from', 'to', 'search' );

    /**
     * History repository.
     *
     * @since 1.0.0
     *
     * @var HistoryRepository
     */
    private HistoryRepository $history;

    /**
     * History presenter.
     *
     * @since 1.0.0
     *
     * @var HistoryPresenter
     */
    private HistoryPresenter $presenter;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param HistoryRepository $history   History repository.
     * @param HistoryPresenter  $presenter History presenter.
     */
    public function __construct( HistoryRepository $history, HistoryPresenter $presenter ) {
        $this->history   = $history;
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
            '/write/history',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'index' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'page' => array(
                        'type'    => 'integer',
                        'minimum' => 1,
                        'default' => 1,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/write/history/filters',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'filters' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/write/history/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'show' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Whether the current user may read the history.
     *
     * @since 1.0.0
     *
     * @return bool True with the Content Optimizer capability or `manage_options`.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * A page of runs.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `page` and the filters.
     *
     * @return WP_REST_Response 200 with `{ items, total, page, per_page, pages }`.
     */
    public function index( WP_REST_Request $request ): WP_REST_Response {
        $page   = max( 1, (int) $request->get_param( 'page' ) );
        $params = array();
        foreach ( self::FILTERS as $name ) {
            $params[ $name ] = $request->get_param( $name );
        }
        $filter = HistoryFilter::from_params( $params, get_current_user_id(), $this->can_view_all() );
        $found  = $this->history->search( $filter, $page, self::PER_PAGE );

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
     * @return WP_REST_Response 200 with `{ can_view_all, kinds, tools, users }`.
     */
    public function filters(): WP_REST_Response {
        $see_all = $this->can_view_all();

        return new WP_REST_Response(
            array(
                'can_view_all' => $see_all,
                'kinds'        => RunKinds::ALL,
                'tools'        => $this->history->tools( $see_all ? 0 : get_current_user_id() ),
                'users'        => $see_all ? $this->presenter->users( $this->history->user_ids() ) : array(),
            ),
            200
        );
    }

    /**
     * One run.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id`.
     *
     * @return WP_REST_Response 200 with the run, or 404 when there is none the user may see.
     */
    public function show( WP_REST_Request $request ): WP_REST_Response {
        $run = $this->history->find( (int) $request->get_param( 'id' ) );
        if ( null === $run || ( ! $this->can_view_all() && get_current_user_id() !== $run['user_id'] ) ) {
            return new WP_REST_Response(
                array(
                    'code'    => 'run_not_found',
                    'message' => __( 'This run is not in your history. It may have been deleted.', 'statute-seo' ),
                ),
                404
            );
        }

        return new WP_REST_Response( $this->presenter->present( $run ), 200 );
    }

    /**
     * Whether the current user sees every user's runs.
     *
     * @since 1.0.0
     *
     * @return bool True for a user with `manage_options`.
     */
    private function can_view_all(): bool {
        return current_user_can( 'manage_options' );
    }
}
