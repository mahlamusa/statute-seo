<?php
/**
 * Tests for OptimizePricing.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\OptimizePricing;
use WP_Error;

/**
 * Covers reading optimize pricing from the account response.
 *
 * @covers \StatuteSeo\Optimize\OptimizePricing
 */
class OptimizePricingTest extends TestCase {

    /**
     * Pricing is read from pricing.optimize.
     *
     * @return void
     */
    public function test_reads_pricing(): void {
        $this->assertSame(
            array(
                'base'       => 1,
                'per_metric' => 2,
                'max'        => 10,
            ),
            OptimizePricing::from_account(
                array(
                    'plan'    => 'pro',
                    'pricing' => array(
                        'optimize' => array(
                            'base'       => '1',
                            'per_metric' => 2,
                            'max'        => 10,
                        ),
                    ),
                )
            )
        );
    }

    /**
     * Missing or incomplete pricing, or a failed account call, yields null.
     *
     * @return void
     */
    public function test_missing_pricing_is_null(): void {
        $this->assertNull( OptimizePricing::from_account( array( 'plan' => 'pro' ) ) );
        $this->assertNull( OptimizePricing::from_account( array( 'pricing' => array( 'optimize' => array( 'base' => 1 ) ) ) ) );
        $this->assertNull( OptimizePricing::from_account( new WP_Error( 'cloud_unreachable', 'x' ) ) );
    }
}
