<?php
namespace StatuteSeo\Services\Audit;

use StatuteSeo\Settings;
use StatuteSeo\Utils\Logger;

/**
 * Factory that returns the correct audit client based on the audit_service setting.
 */
class AuditServiceFactory {

    /**
     * Service name => API key field in the 'api' settings group.
     *
     * @var array<string, string>
     */
    private static $key_map = array(
        'ahrefs'  => 'ahrefs_api_key',
        'semrush' => 'semrush_api_key',
        'moz'     => 'moz_api_key',
    );

    /**
     * Get the configured external audit client, or null if builtin is selected or no valid key.
     *
     * @return AuditClientInterface|null Null means use the built-in AuditService.
     */
    public static function get_client(): ?AuditClientInterface {
        $service = Settings::get( 'audit', 'audit_service', 'builtin' );

        if ( 'builtin' === $service || ! isset( self::$key_map[ $service ] ) ) {
            return null;
        }

        $api_key = Settings::get( 'api', self::$key_map[ $service ], '' );
        if ( ! is_string( $api_key ) || '' === $api_key ) {
            Logger::log( 'external_audit', 'no_api_key', array( 'service' => $service ) );
            return null;
        }

        switch ( $service ) {
            case 'ahrefs':
                return new AhrefsClient( $api_key );
            case 'semrush':
                return new SemrushClient( $api_key );
            case 'moz':
                return new MozClient( $api_key );
            default:
                return null;
        }
    }

    /**
     * Get the currently selected service name.
     *
     * @return string Service identifier (builtin, ahrefs, semrush, moz).
     */
    public static function get_service_name(): string {
        return (string) Settings::get( 'audit', 'audit_service', 'builtin' );
    }
}
