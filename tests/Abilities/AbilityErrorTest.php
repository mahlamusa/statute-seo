<?php
/**
 * Tests for the ability errors.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use InvalidArgumentException;
use StatuteSeo\Abilities\Support\AbilityError;

/**
 * Covers every error code of the spec, its data and its HTTP status.
 *
 * @covers \StatuteSeo\Abilities\Support\AbilityError
 */
class AbilityErrorTest extends AbilitiesTestCase {

    /**
     * Every code in the spec's error table exists, with a message and a 4xx or 5xx status.
     *
     * @return void
     */
    public function test_every_spec_code_has_a_message_and_status(): void {
        $codes = array( 'not_connected', 'pricing_unavailable', 'credit_budget_exceeded', 'credit_ceiling_exceeded', 'insufficient_credits', 'plan_required', 'confirmation_required', 'forbidden_setting', 'module_inactive', 'job_not_found', 'job_running', 'not_found', 'invalid_input' );

        $this->assertSame( $codes, AbilityError::codes() );
        foreach ( $codes as $code ) {
            $error = AbilityError::create( $code );
            $this->assertSame( $code, $error->get_error_code() );
            $this->assertNotSame( '', $error->get_error_message() );
            $this->assertGreaterThanOrEqual( 400, $error->get_error_data()['status'] );
        }
    }

    /**
     * The data the code documents travels with the status.
     *
     * @return void
     */
    public function test_data_is_kept(): void {
        $error = AbilityError::create(
            'credit_budget_exceeded',
            array(
                'estimate'    => 200,
                'max_credits' => 150,
                'balance'     => 90,
            )
        );

        $this->assertSame(
            array(
                'status'      => 402,
                'estimate'    => 200,
                'max_credits' => 150,
                'balance'     => 90,
            ),
            $error->get_error_data()
        );
    }

    /**
     * A code outside the table is a programming error.
     *
     * @return void
     */
    public function test_unknown_code_throws(): void {
        $this->expectException( InvalidArgumentException::class );

        AbilityError::create( 'made_up' );
    }
}
