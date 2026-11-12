<?php
/**
 * Cloud audit AI tool definition.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the cloud audit among the AI tools.
 *
 * Hooked to the `statute_seo_ai_tools` filter. The cloud audit runs from the
 * Site Auditor page, so the AI page card links there; the link is added by
 * the JavaScript registration because the registry keeps no URLs. The cost
 * is read from the cloud `pricing.actions` map under `cloud_audit`. The tool
 * is listed only while the Site Auditor module is enabled, because the Site
 * Auditor page it links to exists only then.
 *
 * @since 1.0.0
 */
final class CloudAuditTool {

    /**
     * Tool ID, shared with the JavaScript registration.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'cloud-audit';

    /**
     * Capability needed to see the tool and to start or read the cloud audit.
     *
     * The Site Auditor submenu, where the cloud audit runs, needs the same
     * capability, so the card, the page and the REST route agree.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CAPABILITY = 'manage_options';

    /**
     * Add the tool to the AI tools list when the Site Auditor module is enabled.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Tools registered so far.
     *
     * @return array<int, mixed> Tools, including this one when the Site Auditor module is enabled.
     */
    public static function register( $tools ): array {
        $tools = is_array( $tools ) ? $tools : array();
        if ( ! ModuleRegistry::is_enabled( 'seo-analysis' ) ) {
            return $tools;
        }

        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Cloud audit', 'statute-seo' ),
            'description' => __( 'Domain authority, backlinks, referring domains and search traffic estimates for your site, in the Site Auditor.', 'statute-seo' ),
            'action'      => 'cloud_audit',
            'icon'        => 'audit',
            'capability'  => self::CAPABILITY,
        );
        return $tools;
    }
}
