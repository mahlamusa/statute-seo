<?php
namespace StatuteSeo\REST;

use StatuteSeo\Services\SiteWideAccess;
use StatuteSeo\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for exporting and importing plugin settings as JSON.
 *
 * Exposes `GET /statute-seo/v1/settings/export` and
 * `POST /statute-seo/v1/settings/import`.
 *
 * @since 1.0.0
 */
class ImportExportController {

    /**
     * Maximum accepted size, in bytes, for the raw import request body.
     */
    const MAX_IMPORT_BYTES = 1048576;

    /**
     * Register routes for export and import.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/settings/export',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'export' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'groups' => array(
                        'type'        => 'string',
                        'required'    => false,
                        'description' => 'Optional comma-separated list of group IDs to include.',
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/settings/import',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'import' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Return an export envelope containing settings filtered by optional groups.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object; may carry a `groups` query param.
     *
     * @return WP_REST_Response
     */
    public function export( WP_REST_Request $request ) {
        $groups_param = (string) $request->get_param( 'groups' );
        $groups       = array();
        if ( '' !== $groups_param ) {
            $groups = array_values(
                array_filter(
                    array_map( 'trim', explode( ',', $groups_param ) ),
                    static function ( $value ) {
                        return '' !== $value;
                    }
                )
            );
        }

        $payload = array(
            'statute_seo_export' => true,
            'version'            => defined( 'STATUTE_SEO_VERSION' ) ? STATUTE_SEO_VERSION : '0.0.0',
            'exported_at'        => gmdate( 'c' ),
            'settings'           => Settings::get_for_export( $groups ),
        );

        /**
         * Filters the settings export, so data that is not a setting can travel with it.
         *
         * Add a top-level key next to `settings`; the matching
         * `statute_seo_settings_import` filter reads it back.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $payload Export envelope.
         * @param string[]             $groups  Groups the user picked; empty for all.
         */
        $payload = apply_filters( 'statute_seo_settings_export', $payload, $groups );

        return new WP_REST_Response( $payload, 200 );
    }

    /**
     * Import a previously-exported settings envelope.
     *
     * Validates the envelope marker, then walks each declared group/field against
     * the current schema, skipping unknown groups and fields with mismatched types.
     * Users without manage_options skip every group except the AI page
     * groups ({@see SiteWideAccess::DELEGATED_SETTINGS_GROUPS}) and their
     * admin-only fields ({@see SiteWideAccess::ADMIN_ONLY_SETTINGS_FIELDS}),
     * with a warning for each.
     * Compatible values are applied via Settings::update_from_nested().
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request whose body is the export envelope JSON.
     *
     * @return WP_REST_Response
     */
    public function import( WP_REST_Request $request ) {
        $raw_body = $request->get_body();
        if ( is_string( $raw_body ) && strlen( $raw_body ) > self::MAX_IMPORT_BYTES ) {
            return $this->error_response( __( 'Import file exceeds the 1 MB size limit.', 'statute-seo' ) );
        }

        $body = $request->get_json_params();
        if ( ! is_array( $body ) || empty( $body ) ) {
            $body = $request->get_body_params();
        }

        if ( ! is_array( $body ) ) {
            return $this->error_response( __( 'The uploaded file is not valid JSON.', 'statute-seo' ) );
        }

        if ( empty( $body['statute_seo_export'] ) || true !== $body['statute_seo_export'] ) {
            return $this->error_response( __( 'This file was not exported from Statute SEO.', 'statute-seo' ) );
        }

        if ( ! isset( $body['settings'] ) || ! is_array( $body['settings'] ) ) {
            return $this->error_response( __( 'Export file is missing a valid settings object.', 'statute-seo' ) );
        }

        $schema    = Settings::get_schema();
        $validated = array();
        $warnings  = array();

        foreach ( $body['settings'] as $group_id => $group_values ) {
            if ( ! is_string( $group_id ) || ! is_array( $group_values ) ) {
                $warnings[] = sprintf(
                    /* translators: %s: group identifier from the import file. */
                    __( 'Skipped malformed group: %s', 'statute-seo' ),
                    is_string( $group_id ) ? $group_id : '(invalid)'
                );
                continue;
            }
            if ( ! SiteWideAccess::can_write_settings_group( $group_id ) ) {
                $warnings[] = sprintf(
                    /* translators: %s: group identifier from the import file. */
                    __( 'Skipped %s: only administrators can change it.', 'statute-seo' ),
                    $group_id
                );
                continue;
            }
            if ( ! isset( $schema[ $group_id ]['fields'] ) || ! is_array( $schema[ $group_id ]['fields'] ) ) {
                $warnings[] = sprintf(
                    /* translators: %s: group identifier that is not in the current schema. */
                    __( 'Skipped unknown group: %s', 'statute-seo' ),
                    $group_id
                );
                continue;
            }

            $group_schema = $schema[ $group_id ]['fields'];
            $group_out    = array();

            foreach ( $group_values as $field_key => $value ) {
                if ( ! is_string( $field_key ) ) {
                    continue;
                }
                if ( ! SiteWideAccess::can_write_settings_field( $group_id, $field_key ) ) {
                    $warnings[] = sprintf(
                        /* translators: %s: group and field identifier from the import file, such as content_ai.history_retention. */
                        __( 'Skipped %s: only administrators can change it.', 'statute-seo' ),
                        $group_id . '.' . $field_key
                    );
                    continue;
                }

                // Schema-declared fields get strict type validation. Dynamic per-post-type and
                // per-taxonomy keys (pt_*, tax_*, etc.) are passed through — Settings::update_from_nested()
                // sanitizes them with sanitize_text_field via its else-branch.
                if ( isset( $group_schema[ $field_key ] ) ) {
                    $field  = $group_schema[ $field_key ];
                    $type   = isset( $field['type'] ) ? $field['type'] : 'string';
                    $result = $this->validate_field_value( $type, $value );

                    if ( null === $result ) {
                        $warnings[] = sprintf(
                            /* translators: 1: field type, 2: group id, 3: field key. */
                            __( 'Skipped field with invalid type for %1$s: %2$s.%3$s', 'statute-seo' ),
                            $type,
                            $group_id,
                            $field_key
                        );
                        continue;
                    }

                    $group_out[ $field_key ] = $result['value'];
                } else {
                    $group_out[ $field_key ] = $value;
                }
            }

            if ( ! empty( $group_out ) ) {
                $validated[ $group_id ] = $group_out;
            }
        }

        /**
         * Filters the result of a settings import, so data exported through
         * `statute_seo_settings_export` can be imported too.
         *
         * Read your key from `$body`, save it, and add the group you
         * imported to `imported_groups` and any problems to `warnings`.
         *
         * @since 1.0.0
         *
         * @param array{imported_groups: string[], warnings: string[]} $extra Groups imported and warnings so far, outside the settings.
         * @param array<string, mixed>                                 $body  The whole import file.
         */
        $extra        = apply_filters(
            'statute_seo_settings_import',
            array(
                'imported_groups' => array(),
                'warnings'        => array(),
            ),
            $body
        );
        $extra_groups = isset( $extra['imported_groups'] ) && is_array( $extra['imported_groups'] ) ? array_values( $extra['imported_groups'] ) : array();
        $warnings     = array_merge( $warnings, isset( $extra['warnings'] ) && is_array( $extra['warnings'] ) ? array_values( $extra['warnings'] ) : array() );

        if ( empty( $validated ) && empty( $extra_groups ) ) {
            return $this->error_response(
                __( 'No compatible settings found in this file.', 'statute-seo' ),
                $warnings
            );
        }

        if ( ! empty( $validated ) ) {
            Settings::update_from_nested( $validated );
        }

        return new WP_REST_Response(
            array(
                'success'         => true,
                'imported_groups' => array_merge( array_keys( $validated ), $extra_groups ),
                'warnings'        => $warnings,
            ),
            200
        );
    }

