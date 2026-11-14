<?php
/**
 * Writing tools REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Writing\CustomTemplates;
use StatuteSeo\Writing\ProductContext;
use StatuteSeo\Writing\ToolCatalog;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/write/tools`: the writing tools library.
 *
 * - `GET /write/tools` answers `{ available, categories, tools, commands,
 *   tones, templates }`:
 *   the built-in tools from Statute Cloud (`available` is false, with an
 *   `error` code when it could not be asked, when the catalogue is not there
 *   yet), Statute Cloud's inline commands and rewrite tones, and the site's
 *   custom templates without their instructions.
 * - `GET /write/tools/product?post_id=` answers the product facts that
 *   prefill the Product tools, or `{ product: null }`.
 *
 * Both need the Content Optimizer capability or `manage_options`; the
 * product facts also need the right to edit the product.
 *
 * @since 1.0.0
 */
class WritingToolsController {

    /**
     * Built-in tool catalogue.
     *
     * @since 1.0.0
     *
     * @var ToolCatalog
     */
    private ToolCatalog $catalog;

    /**
     * Custom template store.
     *
     * @since 1.0.0
     *
     * @var CustomTemplates
     */
    private CustomTemplates $templates;

    /**
     * Product facts reader.
     *
     * @since 1.0.0
     *
     * @var ProductContext
     */
    private ProductContext $products;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ToolCatalog     $catalog   Built-in tool catalogue.
     * @param CustomTemplates $templates Custom template store.
     * @param ProductContext  $products  Product facts reader.
     */
    public function __construct( ToolCatalog $catalog, CustomTemplates $templates, ProductContext $products ) {
        $this->catalog   = $catalog;
        $this->templates = $templates;
        $this->products  = $products;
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
            '/write/tools',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'list_tools' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/write/tools/product',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'product' ),
                'permission_callback' => array( $this, 'check_product_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'minimum'           => 1,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );
    }

    /**
     * Whether the current user may write with AI.
     *
     * @since 1.0.0
     *
     * @return bool True with the Content Optimizer capability or `manage_options`.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may write with AI for the product in the request.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `post_id`.
     *
     * @return bool True when the user may write and may edit the product.
     */
    public function check_product_permission( WP_REST_Request $request ): bool {
        return $this->check_permission() && current_user_can( 'edit_post', (int) $request->get_param( 'post_id' ) );
    }

    /**
     * The tools library.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response `{ available, categories, tools, commands, tones, templates, error? }`.
     */
    public function list_tools(): WP_REST_Response {
        $templates = array_map(
            static function ( array $template ): array {
                unset( $template['instructions'], $template['uid'] );
                return $template;
            },
            $this->templates->all()
        );

        return new WP_REST_Response( $this->catalog->get() + array( 'templates' => $templates ), 200 );
    }

    /**
     * The facts about a product.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `post_id`.
     *
     * @return WP_REST_Response `{ product }`, null when it is not a WooCommerce product.
     */
    public function product( WP_REST_Request $request ): WP_REST_Response {
        return new WP_REST_Response( array( 'product' => $this->products->for_product( (int) $request->get_param( 'post_id' ) ) ), 200 );
    }
}
