<?php
namespace StatuteSeo\REST;

use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Frontend\SchemaOutput;
use StatuteSeo\Frontend\TwitterCardType;
use StatuteSeo\Meta\PrimaryTerm;
use StatuteSeo\Services\PostAccess;
use StatuteSeo\Services\PostSeoFields;
use StatuteSeo\Utils\PostTypeLabels;
use StatuteSeo\Utils\TitleTemplate;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints used by the universal SEO drawer to read/write post SEO meta.
 *
 * Mirrors the term and user controllers' shape so the drawer can talk to all
 * three object types through one client.
 *
 * @since 1.0.0
 */
class PostSettingsController {

    /**
     * SEO fields of posts.
     *
     * @since 1.0.0
     *
     * @var PostSeoFields
     */
    private PostSeoFields $fields;

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->fields = new PostSeoFields();
    }

    /**
     * Register routes used by the universal drawer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/posts/(?P<id>\d+)/settings',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_settings' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'save_settings' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
            )
        );
    }

    /**
     * Permission gate: must be able to edit the post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $request ): bool {
        return PostAccess::can_edit( (int) $request->get_param( 'id' ) );
    }

    /**
     * Return SEO field values for a single post, plus display label, URL, and
     * the resolved global title/description templates for placeholder display.
     *
     * `type_label` is the singular label of the post's type, such as Page or
     * Article, which the drawer header names the post by.
     *
     * The defaults also carry the site X (Twitter) card type, which the
     * drawer shows as selected while the post has no card type of its own,
     * and the article type the post takes without a schema type of its own,
     * which the Schema tab names and the JSON-LD preview shows (empty when
     * the post outputs no article schema, such as a product or, with the
     * Rich Snippet module off, a page).
     * `schema_type_editable` says whether a schema type picked on the post is
     * output, which only holds while the Rich Snippet module is on.
     * `schema_types_beside_article` lists the complex types the front end
     * prints next to a plain Article for this post, so the preview shows both
     * (empty when it prints a complex type alone).
     * `schema_types_printing_nothing` lists the complex types that print
     * nothing for this post, such as FAQ without questions.
     * `categories` lists the saved categories the primary category can be
     * chosen from.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` URL param.
     *
     * @return WP_REST_Response
     */
    public function get_settings( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );
        $post    = get_post( $post_id );
        if ( ! $post ) {
            return new WP_REST_Response( array( 'message' => 'Post not found' ), 404 );
        }

        $fields = $this->fields->read( $post_id );

        $thumbnail_id       = get_post_thumbnail_id( $post_id );
        $featured_image_url = $thumbnail_id ? wp_get_attachment_image_url( $thumbnail_id, 'full' ) : '';
        $default_schema     = RichSnippet::get_default_schema_type( $post_id );

        return new WP_REST_Response(
            array(
                'fields'                        => $fields,
                'label'                         => $post->post_title,
                'type_label'                    => PostTypeLabels::singular( $post->post_type ),
                'url'                           => get_permalink( $post_id ),
                'defaults'                      => array(
                    '_statute_seo_title'            => TitleTemplate::resolve_title( $post ),
                    '_statute_seo_meta_description' => TitleTemplate::resolve_description( $post ),
                    'featured_image'                => $featured_image_url ? $featured_image_url : '',
                    TwitterCardType::META_KEY       => TwitterCardType::site_default(),
                    '_statute_seo_schema_type'      => RichSnippet::is_article_type( $default_schema ) ? $default_schema : '',
                ),
                'templates'                     => array(
                    '_statute_seo_title'            => TitleTemplate::get_title_template( $post->post_type ),
                    '_statute_seo_meta_description' => TitleTemplate::get_description_template( $post->post_type ),
                ),
                'categories'                    => PrimaryTerm::category_options( $post ),
                'schema_type_editable'          => RichSnippet::is_module_enabled(),
                'schema_types_beside_article'   => SchemaOutput::prints_article_beside_complex_type( $post ) ? RichSnippet::complex_types() : array(),
                'schema_types_printing_nothing' => RichSnippet::empty_complex_types( $post ),
            ),
            200
        );
    }

    /**
     * Persist SEO fields for a single post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request body should be `{ fields: { key: value, ... } }`.
     *
     * @return WP_REST_Response
     */
    public function save_settings( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );
        if ( ! get_post( $post_id ) ) {
            return new WP_REST_Response( array( 'message' => 'Post not found' ), 404 );
        }

        $fields = $request->get_param( 'fields' );
        if ( ! is_array( $fields ) ) {
            return new WP_REST_Response( array( 'message' => 'Missing fields object' ), 400 );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'score'   => $this->fields->save( $post_id, $fields ),
            ),
            200
        );
    }
}
