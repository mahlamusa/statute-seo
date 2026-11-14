<?php
/**
 * Writing tool run input.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Checks and completes the input of a run that starts from a writing tool.
 *
 * Hooked to `statute_seo_writing_run_input`, so a ticket and a background
 * job read the same input:
 *
 * - `tool` runs send `{ tool, fields }`. The tool must be in the Statute
 *   Cloud catalogue and the fields must pass its form rules.
 * - `custom` runs send `{ template_id, fields }`. The template is read on
 *   the site, its fields are checked, and Statute Cloud gets
 *   `{ name, instructions, fields, field_labels }`: the instructions always
 *   come from the saved template, never from the browser.
 *
 * Other actions pass through untouched.
 *
 * @since 1.0.0
 */
class ToolRunInput {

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
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ToolCatalog     $catalog   Built-in tool catalogue.
     * @param CustomTemplates $templates Custom template store.
     */
    public function __construct( ToolCatalog $catalog, CustomTemplates $templates ) {
        $this->catalog   = $catalog;
        $this->templates = $templates;
    }

    /**
     * Check and complete the input of a run.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|WP_Error $input  Run input, or the error an earlier callback returned.
     * @param string                        $action Statute Cloud writing action.
     *
     * @return array<string, mixed>|WP_Error The input to send, or `invalid_run` (400) saying what to fix.
     */
    public function filter( $input, string $action ) {
        if ( is_wp_error( $input ) || ! is_array( $input ) ) {
            return $input;
        }
        if ( 'tool' === $action ) {
            return $this->tool( $input );
        }
        if ( 'custom' === $action ) {
            return $this->custom( $input );
        }

        return $input;
    }

    /**
     * Input of a built-in tool run.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input `tool` and `fields`.
     *
     * @return array{tool: string, fields: array<string, string>}|WP_Error Clean input, or the error.
     */
    private function tool( array $input ): array|WP_Error {
        $id   = isset( $input['tool'] ) && is_string( $input['tool'] ) ? sanitize_key( $input['tool'] ) : '';
        $tool = '' === $id ? null : $this->catalog->find( $id );
        // The Freeform tool runs as the freeform action, never as a tool.
        if ( null === $tool || 'tool' !== $tool['action'] ) {
            return new WP_Error( 'invalid_run', __( 'That writing tool is not available. Reload the page and try again.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $fields = ToolFieldValidator::clean( $tool['fields'], $input['fields'] ?? array() );
        if ( is_wp_error( $fields ) ) {
            return $fields;
        }

        return array(
            'tool'   => $id,
            'fields' => $fields,
        );
    }

    /**
     * Input of a custom template run.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input `template_id` and `fields`.
     *
     * @return array{name: string, instructions: string, fields: array<string, string>, field_labels: array<string, string>}|WP_Error Clean input, or the error.
     */
    private function custom( array $input ): array|WP_Error {
        $id       = isset( $input['template_id'] ) && is_numeric( $input['template_id'] ) ? (int) $input['template_id'] : 0;
        $template = $this->templates->get( $id );
        if ( null === $template ) {
            return new WP_Error( 'invalid_run', __( 'That template does not exist. Reload the page and try again.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $fields = ToolFieldValidator::clean( $template['fields'], $input['fields'] ?? array() );
        if ( is_wp_error( $fields ) ) {
            return $fields;
        }

        return array(
            'name'         => $template['name'],
            'instructions' => $template['instructions'],
            'fields'       => $fields,
            'field_labels' => array_column( $template['fields'], 'label', 'name' ),
        );
    }
}
