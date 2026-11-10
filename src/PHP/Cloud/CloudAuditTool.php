<?php
/**
 * Cloud audit AI tool definition.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the cloud audit among the AI tools.
 *
 * Hooked to the `statute_seo_ai_tools` filter. The cloud audit runs from the
 * Site Auditor page, so the AI page card links there; the link is added by
 * the JavaScript registration because the registry keeps no URLs. The cost
 * is read from the cloud `pricing.actions` map under `cloud_audit`.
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
     * Add the tool to the AI tools list.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Tools registered so far.
     *
     * @return array<int, mixed> Tools including this one.
     */
    public static function register( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Cloud audit', 'statute-seo' ),
            'description' => __( 'Domain authority, backlinks, referring domains and search traffic estimates for your site, in the Site Auditor.', 'statute-seo' ),
            'action'      => 'cloud_audit',
            'icon'        => 'audit',
            // Same users as the Site Auditor page the card opens.
            'capability'  => 'statute_seo_site_auditor',
        );
        return $tools;
    }
}
