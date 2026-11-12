<?php
/**
 * Saved AI preferences for request tests.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

/**
 * A saved set of AI preferences and the `preferences` object Statute Cloud should receive for it.
 *
 * The saved terms include one longer than Statute Cloud accepts, so every
 * request test also shows it arrives cut to the limit.
 *
 * @since 1.0.0
 */
trait AiPreferencesFixture {

    /**
     * The content_ai settings group as saved on the AI page.
     *
     * @since 1.0.0
     *
     * @return array<string, string> Saved settings.
     */
    protected static function saved_ai_preferences(): array {
        return array(
            'tone'           => 'casual',
            'language'       => 'es',
            'audience'       => 'Trail runners',
            'brand_voice'    => 'Short sentences.',
            'required_terms' => str_repeat( 't', 120 ) . ', trail',
            'avoid_terms'    => 'cheap',
        );
    }

    /**
     * The `preferences` object sent for {@see self::saved_ai_preferences()}.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Preferences.
     */
    protected static function sent_ai_preferences(): array {
        return array(
            'tone'        => 'casual',
            'language'    => 'es',
            'audience'    => 'Trail runners',
            'brand_voice' => 'Short sentences.',
            'terms_use'   => array( str_repeat( 't', 100 ), 'trail' ),
            'terms_avoid' => array( 'cheap' ),
        );
    }
}
