<?php
/**
 * Tests for OgImageDefaults.
 *
 * @package StatuteSeo\Tests\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\OgImage;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\OgImage\OgImageDefaults;

/**
 * The social image defaults only keep values Statute Cloud accepts.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageDefaults
 * @since 1.0.0
 */
class OgImageDefaultsTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'esc_url_raw' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Nothing saved gives the gradient template and no brand values.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_without_saved_option_returns_defaults(): void {
        Functions\when( 'get_option' )->justReturn( false );

        $this->assertSame(
            array(
                'template'        => 'gradient',
                'primary_color'   => '',
                'secondary_color' => '',
                'logo_source'     => 'theme',
                'logo_url'        => '',
            ),
            ( new OgImageDefaults() )->get()
        );
    }

    /**
     * Valid values are kept; colours are lowercased.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sanitize_keeps_valid_values(): void {
        $this->assertSame(
            array(
                'template'        => 'minimal',
                'primary_color'   => '#0f2a47',
                'secondary_color' => '#c9a227',
                'logo_source'     => 'custom',
                'logo_url'        => 'https://example.com/logo.png',
            ),
            ( new OgImageDefaults() )->sanitize(
                array(
                    'template'        => 'minimal',
                    'primary_color'   => '#0F2A47',
                    'secondary_color' => '#c9a227',
                    'logo_source'     => 'custom',
                    'logo_url'        => 'https://example.com/logo.png',
                    'unknown'         => 'dropped',
                )
            )
        );
    }

    /**
     * Unknown templates (overlay is chosen per post, by its background), logo sources, short or named colours and non-http logos are dropped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sanitize_drops_invalid_values(): void {
        $this->assertSame(
            array(
                'template'        => 'gradient',
                'primary_color'   => '',
                'secondary_color' => '',
                'logo_source'     => 'theme',
                'logo_url'        => '',
            ),
            ( new OgImageDefaults() )->sanitize(
                array(
                    'template'        => 'overlay',
                    'primary_color'   => '#fff',
                    'secondary_color' => 'red;}body{',
                    'logo_source'     => 'site',
                    'logo_url'        => 'javascript:alert(1)',
                )
            )
        );
    }

    /**
     * Save stores the cleaned values without autoloading them.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_stores_sanitized_values(): void {
        Functions\expect( 'update_option' )
            ->once()
            ->with(
                OgImageDefaults::OPTION,
                array(
                    'template'        => 'minimal',
                    'primary_color'   => '',
                    'secondary_color' => '',
                    'logo_source'     => 'none',
                    'logo_url'        => '',
                ),
                false
            );

        $saved = ( new OgImageDefaults() )->save(
            array(
                'template'    => 'minimal',
                'logo_source' => 'none',
            )
        );

        $this->assertSame( 'minimal', $saved['template'] );
        $this->assertSame( 'none', $saved['logo_source'] );
    }
}
