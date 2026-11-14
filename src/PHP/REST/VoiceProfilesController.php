<?php
/**
 * Voice profiles REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Writing\VoiceProfiles;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/voices`: list, create, update and delete voice profiles.
 *
 * - `GET /voices` lists the profiles for the voice picker. Anyone who may use
 *   Content AI gets `id`, `name` and `is_default`; a user who manages AI
 *   templates gets every field.
 * - `POST /voices`, `PUT /voices/{id}` and `DELETE /voices/{id}` need the
 *   Manage AI templates capability (administrators by default) or
 *   `manage_options`. Fields are cleaned by the profile store, which is the
 *   only code that writes the profiles.
 *
 * @since 1.0.0
 */
class VoiceProfilesController {

    /**
     * Voice profile store.
     *
     * @since 1.0.0
     *
     * @var VoiceProfiles
     */
    private VoiceProfiles $voices;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param VoiceProfiles $voices Voice profile store.
     */
    public function __construct( VoiceProfiles $voices ) {
        $this->voices = $voices;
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
            '/voices',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'list_voices' ),
                    'permission_callback' => array( $this, 'check_read_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create' ),
                    'permission_callback' => array( $this, 'check_manage_permission' ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/voices/(?P<id>[A-Za-z0-9-]+)',
            array(
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update' ),
                    'permission_callback' => array( $this, 'check_manage_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete' ),
                    'permission_callback' => array( $this, 'check_manage_permission' ),
                ),
            )
        );
    }

    /**
     * Whether the current user may use Content AI, and so pick a voice.
     *
     * @since 1.0.0
     *
     * @return bool True with the Content Optimizer capability or `manage_options`.
     */
    public function check_read_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may change voice profiles.
     *
     * @since 1.0.0
     *
     * @return bool True with the Manage AI templates capability or `manage_options`.
     */
    public function check_manage_permission(): bool {
        return current_user_can( 'statute_seo_ai_templates' ) || current_user_can( 'manage_options' );
    }

    /**
     * List the profiles.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response `{ voices, max }`.
     */
    public function list_voices(): WP_REST_Response {
        $voices = $this->voices->all();
        if ( ! $this->check_manage_permission() ) {
            $voices = array_map(
                static function ( array $voice ): array {
                    return array_intersect_key( $voice, array_flip( array( 'id', 'name', 'is_default' ) ) );
                },
                $voices
            );
        }

        return new WP_REST_Response(
            array(
                'voices' => $voices,
                'max'    => VoiceProfiles::MAX_PROFILES,
            ),
            200
        );
    }

    /**
     * Create a profile.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the profile fields and `is_default`.
     *
     * @return WP_REST_Response 201 with the profile, or the error.
     */
    public function create( WP_REST_Request $request ): WP_REST_Response {
        $profile = $this->voices->create( (array) $request->get_json_params(), (bool) $request->get_param( 'is_default' ) );

        return is_wp_error( $profile ) ? $this->error( $profile ) : new WP_REST_Response( $profile, 201 );
    }

    /**
     * Update a profile.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id`, the profile fields and `is_default`.
     *
     * @return WP_REST_Response 200 with the profile, or the error.
     */
    public function update( WP_REST_Request $request ): WP_REST_Response {
        $profile = $this->voices->update( (string) $request->get_param( 'id' ), (array) $request->get_json_params(), (bool) $request->get_param( 'is_default' ) );

        return is_wp_error( $profile ) ? $this->error( $profile ) : new WP_REST_Response( $profile, 200 );
    }

    /**
     * Delete a profile.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id`.
     *
     * @return WP_REST_Response 200 with `{ deleted: true }`, or the error.
     */
    public function delete( WP_REST_Request $request ): WP_REST_Response {
        $deleted = $this->voices->delete( (string) $request->get_param( 'id' ) );

        return is_wp_error( $deleted ) ? $this->error( $deleted ) : new WP_REST_Response( array( 'deleted' => true ), 200 );
    }

    /**
     * A store error as a response.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error with a `status` in its data.
     *
     * @return WP_REST_Response Response with `code` and `message`.
     */
    private function error( WP_Error $error ): WP_REST_Response {
        $data = $error->get_error_data();

        return new WP_REST_Response(
            array(
                'code'    => $error->get_error_code(),
                'message' => $error->get_error_message(),
            ),
            is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400
        );
    }
}
