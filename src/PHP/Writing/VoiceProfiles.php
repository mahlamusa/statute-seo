<?php
/**
 * Voice profile store.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the named voice profiles that tell the AI how to write for this site.
 *
 * Profiles live in the `statute_seo_voice_profiles` option (not autoloaded),
 * at most {@see self::MAX_PROFILES}. Exactly one profile is the default while
 * any exist: the first profile saved becomes the default, and deleting the
 * default promotes the first profile left. Every writing feature offers the
 * profiles in a picker that starts on the default, and every existing AI
 * request reads the default through {@see VoicePreferences}. Replaces the
 * single AI preferences setting.
 *
 * @since 1.0.0
 */
class VoiceProfiles {

    /**
     * Option holding the profiles.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION = 'statute_seo_voice_profiles';

    /**
     * Most profiles a site can have.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_PROFILES = 20;

    /**
     * Sanitizer for the editable fields.
     *
     * @since 1.0.0
     *
     * @var VoiceProfileSanitizer
     */
    private VoiceProfileSanitizer $sanitizer;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param VoiceProfileSanitizer $sanitizer Sanitizer for the editable fields.
     */
    public function __construct( VoiceProfileSanitizer $sanitizer ) {
        $this->sanitizer = $sanitizer;
    }

    /**
     * Every profile, in the order they were created.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Profiles, each with `id`, `is_default` and the editable fields.
     */
    public function all(): array {
        $saved = get_option( self::OPTION, array() );

        return is_array( $saved ) ? array_values( $saved ) : array();
    }

    /**
     * One profile.
     *
     * @since 1.0.0
     *
     * @param string $id Profile ID.
     *
     * @return array<string, mixed>|null The profile, or null when there is none with that ID.
     */
    public function get( string $id ): ?array {
        foreach ( $this->all() as $profile ) {
            if ( $id === $profile['id'] ) {
                return $profile;
            }
        }

        return null;
    }

    /**
     * The default profile.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|null The default profile, or null when the site has no profiles.
     */
    public function get_default(): ?array {
        foreach ( $this->all() as $profile ) {
            if ( ! empty( $profile['is_default'] ) ) {
                return $profile;
            }
        }

        return null;
    }

    /**
     * Create a profile.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $fields     Raw editable fields.
     * @param bool                 $is_default Whether it becomes the default; the first profile always does.
     *
     * @return array<string, mixed>|WP_Error The saved profile, or `voice_limit` when the site has the most profiles, or `voice_name_required`.
     */
    public function create( array $fields, bool $is_default ) {
        $profiles = $this->all();
        if ( count( $profiles ) >= self::MAX_PROFILES ) {
            return new WP_Error(
                'voice_limit',
                sprintf(
                    /* translators: %d: most voice profiles a site can have. */
                    __( 'A site can have up to %d voice profiles. Delete one to add another.', 'statute-seo' ),
                    self::MAX_PROFILES
                ),
                array( 'status' => 400 )
            );
        }

        $clean = $this->sanitizer->clean( $fields );
        if ( '' === $clean['name'] ) {
            return $this->name_required();
        }

        $profile = array( 'id' => wp_generate_uuid4() ) + $clean + array( 'is_default' => false );

        return $this->store( array_merge( $profiles, array( $profile ) ), $profile['id'], $is_default || array() === $profiles );
    }

    /**
     * Update a profile.
     *
     * @since 1.0.0
     *
     * @param string               $id         Profile ID.
     * @param array<string, mixed> $fields     Raw editable fields; replace the saved ones.
     * @param bool                 $is_default Whether it becomes the default. A profile that is the default stays it.
     *
     * @return array<string, mixed>|WP_Error The saved profile, or `voice_not_found`, or `voice_name_required`.
     */
    public function update( string $id, array $fields, bool $is_default ) {
        $current = $this->get( $id );
        if ( null === $current ) {
            return $this->not_found();
        }

        $clean = $this->sanitizer->clean( $fields );
        if ( '' === $clean['name'] ) {
            return $this->name_required();
        }

        $profiles = array_map(
            static function ( array $profile ) use ( $id, $clean ): array {
                return $id === $profile['id'] ? array_merge( $profile, $clean ) : $profile;
            },
            $this->all()
        );

        return $this->store( $profiles, $id, $is_default || ! empty( $current['is_default'] ) );
    }

    /**
     * Delete a profile.
     *
     * Deleting the default promotes the first profile left.
     *
     * @since 1.0.0
     *
     * @param string $id Profile ID.
     *
     * @return true|WP_Error True when deleted, or `voice_not_found`.
     */
    public function delete( string $id ) {
        if ( null === $this->get( $id ) ) {
            return $this->not_found();
        }

        $profiles = array_values(
            array_filter(
                $this->all(),
                static function ( array $profile ) use ( $id ): bool {
                    return $id !== $profile['id'];
                }
            )
        );
        $default  = array() === $profiles ? '' : $profiles[0]['id'];
        foreach ( $profiles as $profile ) {
            if ( ! empty( $profile['is_default'] ) ) {
                $default = $profile['id'];
                break;
            }
        }

        $this->save( $this->with_default( $profiles, $default ) );

        return true;
    }

    /**
     * Save the profiles with one marked as the default, and return that profile.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $profiles   Every profile.
     * @param string                           $id         ID of the profile to return.
     * @param bool                             $is_default Whether that profile is the default; when false the profile that was the default stays it.
     *
     * @return array<string, mixed> The saved profile.
     */
    private function store( array $profiles, string $id, bool $is_default ): array {
        $default = $id;
        if ( ! $is_default ) {
            foreach ( $profiles as $profile ) {
                if ( ! empty( $profile['is_default'] ) ) {
                    $default = $profile['id'];
                    break;
                }
            }
        }

        $profiles = $this->with_default( $profiles, $default );
        $this->save( $profiles );

        foreach ( $profiles as $profile ) {
            if ( $id === $profile['id'] ) {
                return $profile;
            }
        }

        return array();
    }

    /**
     * Profiles with exactly one marked as the default.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $profiles Every profile.
     * @param string                           $default_id ID of the default profile.
     *
     * @return array<int, array<string, mixed>> Profiles.
     */
    private function with_default( array $profiles, string $default_id ): array {
        return array_map(
            static function ( array $profile ) use ( $default_id ): array {
                $profile['is_default'] = $default_id === $profile['id'];

                return $profile;
            },
            $profiles
        );
    }

    /**
     * Write the profiles to the option, never autoloaded.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $profiles Every profile.
     *
     * @return void
     */
    private function save( array $profiles ): void {
        update_option( self::OPTION, $profiles, false );
    }

    /**
     * The error for a profile that does not exist.
     *
     * @since 1.0.0
     *
     * @return WP_Error Error.
     */
    private function not_found(): WP_Error {
        return new WP_Error( 'voice_not_found', __( 'That voice profile does not exist.', 'statute-seo' ), array( 'status' => 404 ) );
    }

    /**
     * The error for a profile without a name.
     *
     * @since 1.0.0
     *
     * @return WP_Error Error.
     */
    private function name_required(): WP_Error {
        return new WP_Error( 'voice_name_required', __( 'Give the voice profile a name.', 'statute-seo' ), array( 'status' => 400 ) );
    }
}
