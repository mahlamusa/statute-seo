<?php
/**
 * Tests for the voice profile store, sanitizer and preferences.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use StatuteSeo\Writing\VoicePreferences;
use StatuteSeo\Writing\VoiceProfileSanitizer;
use StatuteSeo\Writing\VoiceProfiles;
use WP_Error;

/**
 * Covers voice profile storage, the limits it keeps and the preferences AI requests carry.
 *
 * @covers \StatuteSeo\Writing\VoiceProfiles
 * @covers \StatuteSeo\Writing\VoiceProfileSanitizer
 * @covers \StatuteSeo\Writing\VoicePreferences
 */
class VoiceProfilesTest extends WritingTestCase {

    /**
     * A profile store.
     *
     * @return VoiceProfiles Store.
     */
    private function store(): VoiceProfiles {
        return new VoiceProfiles( new VoiceProfileSanitizer() );
    }

    /**
     * The first profile becomes the default, a later one does not unless asked.
     *
     * @return void
     */
    public function test_first_profile_is_the_default(): void {
        $first  = $this->store()->create( array( 'name' => 'Brand' ), false );
        $second = $this->store()->create( array( 'name' => 'Casual' ), false );

        $this->assertTrue( $first['is_default'] );
        $this->assertFalse( $second['is_default'] );
        $this->assertSame( $first['id'], $this->store()->get_default()['id'] );
    }

    /**
     * Asking for the default moves it, and only one profile is ever the default.
     *
     * @return void
     */
    public function test_default_moves_and_stays_unique(): void {
        $first  = $this->store()->create( array( 'name' => 'Brand' ), false );
        $second = $this->store()->create( array( 'name' => 'Casual' ), true );

        $defaults = array_filter(
            $this->store()->all(),
            static function ( array $profile ): bool {
                return $profile['is_default'];
            }
        );
        $this->assertCount( 1, $defaults );
        $this->assertSame( $second['id'], $this->store()->get_default()['id'] );
        $this->assertFalse( $this->store()->get( $first['id'] )['is_default'] );
    }

    /**
     * Saving the default profile without the flag keeps it the default.
     *
     * @return void
     */
    public function test_updating_the_default_keeps_it_default(): void {
        $first = $this->store()->create( array( 'name' => 'Brand' ), false );

        $updated = $this->store()->update( $first['id'], array( 'name' => 'Brand voice' ), false );

        $this->assertSame( 'Brand voice', $updated['name'] );
        $this->assertTrue( $updated['is_default'] );
    }

    /**
     * Deleting the default promotes the first profile left.
     *
     * @return void
     */
    public function test_deleting_the_default_promotes_the_next(): void {
        $first  = $this->store()->create( array( 'name' => 'Brand' ), false );
        $second = $this->store()->create( array( 'name' => 'Casual' ), false );

        $this->assertTrue( $this->store()->delete( $first['id'] ) );

        $this->assertSame( $second['id'], $this->store()->get_default()['id'] );
        $this->assertTrue( $this->store()->delete( $second['id'] ) );
        $this->assertNull( $this->store()->get_default() );
    }

    /**
     * A site has at most twenty profiles.
     *
     * @return void
     */
    public function test_profile_limit(): void {
        for ( $i = 1; $i <= VoiceProfiles::MAX_PROFILES; $i++ ) {
            $this->store()->create( array( 'name' => 'Voice ' . $i ), false );
        }

        $error = $this->store()->create( array( 'name' => 'One too many' ), false );

        $this->assertInstanceOf( WP_Error::class, $error );
        $this->assertSame( 'voice_limit', $error->get_error_code() );
        $this->assertCount( VoiceProfiles::MAX_PROFILES, $this->store()->all() );
    }

    /**
     * A profile needs a name; an unknown ID is not found.
     *
     * @return void
     */
    public function test_errors(): void {
        $this->assertSame( 'voice_name_required', $this->store()->create( array( 'name' => '  ' ), false )->get_error_code() );
        $this->assertSame( 'voice_not_found', $this->store()->update( 'nope', array( 'name' => 'X' ), false )->get_error_code() );
        $this->assertSame( 'voice_not_found', $this->store()->delete( 'nope' )->get_error_code() );
    }

    /**
     * The option is saved without autoload.
     *
     * @return void
     */
    public function test_profiles_are_not_autoloaded(): void {
        $this->store()->create( array( 'name' => 'Brand' ), false );

        $this->assertFalse( $this->autoload[ VoiceProfiles::OPTION ] );
    }

