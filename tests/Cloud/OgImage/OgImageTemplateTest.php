<?php
/**
 * Tests for OgImageTemplate.
 *
 * @package StatuteSeo\Tests\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\OgImage;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\OgImage\OgImageDefaults;
use StatuteSeo\Cloud\OgImage\OgImageTemplate;

/**
 * The template a post's social image is drawn with.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageTemplate
 * @since 1.0.0
 */
class OgImageTemplateTest extends TestCase {

    /**
     * Post meta by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey, an in-memory post meta store and the site template `minimal`.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'get_option' )->justReturn( array( 'template' => 'minimal' ) );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                unset( $this->meta[ $id ][ $key ] );
                return true;
            }
        );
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
     * The template under test.
     *
     * @since 1.0.0
     *
     * @return OgImageTemplate Template choice.
     */
    private function template(): OgImageTemplate {
        return new OgImageTemplate( new OgImageDefaults() );
    }

    /**
     * Without a saved choice the template is overlay over an image, else the site template.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_default_is_overlay_over_an_image_else_the_site_template(): void {
        $this->assertSame( 'overlay', $this->template()->choice( 5, true ) );
        $this->assertSame( 'minimal', $this->template()->choice( 5, false ) );
    }

    /**
     * A saved template is used; a saved overlay without an image falls back to the site template.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_template_is_used_when_it_fits_the_background(): void {
        $this->meta[5][ OgImageTemplate::META ] = 'gradient';
        $this->assertSame( 'gradient', $this->template()->choice( 5, true ) );

        $this->meta[5][ OgImageTemplate::META ] = 'overlay';
        $this->assertSame( 'minimal', $this->template()->choice( 5, false ) );
    }

    /**
     * An unknown template resolves to the default.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unknown_template_resolves_to_the_default(): void {
        $this->assertSame( 'overlay', $this->template()->resolve( 'poster', true ) );
        $this->assertSame( 'minimal', $this->template()->resolve( '', false ) );
    }

    /**
     * Choosing the default for the background stores nothing; another template is stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_choose_stores_only_a_template_other_than_the_default(): void {
        $this->template()->choose( 5, 'gradient', true );
        $this->assertSame( 'gradient', $this->meta[5][ OgImageTemplate::META ] );

        $this->template()->choose( 5, 'overlay', true );
        $this->assertArrayNotHasKey( OgImageTemplate::META, $this->meta[5] );

        $this->template()->choose( 5, 'overlay', false );
        $this->assertArrayNotHasKey( OgImageTemplate::META, $this->meta[5], 'Overlay without an image is the site template, the default.' );
    }
}