    /**
     * Build a 400 error response with an optional warnings list.
     *
     * @since 1.0.0
     *
     * @param string             $message  Human-readable error message (already translated).
     * @param array<int, string> $warnings Optional list of warning strings to include.
     *
     * @return WP_REST_Response
     */
    protected function error_response( $message, array $warnings = array() ) {
        $body = array(
            'success' => false,
            'message' => $message,
        );
        if ( ! empty( $warnings ) ) {
            $body['warnings'] = $warnings;
        }
        return new WP_REST_Response( $body, 400 );
    }

    /**
     * Validate a raw field value against its schema type.
     *
     * Returns null when the value cannot reasonably be accepted for the declared type
     * (the caller records a warning); otherwise returns `[ 'value' => $coerced ]` with
     * the coerced value to be passed to Settings::update_from_nested() for final
     * sanitization.
     *
     * @since 1.0.0
     *
     * @param string $type  Schema type for the field (boolean|integer|string|password|array|multiselect|select).
     * @param mixed  $value Raw value as parsed from the import JSON.
     *
     * @return array{value: mixed}|null Coerced value on success, null on type mismatch.
     */
    protected function validate_field_value( $type, $value ) {
        switch ( $type ) {
            case 'boolean':
                if ( is_bool( $value ) ) {
                    return array( 'value' => $value );
                }
                if ( is_int( $value ) && ( 0 === $value || 1 === $value ) ) {
                    return array( 'value' => (bool) $value );
                }
                if ( is_string( $value ) ) {
                    $lower = strtolower( $value );
                    if ( in_array( $lower, array( 'true', '1', 'yes' ), true ) ) {
                        return array( 'value' => true );
                    }
                    if ( in_array( $lower, array( 'false', '0', 'no', '' ), true ) ) {
                        return array( 'value' => false );
                    }
                }
                return null;

            case 'integer':
                if ( is_int( $value ) ) {
                    return array( 'value' => $value );
                }
                // Accept only plain integer strings — reject floats, scientific notation,
                // and other shapes is_numeric() would let through with lossy casts.
                if ( is_string( $value ) && preg_match( '/^-?\d+$/', $value ) ) {
                    return array( 'value' => (int) $value );
                }
                return null;

            case 'select':
                if ( ! is_string( $value ) && ! is_int( $value ) ) {
                    return null;
                }
                return array( 'value' => (string) $value );

            case 'multiselect':
            case 'array':
                if ( ! is_array( $value ) ) {
                    return null;
                }
                $accepted = array();
                foreach ( $value as $entry ) {
                    if ( ! is_scalar( $entry ) ) {
                        continue;
                    }
                    $accepted[] = (string) $entry;
                }
                return array( 'value' => $accepted );

            case 'password':
            case 'string':
            default:
                if ( is_string( $value ) || is_numeric( $value ) ) {
                    return array( 'value' => (string) $value );
                }
                return null;
        }
    }

    /**
     * Permission callback; requires a valid REST nonce plus the Statute SEO settings cap (or manage_options).
     *
     * The nonce check is belt-and-suspenders on top of WP's default cookie-auth nonce
     * handling — it makes CSRF gating explicit on both GET and POST routes of this
     * controller, and is unit-testable.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $request ) {
        $nonce = $request->get_header( 'x_wp_nonce' );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return false;
        }
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }
}
