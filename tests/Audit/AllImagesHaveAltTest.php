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
 * The block editor saves an empty alt on image blocks without alt text, so an
 * empty alt counts as missing unless the image is explicitly marked decorative
 * with role="presentation", role="none" or aria-hidden="true".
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
     * Img tags and whether each is missing alt text.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: bool}> Tag and expected result.
     */
    public static function tags(): array {
        return array(
            'alt text'                  => array( '<img src="a.jpg" alt="A cat">', false ),
            'single quoted alt text'    => array( "<img src='a.jpg' alt='A cat'>", false ),
            'unquoted alt text'         => array( '<img src="a.jpg" alt=cat>', false ),
            'empty alt'                 => array( '<img src="a.jpg" alt="">', true ),
            'block editor empty alt'    => array( '<img src="a.jpg" alt="" class="wp-image-5"/>', true ),
            'whitespace alt'            => array( '<img src="a.jpg" alt="  ">', true ),
            'single quoted empty alt'   => array( "<img src='a.jpg' alt=''>", true ),
            'bare alt attribute'        => array( '<img src="a.jpg" alt>', true ),
            'self closing alt'          => array( '<img src="a.jpg" alt/>', true ),
            'uppercase empty alt'       => array( '<IMG SRC="a.jpg" ALT="">', true ),
            'role presentation'         => array( '<img src="a.jpg" alt="" role="presentation">', false ),
            'role none'                 => array( '<img src="a.jpg" alt="" role="none">', false ),
            'role list starting none'   => array( '<img src="a.jpg" alt="" role="none img">', false ),
            'role list ending none'     => array( '<img src="a.jpg" alt="" role="img none">', true ),
            'uppercase role'            => array( '<IMG SRC="a.jpg" ALT="" ROLE="Presentation">', false ),
            'aria-hidden true'          => array( '<img src="a.jpg" alt="" aria-hidden="true">', false ),
            'bare alt with aria-hidden' => array( '<img src="a.jpg" alt aria-hidden="true">', false ),
            'aria-hidden false'         => array( '<img src="a.jpg" alt="" aria-hidden="false">', true ),
            'other role'                => array( '<img src="a.jpg" alt="" role="img">', true ),
            'role without alt'          => array( '<img src="a.jpg" role="presentation">', true ),
            'no alt'                    => array( '<img src="a.jpg">', true ),
            'data-alt only'             => array( '<img src="a.jpg" data-alt="x">', true ),
            'alt in a class'            => array( '<img src="a.jpg" class="alternate">', true ),
            'alt inside another value'  => array( '<img src="a.jpg" title="x alt=y">', true ),
        );
    }

    /**
     * An empty alt counts as missing unless the image is explicitly marked decorative.
     *
     * @dataProvider tags
     *
     * @since 1.0.0
     *
     * @param string $tag      Img tag.
     * @param bool   $expected Whether the alt text is missing.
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
     * Img tags and whether each is explicitly marked decorative.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: bool}> Tag and expected result.
     */
    public static function decorative_tags(): array {
        return array(
            'role presentation' => array( '<img src="a.jpg" alt="" role="presentation">', true ),
            'role none'         => array( '<img src="a.jpg" alt="" role="none">', true ),
            'aria-hidden true'  => array( '<img src="a.jpg" alt="" aria-hidden="true">', true ),
            'plain empty alt'   => array( '<img src="a.jpg" alt="">', false ),
            'alt text and role' => array( '<img src="a.jpg" alt="A cat" role="presentation">', false ),
            'role without alt'  => array( '<img src="a.jpg" role="presentation">', false ),
            'aria-hidden false' => array( '<img src="a.jpg" alt="" aria-hidden="false">', false ),
        );
    }

    /**
     * Only an empty alt with role="presentation", role="none" or aria-hidden="true" is decorative.
     *
     * @dataProvider decorative_tags
     *
     * @since 1.0.0
     *
     * @param string $tag      Img tag.
     * @param bool   $expected Whether the image is marked decorative.
     *
     * @return void
     */
    public function test_is_decorative( string $tag, bool $expected ): void {
        $this->assertSame( $expected, ImageAltAttribute::is_decorative( $tag ) );
    }

    /**
     * An image marked decorative next to an image with alt text passes the check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_marked_decorative_image_passes(): void {
        $this->assertSame( 'pass', $this->status_for( '<p><img src="a.jpg" alt="A cat"><img src="line.png" alt="" role="presentation"></p>' ) );
    }

    /**
     * A plain empty alt, as the block editor saves it, is flagged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_plain_empty_alt_warns(): void {
        $this->assertSame( 'warning', $this->status_for( '<p><img src="a.jpg" alt="A cat"><img src="b.jpg" alt="" class="wp-image-5"/></p>' ) );
    }

    /**
     * Two images without alt text fail the check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_two_images_without_alt_text_fail(): void {
        $this->assertSame( 'fail', $this->status_for( '<p><img src="a.jpg" alt=""><img src="b.jpg"></p>' ) );
    }
}
