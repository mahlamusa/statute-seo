<?php
/**
 * Tests for the bulk "Optimize SEO" admin notice.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Admin\BulkActions;
use WP_Error;

/**
 * BulkActions optimize-notice test suite.
 *
 * @covers \StatuteSeo\Admin\BulkActions
 */
class BulkActionsTest extends TestCase {

    /**
     * Pending notice returned by the stubbed get_transient().
     *
     * @var mixed
     */
    private $notice;

    /**
     * Set up Brain\Monkey and the WordPress function stubs the notice uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        if ( ! defined( 'STATUTE_SEO_HUB_BASE_URL' ) ) {
            define( 'STATUTE_SEO_HUB_BASE_URL', 'https://hub.statuteseo.com' );
        }

        $this->notice = false;

        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_html__' )->returnArg();
        Functions\when( 'esc_html' )->returnArg();
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'get_current_user_id' )->justReturn( 7 );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'apply_filters' )->alias(
            function ( $hook, $value ) {
                return $value;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function () {
                return $this->notice;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery between tests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Render the pending notices and return the captured HTML.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $notice Pending optimize notice payload.
     *
     * @return string Rendered notice HTML.
     */
    private function render( array $notice ): string {
        $this->notice = $notice;
        ob_start();
        ( new BulkActions() )->show_admin_notice();
        return (string) ob_get_clean();
    }

    /**
     * Build the stored notice payload for an error, via the private builder.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error returned by the bulk-optimize service.
     *
     * @return array<string, mixed> Notice payload.
     */
    private function build_notice( WP_Error $error ): array {
        $method = new ReflectionMethod( BulkActions::class, 'build_optimize_error_notice' );
        $method->setAccessible( true );
        return $method->invoke( new BulkActions(), $error );
    }

    /**
     * Cloud errors keep the HTTP status and API error code in the notice.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_notice_keeps_status_and_code(): void {
        $error = new WP_Error(
            'api_error',
            'Insufficient credits to submit job.',
            array(
                'status' => 402,
                'code'   => 'insufficient_credits',
            )
        );

        $this->assertSame(
            array(
                'type'    => 'error',
                'message' => 'Insufficient credits to submit job.',
                'status'  => 402,
                'code'    => 'insufficient_credits',
            ),
            $this->build_notice( $error )
        );
    }

    /**
     * Errors raised before reaching the cloud have no status or code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_notice_without_data_has_empty_status_and_code(): void {
        $notice = $this->build_notice( new WP_Error( 'no_valid_posts', 'No posts with content to optimize.' ) );

        $this->assertSame( 0, $notice['status'] );
        $this->assertSame( '', $notice['code'] );
    }

    /**
     * A 402 explains the credit shortfall and links to Billing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_insufficient_credits_links_to_billing(): void {
        $html = $this->render(
            array(
                'type'    => 'error',
                'message' => 'Insufficient credits to submit job.',
                'status'  => 402,
                'code'    => '',
            )
        );

        $this->assertStringContainsString( 'notice-error', $html );
        $this->assertStringContainsString( 'enough Statute Cloud credits', $html );
        $this->assertStringContainsString( 'href="https://hub.statuteseo.com/billing"', $html );
        $this->assertStringContainsString( 'Go to Billing', $html );
        $this->assertStringNotContainsString( 'Insufficient credits to submit job.', $html );
    }

    /**
     * A 429 credits_exhausted batch rejection explains the shortfall and links to Billing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_batch_credits_exhausted_links_to_billing(): void {
        $html = $this->render(
            array(
                'type'    => 'error',
                'message' => 'Not enough credits for this batch.',
                'status'  => 429,
                'code'    => 'credits_exhausted',
            )
        );

        $this->assertStringContainsString( 'enough Statute Cloud credits', $html );
        $this->assertStringContainsString( 'href="https://hub.statuteseo.com/billing"', $html );
    }

    /**
     * A 426 plan gate explains the plan limit and links to Billing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_plan_upgrade_required_links_to_billing(): void {
        $html = $this->render(
            array(
                'type'    => 'error',
                'message' => 'Please update Statute SEO to use the latest cloud features.',
                'status'  => 426,
                'code'    => 'plan_upgrade_required',
            )
        );

        $this->assertStringContainsString( 'not included in your current Statute Cloud plan', $html );
        $this->assertStringContainsString( 'href="https://hub.statuteseo.com/billing"', $html );
    }

    /**
     * Any other 426 is an outdated plugin, so it keeps the original message and no Billing link.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_upgrade_required_keeps_original_message(): void {
        $html = $this->render(
            array(
                'type'    => 'error',
                'message' => 'Please update Statute SEO to use the latest cloud features.',
                'status'  => 426,
                'code'    => 'connector_outdated',
            )
        );

        $this->assertStringContainsString( 'Please update Statute SEO to use the latest cloud features.', $html );
        $this->assertStringNotContainsString( '/billing', $html );
    }

    /**
     * Other errors render their own message without a Billing link.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_errors_render_plain_message(): void {
        $html = $this->render(
            array(
                'type'    => 'error',
                'message' => 'No posts with content to optimize.',
                'status'  => 0,
                'code'    => '',
            )
        );

        $this->assertStringContainsString( 'No posts with content to optimize.', $html );
        $this->assertStringNotContainsString( '/billing', $html );
    }

    /**
     * The Billing link follows the statute_seo_hub_web_url filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_billing_link_uses_hub_web_url_filter(): void {
        Functions\when( 'apply_filters' )->alias(
            function ( $hook, $value ) {
                return 'statute_seo_hub_web_url' === $hook ? 'https://hub.example.test' : $value;
            }
        );

        $html = $this->render(
            array(
                'type'    => 'error',
                'message' => 'Insufficient credits to submit job.',
                'status'  => 402,
                'code'    => '',
            )
        );

        $this->assertStringContainsString( 'href="https://hub.example.test/billing"', $html );
    }

    /**
     * Scope groups posted by the optimize modal are reduced to known keys.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_requested_groups_are_whitelisted(): void {
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( 'sanitize_key' )->alias( 'strtolower' );

        $_REQUEST[ BulkActions::GROUPS_FIELD ] = array( 'SEO_TITLE', 'body', 'evil', 'body' );
        $method                                = new ReflectionMethod( BulkActions::class, 'requested_groups' );
        $groups                                = $method->invoke( new BulkActions() );
        unset( $_REQUEST[ BulkActions::GROUPS_FIELD ] );

        $this->assertSame( array( 'seo_title', 'body' ), $groups );

        $this->assertSame( array(), $method->invoke( new BulkActions() ) );
    }
}
