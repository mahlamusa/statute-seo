<?php
/**
 * Social profile values from Settings > Social.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Services\SettingsMigrator;

defined( 'ABSPATH' ) || exit;

/**
 * Validated Facebook page URL and X username for the head output.
 *
 * The settings are free text, so a value that is not a web address or a
 * valid X handle is dropped instead of being output. Used by the Open Graph
 * article publisher, the twitter:site tag and the organization schema sameAs.
 *
 * @since 1.0.0
 */
final class SocialProfiles {

    /**
     * Facebook page URL.
     *
     * @since 1.0.0
     *
     * @return string Absolute http or https URL, or an empty string when the setting is empty or not a URL.
     */
    public static function facebook_url(): string {
        $url = trim( (string) Settings::get( 'social', 'facebook_url', '' ) );

        return 1 === preg_match( '#^https?://#i', $url ) && false !== filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '';
    }

    /**
     * X (Twitter) username without the leading @.
     *
     * A profile URL is reduced to its handle.
     *
     * @since 1.0.0
     *
     * @return string Handle of 1 to 15 letters, digits or underscores, or an empty string.
     */
    public static function twitter_handle(): string {
        $handle = SettingsMigrator::strip_twitter_handle( Settings::get( 'social', 'twitter_username', '' ) );

        return 1 === preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? $handle : '';
    }
}
