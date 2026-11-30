<?php
/**
 * Tests for the credit guard and the Statute Cloud check.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use StatuteSeo\Abilities\AbilitiesSetting;
use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use WP_Error;

/**
 * Covers every refusal of the credit guard, the dry run, the ceiling setting
 * and the Statute Cloud check, with the cloud client mocked.
 *
 * The example is the spec's: Optimize on 20 posts, 10 credits per post at
 * most, so a worst case of 200.
 *
 * @covers \StatuteSeo\Abilities\Support\CreditGuard
 * @covers \StatuteSeo\Abilities\Support\CloudRequirement
 * @covers \StatuteSeo\Abilities\AbilitiesSetting
 */
class CreditGuardTest extends AbilitiesTestCase {

    /**
     * A credit-spending definition priced at 10 credits a post, from `pricing.actions.optimize`.
     *
     * @param string $plan_action Statute Cloud action of the plan gate.
     *
     * @return AbilityDefinition Definition.
     */
    private function optimize( string $plan_action = '' ): AbilityDefinition {
        return AbilityDefinitionTest::definition()->spends_credits(
            static function ( array $input, array $cloud ) {
                $per_post = $cloud['pricing']['actions']['optimize'] ?? null;

                return is_int( $per_post ) ? $per_post * count( $input['post_ids'] ) : null;
            },
            $plan_action
        );
    }

    /**
     * Input for Optimize on 20 posts.
     *
     * @param array<string, mixed> $extra Other input.
     *
     * @return array<string, mixed> Input.
     */
    private function input( array $extra ): array {
        return array( 'post_ids' => range( 1, 20 ) ) + $extra;
    }

    /**
     * Run the guard against a cloud answering an account.
     *
     * @param array<string, mixed>|null $account     Account response, or null when not connected.
     * @param array<string, mixed>      $input       Input.
     * @param string                    $plan_action Statute Cloud action of the plan gate.
     *
     * @return array<string, mixed>|WP_Error Decision.
     */
    private function check( ?array $account, array $input, string $plan_action = '' ) {
        return ( new CreditGuard( new CloudRequirement( $this->cloud( $account ) ) ) )->check( $this->optimize( $plan_action ), $input );
    }

    /**
     * Assert a refusal and its data.
     *
     * @param mixed                $result Decision.
     * @param string               $code   Expected code.
     * @param array<string, mixed> $data   Expected data besides the status.
     *
     * @return void
     */
    private function assertRefused( $result, string $code, array $data = array() ): void {
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( $code, $result->get_error_code() );
        foreach ( $data as $key => $value ) {
            $this->assertSame( $value, $result->get_error_data()[ $key ], $key );
        }
    }

    /**
     * A missing, negative or non-integer max_credits is refused before the cloud is asked.
     *
     * @return void
     */
    public function test_missing_max_credits_is_invalid_input(): void {
        $reason = array( 'reason' => 'max_credits must be an integer of 0 or more' );
        $this->assertRefused( $this->check( $this->account(), $this->input( array() ) ), 'invalid_input', $reason );
        foreach ( array( -1, '-1', 'abc', '300abc', 5.5, '5.5', true, null, array( 300 ) ) as $max_credits ) {
            $this->assertRefused( $this->check( $this->account(), $this->input( array( 'max_credits' => $max_credits ) ) ), 'invalid_input', $reason );
        }
    }

    /**
     * A max_credits sent as an integer string is compared, and answered, as a number.
     *
     * @return void
     */
    public function test_numeric_string_max_credits_is_a_number(): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;

