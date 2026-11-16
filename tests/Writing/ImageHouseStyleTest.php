<?php
/**
 * Tests for the AI image house style.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use StatuteSeo\Settings;
use StatuteSeo\Writing\ImageHouseStyle;

/**
 * Covers reading the AI page › Images settings.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Writing\ImageHouseStyle
 */
class ImageHouseStyleTest extends WritingTestCase {

    /**
     * Store the Images settings.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $values Stored values.
     *
     * @return void
     */
    private function settings( array $values ): void {
        $this->options['statute_seo_settings'] = array( 'ai_images' => $values );
    }

    /**
     * Nothing saved: photo, and no house style to send.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_defaults(): void {
        $style = new ImageHouseStyle();

        $this->assertSame( 'photo', $style->style() );
        $this->assertSame( array(), $style->payload() );
    }

    /**
     * A saved style is used; one Statute Cloud does not offer falls back to photo.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_style(): void {
        $this->settings( array( 'default_style' => 'watercolour' ) );
        $this->assertSame( 'watercolour', ( new ImageHouseStyle() )->style() );

        $this->settings( array( 'default_style' => 'oil painting' ) );
        $this->assertSame( 'photo', ( new ImageHouseStyle() )->style() );
    }

    /**
     * Notes are cut to 200 characters, and brand colours are sent only when switched on and set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_payload(): void {
        $this->options['statute_seo_og_image_defaults'] = array(
            'primary_color'   => '#AABBCC',
            'secondary_color' => 'blue',
        );
        $this->settings(
            array(
                'style_notes'      => str_repeat( 'earthy ', 40 ),
                'use_brand_colors' => false,
            )
        );
        $payload = ( new ImageHouseStyle() )->payload();
        $this->assertLessThanOrEqual( ImageHouseStyle::NOTES_MAX, mb_strlen( $payload['notes'] ) );
        $this->assertArrayNotHasKey( 'brand_colors', $payload );

        $this->settings( array( 'use_brand_colors' => true ) );
        $this->assertSame( array( 'brand_colors' => array( '#aabbcc' ) ), ( new ImageHouseStyle() )->payload() );
    }

    /**
     * Saving cuts the style notes to their length.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_notes_are_cut_when_saved(): void {
        $field = array(
            'type'       => 'string',
            'max_length' => ImageHouseStyle::NOTES_MAX,
        );

        $this->assertSame( ImageHouseStyle::NOTES_MAX, mb_strlen( Settings::sanitize_field( 'style_notes', str_repeat( 'é', 300 ), $field ) ) );
        $this->assertSame( 'warm light', Settings::sanitize_field( 'style_notes', 'warm light', $field ) );
    }
}
