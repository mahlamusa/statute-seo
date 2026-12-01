<?php
/**
 * Tests for ImageWeightUnderThreshold.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Closure;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Audit\Criteria\ImageWeightUnderThreshold;
use stdClass;
use WP_Post;

/**
 * The result messages name the thresholds in use, including filtered ones.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\Criteria\ImageWeightUnderThreshold
 */
class ImageWeightUnderThresholdTest extends TestCase {

    /**
     * Set up Brain\Monkey and stub translation and size formatting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        // The audit requests images on this site; example.test is this site.
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'site_url' )->justReturn( 'https://example.test' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\when( 'size_format' )->alias(
            static function ( $bytes ) {
                return round( $bytes / 1024 ) . ' KB';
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
     * Run the criterion against one image of the given size.
     *
     * @since 1.0.0
     *
     * @param int $size Image size in bytes.
     *
     * @return CriterionResult The result.
     */
    private function evaluate_image_of_size( int $size ): CriterionResult {
        Functions\when( 'get_site_transient' )->justReturn(
            array(
                'code' => 200,
                'size' => $size,
            )
        );

        $ctx = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();
        Closure::bind(
            static function ( AuditContext $context ): void {
                $context->content_html = '<p><img src="https://example.test/a.jpg" alt="a"></p>';
            },
            null,
            AuditContext::class
        )( $ctx );

        $post     = new WP_Post( new stdClass() );
        $post->ID = 7;

        return ( new ImageWeightUnderThreshold() )->evaluate( $post, $ctx );
    }

    /**
     * Filter the thresholds to 100 KB (pass) and 200 KB (warn).
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function filter_thresholds(): void {
        Filters\expectApplied( 'statute_seo_audit_image_weight_threshold' )->andReturn(
            array(
                'pass' => 102400,
                'warn' => 204800,
            )
        );
    }

    /**
     * An image over a filtered warn threshold fails with that threshold in the message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fail_message_names_the_filtered_threshold(): void {
        $this->filter_thresholds();

        $result = $this->evaluate_image_of_size( 300000 );

        $this->assertSame( 'fail', $result->status );
        $this->assertSame( 'One or more images exceed 200 KB — consider optimising.', $result->message );
    }

    /**
     * An image between filtered thresholds warns with both thresholds in the message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_warning_message_names_the_filtered_thresholds(): void {
        $this->filter_thresholds();

        $result = $this->evaluate_image_of_size( 150000 );

        $this->assertSame( 'warning', $result->status );
        $this->assertSame( 'One or more images are between 100 KB and 200 KB — consider optimising.', $result->message );
    }

    /**
     * Without a filter, a passing image names the default pass threshold.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pass_message_names_the_default_threshold(): void {
        $result = $this->evaluate_image_of_size( 1000 );

        $this->assertSame( 'pass', $result->status );
        $this->assertSame( '1 image is under 500 KB.', $result->message );
    }
}
