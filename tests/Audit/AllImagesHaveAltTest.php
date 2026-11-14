<?php
/**
 * Tests for the image alt text audit check.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Closure;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\Criteria\AllImagesHaveAlt;
use StatuteSeo\Audit\ImageAltAttribute;
use stdClass;
use WP_Post;

/**
 * An empty alt marks a decorative image (W3C), so only a missing alt
 * attribute counts as missing alt text.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\Criteria\AllImagesHaveAlt
 * @covers \StatuteSeo\Audit\ImageAltAttribute
 */
class AllImagesHaveAltTest extends TestCase {

    /**
     * Set up Brain\Monkey and stub translation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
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
     * Img tags and whether each lacks an alt attribute.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: bool}> Tag and expected result.
     */
    public static function tags(): array {
        return array(
            'alt text'           => array( '<img src="a.jpg" alt="A cat">', false ),
            'empty alt'          => array( '<img src="a.jpg" alt="">', false ),
            'single quoted'      => array( "<img src='a.jpg' alt=''>", false ),
            'bare alt attribute' => array( '<img src="a.jpg" alt>', false ),
            'self closing alt'   => array( '<img src="a.jpg" alt/>', false ),
            'uppercase'          => array( '<IMG SRC="a.jpg" ALT="">', false ),
            'no alt'             => array( '<img src="a.jpg">', true ),
            'data-alt only'      => array( '<img src="a.jpg" data-alt="x">', true ),
            'alt in a class'     => array( '<img src="a.jpg" class="alternate">', true ),
        );
    }

    /**
     * Only a missing alt attribute counts as missing.
     *
     * @dataProvider tags
     *
     * @since 1.0.0
     *
     * @param string $tag      Img tag.
     * @param bool   $expected Whether the alt attribute is missing.
     *
     * @return void
     */
    public function test_is_missing( string $tag, bool $expected ): void {
        $this->assertSame( $expected, ImageAltAttribute::is_missing( $tag ) );
    }

    /**
     * Run the criterion against the given content.
     *
     * @since 1.0.0
     *
     * @param string $html Post content HTML.
     *
     * @return string The result status.
     */
    private function status_for( string $html ): string {
        $ctx = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();
        Closure::bind(
            function () use ( $html ) {
                $this->content_html = $html;
            },
            $ctx,
            AuditContext::class
        )();

        return ( new AllImagesHaveAlt() )->evaluate( new WP_Post( new stdClass() ), $ctx )->status;
    }

    /**
     * A decorative image with alt text alongside passes the check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_decorative_image_passes(): void {
        $this->assertSame( 'pass', $this->status_for( '<p><img src="a.jpg" alt="A cat"><img src="line.png" alt=""></p>' ) );
    }

    /**
     * An image without an alt attribute is flagged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_without_alt_attribute_warns(): void {
        $this->assertSame( 'warning', $this->status_for( '<p><img src="a.jpg" alt=""><img src="b.jpg"></p>' ) );
    }
}
