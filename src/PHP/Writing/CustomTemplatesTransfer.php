<?php
/**
 * Custom templates in the settings export and import.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Puts the custom writing templates into the settings export file and reads them back on import.
 *
 * Templates travel as the top-level `ai_templates` list, next to
 * `settings`, and count as the `ai_templates` group of the export screen.
 * Both directions need the Manage AI templates capability or
 * `manage_options` as well as the settings capability the export and
 * import routes check: someone who may not change templates cannot export
 * or overwrite them through the settings file.
 *
 * @since 1.0.0
 */
class CustomTemplatesTransfer {

    /**
     * Export group and file key of the templates.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const GROUP = 'ai_templates';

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
     * @param CustomTemplates $templates Custom template store.
     */
    public function __construct( CustomTemplates $templates ) {
        $this->templates = $templates;
    }

    /**
     * Register the export and import filters.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_settings_export', array( $this, 'export' ), 10, 2 );
        add_filter( 'statute_seo_settings_import', array( $this, 'import' ), 10, 2 );
    }

    /**
     * Add the templates to an export.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Export envelope.
     * @param string[]             $groups  Groups the user picked; empty for all.
     *
     * @return array<string, mixed> Envelope, with `ai_templates` when the group is picked and the user may manage templates.
     */
    public function export( $payload, $groups ): array {
        $payload = is_array( $payload ) ? $payload : array();
        $groups  = is_array( $groups ) ? $groups : array();
        if ( ( array() === $groups || in_array( self::GROUP, $groups, true ) ) && self::can_manage() ) {
            $payload[ self::GROUP ] = $this->templates->export();
        }

        return $payload;
    }

    /**
     * Import the templates of an export file.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $extra Groups imported and warnings so far.
     * @param array<string, mixed> $body  The whole import file.
     *
     * @return array<string, mixed> The result, with `ai_templates` among the imported groups when any template was saved.
     */
    public function import( $extra, $body ): array {
        $extra  = is_array( $extra ) ? $extra : array();
        $extra += array(
            'imported_groups' => array(),
            'warnings'        => array(),
        );
        if ( ! is_array( $body ) || ! isset( $body[ self::GROUP ] ) || ! is_array( $body[ self::GROUP ] ) || array() === $body[ self::GROUP ] ) {
            return $extra;
        }

        if ( ! self::can_manage() ) {
            $extra['warnings'][] = __( 'Skipped the AI templates: you are not allowed to manage AI templates.', 'statute-seo' );
            return $extra;
        }

        $result = $this->templates->import( $body[ self::GROUP ] );
        if ( $result['imported'] > 0 ) {
            $extra['imported_groups'][] = self::GROUP;
        }
        foreach ( $result['skipped'] as $skipped ) {
            /* translators: %s: template name and the reason it was skipped */
            $extra['warnings'][] = sprintf( __( 'Skipped AI template %s', 'statute-seo' ), $skipped );
        }

        return $extra;
    }

    /**
     * Whether the current user may manage custom templates.
     *
     * @since 1.0.0
     *
     * @return bool True with the Manage AI templates capability or `manage_options`.
     */
    private static function can_manage(): bool {
        return current_user_can( 'statute_seo_ai_templates' ) || current_user_can( 'manage_options' );
    }
}