        $this->assertSame( 300, $this->check( $this->account(), $this->input( array( 'max_credits' => '300' ) ) )['max_credits'] );
        $this->assertSame( 300, $this->check( $this->account(), $this->input( array( 'max_credits' => ' 300 ' ) ) )['max_credits'] );
        $this->assertRefused(
            $this->check( $this->account( 90 ), $this->input( array( 'max_credits' => '150' ) ) ),
            'credit_budget_exceeded',
            array(
                'estimate'    => 200,
                'max_credits' => 150,
            )
        );
    }

    /**
     * A site that is not connected gets the connect URL.
     *
     * @return void
     */
    public function test_not_connected(): void {
        $this->assertRefused(
            $this->check( null, $this->input( array( 'max_credits' => 300 ) ) ),
            'not_connected',
            array( 'connect_url' => 'https://example.test/wp-admin/admin.php?page=statute-seo-ai' )
        );
    }

    /**
     * An unreachable cloud is reported as not connected.
     *
     * @return void
     */
    public function test_unreachable_cloud_is_not_connected(): void {
        $guard = new CreditGuard( new CloudRequirement( $this->cloud( $this->account(), false ) ) );

        $this->assertRefused( $guard->check( $this->optimize(), $this->input( array( 'max_credits' => 300 ) ) ), 'not_connected' );
    }

    /**
     * A site that moved since it connected must reconnect first.
     *
     * @return void
     */
    public function test_moved_site_is_not_connected(): void {
        $this->options['statute_seo_cloud_site_url'] = 'https://old.example.test/';

        $this->assertRefused( $this->check( $this->account(), $this->input( array( 'max_credits' => 300 ) ) ), 'not_connected' );
    }

    /**
     * Unknown prices are refused, never guessed.
     *
     * @return void
     */
    public function test_unknown_prices_are_pricing_unavailable(): void {
        $account = $this->account();
        unset( $account['pricing']['actions'] );

        $this->assertRefused( $this->check( $account, $this->input( array( 'max_credits' => 300 ) ) ), 'pricing_unavailable' );
    }

    /**
     * A plan below the action's minimum plan is refused with that plan.
     *
     * @return void
     */
    public function test_plan_required(): void {
        $this->assertRefused( $this->check( $this->account(), $this->input( array( 'max_credits' => 300 ) ), 'cloud_audit' ), 'plan_required', array( 'plan' => 'business' ) );
    }

    /**
     * An unknown plan order lets the call through; the cloud enforces the gate.
     *
     * @return void
     */
    public function test_unknown_plan_order_passes_the_plan_gate(): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;
        $account = $this->account();
        unset( $account['pricing']['plan_order'] );

        $this->assertIsArray( $this->check( $account, $this->input( array( 'max_credits' => 300 ) ), 'cloud_audit' ) );
    }

    /**
     * A budget under the estimate is refused with the estimate and balance (spec story 3).
     *
     * @return void
     */
    public function test_budget_exceeded(): void {
        $this->assertRefused(
            $this->check( $this->account( 90 ), $this->input( array( 'max_credits' => 150 ) ) ),
            'credit_budget_exceeded',
            array(
                'estimate'    => 200,
                'max_credits' => 150,
                'balance'     => 90,
            )
        );
    }

    /**
     * A budget over the default ceiling of 50 is refused by the ceiling (spec story 3).
     *
     * @return void
     */
    public function test_ceiling_exceeded(): void {
        $this->assertRefused(
            $this->check( $this->account(), $this->input( array( 'max_credits' => 300 ) ) ),
            'credit_ceiling_exceeded',
            array(
                'estimate' => 200,
                'ceiling'  => 50,
            )
        );
    }

    /**
     * A dry run answers the estimate, even when the balance is too low.
     *
     * @return void
     */
    public function test_dry_run_answers_the_estimate(): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;

        $decision = $this->check(
            $this->account( 5 ),
            $this->input(
                array(
                    'max_credits' => 300,
                    'dry_run'     => true,
                )
            )
        );

        $this->assertSame(
            array(
                'estimate'    => 200,
                'max_credits' => 300,
                'ceiling'     => 500,
                'balance'     => 5,
                'dry_run'     => true,
            ),
            $decision
        );
    }

    /**
     * The boolean-like forms of dry_run that WordPress validation accepts.
     *
     * @return array<string, array{0: mixed, 1: bool}> Value and whether it is a dry run.
     */
    public static function dry_run_forms(): array {
        return array(
            'string true'  => array( 'true', true ),
            'string TRUE'  => array( 'TRUE', true ),
            'string 1'     => array( '1', true ),
            'integer 1'    => array( 1, true ),
            'string false' => array( 'false', false ),
            'string 0'     => array( '0', false ),
            'integer 0'    => array( 0, false ),
            'false'        => array( false, false ),
        );
    }

    /**
     * Every boolean-like dry_run is read as WordPress validates it, so a string true never charges.
     *
     * @dataProvider dry_run_forms
     *
     * @param mixed $dry_run  Value sent.
     * @param bool  $expected Whether it is a dry run.
     *
     * @return void
     */
    public function test_dry_run_forms( $dry_run, bool $expected ): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;

        $decision = $this->check(
            $this->account( 500 ),
            $this->input(
                array(
                    'max_credits' => 300,
                    'dry_run'     => $dry_run,
                )
            )
        );

        $this->assertSame( $expected, $decision['dry_run'] );
    }

    /**
     * A string true dry run answers the estimate even when the balance is too low.
     *
     * @return void
     */
    public function test_string_dry_run_skips_the_balance_check(): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;

        $decision = $this->check(
            $this->account( 5 ),
            $this->input(
                array(
                    'max_credits' => 300,
                    'dry_run'     => 'true',
                )
            )
        );

        $this->assertTrue( $decision['dry_run'] );
        $this->assertSame( 200, $decision['estimate'] );
    }

    /**
     * A balance under the estimate is refused.
     *
     * @return void
     */
    public function test_insufficient_credits(): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 500;

        $this->assertRefused(
            $this->check( $this->account( 150 ), $this->input( array( 'max_credits' => 300 ) ) ),
            'insufficient_credits',
            array(
                'estimate' => 200,
                'balance'  => 150,
            )
        );
    }

    /**
     * Within the budget, ceiling and balance the call goes on.
     *
     * @return void
     */
    public function test_call_within_limits_goes_on(): void {
        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 200;

        $decision = $this->check( $this->account( 200 ), $this->input( array( 'max_credits' => 200 ) ) );

        $this->assertSame( 200, $decision['estimate'] );
        $this->assertFalse( $decision['dry_run'] );
    }

    /**
     * The ceiling defaults to 50, is clamped, and is part of the settings schema.
     *
     * @return void
     */
    public function test_ceiling_setting(): void {
        $this->assertSame( 50, AbilitiesSetting::max_credits_per_call() );

        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = -4;
        $this->assertSame( 0, AbilitiesSetting::max_credits_per_call() );

        $this->options['statute_seo_settings']['abilities']['max_credits_per_call'] = 'lots';
        $this->assertSame( 50, AbilitiesSetting::max_credits_per_call() );

        $field = AbilitiesSetting::schema()['fields']['max_credits_per_call'];
        $this->assertSame( 'integer', $field['type'] );
        $this->assertSame( 50, $field['default'] );
    }

    /**
     * The Statute Cloud check answers the context, or pricing_unavailable without action prices.
     *
     * @return void
     */
    public function test_cloud_requirement(): void {
        $context = ( new CloudRequirement( $this->cloud( $this->account() ) ) )->priced();
        $this->assertTrue( $context['connected'] );
        $this->assertSame( 500, $context['credit_balance'] );

        $this->transients = array();
        $account          = $this->account();
        unset( $account['pricing'] );
        $requirement = new CloudRequirement( $this->cloud( $account ) );
        $this->assertIsArray( $requirement->connected() );
        $this->assertSame( 'pricing_unavailable', $requirement->priced()->get_error_code() );

        $this->assertSame( 'not_connected', ( new CloudRequirement( $this->cloud( null ) ) )->priced()->get_error_code() );
    }
}
