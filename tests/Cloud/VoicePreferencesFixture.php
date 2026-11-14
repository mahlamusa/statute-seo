<?php
/**
 * Saved voice profile for request tests.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

/**
 * A saved default voice profile and the `preferences` object Statute Cloud should receive for it.
 *
 * Meant for tests that also use {@see StubsPendingJobs}: assign
 * {@see self::saved_voice_profiles()} to `$this->voice_profiles`.
 *
 * @since 1.0.0
 */
trait VoicePreferencesFixture {

    /**
     * The voice profiles option as saved: one default profile.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Saved profiles.
     */
    protected static function saved_voice_profiles(): array {
        return array(
            array(
                'id'            => 'voice-1',
                'is_default'    => true,
                'name'          => 'Trail voice',
                'tone'          => 'casual',
                'audience'      => 'Trail runners',
                'style_notes'   => 'Short sentences.',
                'words_use'     => array( 'trail', 'grit' ),
                'words_avoid'   => array( 'cheap' ),
                'reading_level' => 'simple',
                'sample'        => 'Run far. Eat well.',
            ),
        );
    }

    /**
     * The `preferences` object sent for {@see self::saved_voice_profiles()}.
     *
     * The reading level and the writing sample are not sent on the existing AI jobs.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Preferences.
     */
    protected static function sent_voice_preferences(): array {
        return array(
            'tone'        => 'casual',
            'language'    => 'auto',
            'audience'    => 'Trail runners',
            'brand_voice' => 'Short sentences.',
            'terms_use'   => array( 'trail', 'grit' ),
            'terms_avoid' => array( 'cheap' ),
        );
    }
}