    /**
     * Every field is cut to the limit Statute Cloud accepts.
     *
     * @return void
     */
    public function test_sanitizer_applies_limits(): void {
        $clean = ( new VoiceProfileSanitizer() )->clean(
            array(
                'name'          => str_repeat( 'n', 120 ),
                'tone'          => '!!bad tone',
                'audience'      => str_repeat( 'a', 400 ),
                'style_notes'   => str_repeat( 's', 600 ),
                'words_use'     => array_merge( array( str_repeat( 't', 120 ), 'trail', 'trail', '' ), range( 1, 20 ) ),
                'words_avoid'   => range( 1, 40 ),
                'reading_level' => 'genius',
                'sample'        => implode( ' ', array_fill( 0, 2000, 'word' ) ),
            )
        );

        $this->assertSame( 80, mb_strlen( $clean['name'] ) );
        $this->assertSame( '', $clean['tone'] );
        $this->assertSame( 300, mb_strlen( $clean['audience'] ) );
        $this->assertSame( 500, mb_strlen( $clean['style_notes'] ) );
        $this->assertCount( 10, $clean['words_use'] );
        $this->assertSame( str_repeat( 't', 100 ), $clean['words_use'][0] );
        $this->assertSame( 'trail', $clean['words_use'][1] );
        $this->assertCount( 20, $clean['words_avoid'] );
        $this->assertSame( 'general', $clean['reading_level'] );
        $this->assertCount( 1500, explode( ' ', $clean['sample'] ) );
    }

    /**
     * A custom tone with letters, digits, spaces and hyphens is kept.
     *
     * @return void
     */
    public function test_sanitizer_keeps_a_valid_tone(): void {
        $clean = ( new VoiceProfileSanitizer() )->clean( array( 'tone' => 'Dry-witted but warm' ) );

        $this->assertSame( 'Dry-witted but warm', $clean['tone'] );
    }

    /**
     * Without a profile the preferences are a professional tone with automatic language.
     *
     * @return void
     */
    public function test_preferences_without_a_profile(): void {
        $this->assertSame(
            array(
                'tone'     => 'professional',
                'language' => 'auto',
            ),
            VoicePreferences::read()
        );
        $this->assertSame( 'professional', VoicePreferences::tone() );
        $this->assertSame( 'general', VoicePreferences::context()['reading_level'] );
    }

    /**
     * The default profile maps to the preferences object, without the reading level and the sample.
     *
     * @return void
     */
    public function test_preferences_from_the_default_profile(): void {
        $this->store()->create( array( 'name' => 'Other' ), false );
        $this->store()->create(
            array(
                'name'          => 'Trail voice',
                'tone'          => 'casual',
                'audience'      => 'Trail runners',
                'style_notes'   => 'Short sentences.',
                'words_use'     => array( 'trail' ),
                'words_avoid'   => array( 'cheap' ),
                'reading_level' => 'simple',
                'sample'        => 'Run far.',
            ),
            true
        );

        $this->assertSame(
            array(
                'tone'        => 'casual',
                'language'    => 'auto',
                'audience'    => 'Trail runners',
                'brand_voice' => 'Short sentences.',
                'terms_use'   => array( 'trail' ),
                'terms_avoid' => array( 'cheap' ),
            ),
            VoicePreferences::read()
        );
        $this->assertSame( 'simple', VoicePreferences::context()['reading_level'] );
        $this->assertSame( array( 'trail' ), VoicePreferences::context()['required_terms'] );
    }

    /**
     * A writing request carries the whole profile as text, the sample last, cut to the limit.
     *
     * @return void
     */
    public function test_voice_text_for_writing(): void {
        $profile = $this->store()->create(
            array(
                'name'          => 'Trail voice',
                'tone'          => 'casual',
                'audience'      => 'Runners',
                'words_avoid'   => array( 'cheap' ),
                'reading_level' => 'expert',
                'sample'        => str_repeat( 'Run far. ', 1000 ),
            ),
            false
        );

        $text = VoicePreferences::render( $profile );

        $this->assertStringContainsString( "Tone: casual\nAudience: Runners", $text );
        $this->assertStringContainsString( 'Reading level: expert', $text );
        $this->assertStringContainsString( 'Never use these words: cheap', $text );
        $this->assertStringNotContainsString( 'Style notes', $text );
        $this->assertLessThan( strpos( $text, 'Writing sample' ), strpos( $text, 'Reading level' ) );
        $this->assertSame( VoicePreferences::VOICE_MAX, mb_strlen( $text ) );
        $this->assertSame( '', VoicePreferences::render( array() ) );
    }
}
