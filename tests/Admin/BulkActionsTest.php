<?php
/**
 * Tests for the bulk "Optimize SEO" admin notice and dialog hand-off.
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
     * Users who may optimize get the AI bulk actions and the audit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_optimizers_get_the_ai_bulk_actions(): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) {
                return 'statute_seo_optimizer' === $cap;
            }
        );

        $actions = ( new BulkActions() )->add_bulk_actions( array( 'trash' => 'Move to Trash' ) );

        $this->assertSame(
            array( 'trash', BulkActions::ACTION_OPTIMIZE, BulkActions::ACTION_META, BulkActions::ACTION_AUDIT ),
            array_keys( $actions )
        );
    }

    /**
     * Users who may not run the AI actions, such as contributors, only get the audit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ai_bulk_actions_are_hidden_from_users_who_cannot_run_them(): void {
        Functions\when( 'current_user_can' )->justReturn( false );

        $actions = ( new BulkActions() )->add_bulk_actions( array( 'trash' => 'Move to Trash' ) );

        $this->assertSame( array( 'trash', BulkActions::ACTION_AUDIT ), array_keys( $actions ) );
    }

    /**
     * Credit, plan and connection errors are kept as the mapped cloud error, without the status.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_dialog_errors_keep_the_mapped_cloud_error(): void {
        $credits = $this->build_notice(
            new WP_Error(
                'api_error',
                'Insufficient credits to submit job.',
                array(
                    'status'         => 402,
                    'code'           => 'insufficient_credits',
                    'credit_balance' => 3,
                )
            )
        );

        $this->assertSame( 'cloud', $credits['type'] );
        $this->assertSame( 'insufficient_credits', $credits['error']['code'] );
        $this->assertSame( 'top_up', $credits['error']['cta'] );
        $this->assertSame( 3, $credits['error']['credit_balance'] );
        $this->assertArrayNotHasKey( 'status', $credits['error'] );

        $exhausted = $this->build_notice(
            new WP_Error(
                'api_error',
                'Not enough credits for this batch.',
                array(
                    'status' => 429,
                    'code'   => 'credits_exhausted',
                )
            )
        );
        $this->assertSame( 'insufficient_credits', $exhausted['error']['code'] );

        $plan = $this->build_notice(
            new WP_Error(
                'api_error',
                'Plan upgrade required.',
                array(
                    'status' => 426,
                    'code'   => 'plan_upgrade_required',
                )
            )
        );
        $this->assertSame( 'plan_required', $plan['error']['code'] );

        $connect = $this->build_notice( new WP_Error( 'not_connected', 'Not connected.' ) );
        $this->assertSame( 'not_connected', $connect['error']['code'] );

        $locked = $this->build_notice(
            new WP_Error(
                'api_error',
                'Site Locked',
                array(
                    'status' => 423,
                    'code'   => 'site_locked',
                )
            )
        );
        $this->assertSame( 'cloud', $locked['type'] );
        $this->assertSame( 'site_locked', $locked['error']['code'] );

        $org_locked = $this->build_notice(
            new WP_Error(
                'api_error',
                'Organization Locked',
                array(
                    'status'              => 423,
                    'code'                => 'organization_locked',
                    'organization_status' => 'suspended',
                )
            )
        );
        $this->assertSame( 'cloud', $org_locked['type'] );
        $this->assertSame( 'organization_locked', $org_locked['error']['code'] );
    }

    /**
     * Any other error, including an outdated plugin 426, keeps its own message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_errors_keep_their_message(): void {
        $outdated = $this->build_notice(
            new WP_Error(
                'api_error',
                'Please update Statute SEO to use the latest Statute Cloud features.',
                array(
                    'status' => 426,
                    'code'   => 'connector_outdated',
                )
            )
        );

        $this->assertSame( 'error', $outdated['type'] );
        $this->assertSame( 'Please update Statute SEO to use the latest Statute Cloud features.', $outdated['message'] );

        $local = $this->build_notice( new WP_Error( 'no_valid_posts', 'No posts with content to optimize.' ) );
        $this->assertSame( 'error', $local['type'] );
        $this->assertArrayHasKey( 'message', $local );
    }

    /**
     * A cloud error is handed to the drawer script instead of rendering a notice.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_error_is_handed_to_the_drawer(): void {
        $added = array();
        Functions\when( 'wp_script_is' )->alias(
            function ( $handle, $state ) {
                return 'statute-seo-drawer' === $handle && 'enqueued' === $state;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_add_inline_script' )->alias(
            function ( $handle, $data, $position ) use ( &$added ) {
                $added[] = array( $handle, $data, $position );
                return true;
            }
        );

        $html = $this->render(
            array(
                'type'  => 'cloud',
                'error' => array(
                    'code'    => 'insufficient_credits',
                    'message' => 'Not enough credits.',
                    'cta'     => 'top_up',
                ),
            )
        );

        $this->assertSame( '', $html );
        $this->assertCount( 1, $added );
        $this->assertSame( 'statute-seo-drawer', $added[0][0] );
        $this->assertSame( 'before', $added[0][2] );
        $this->assertStringContainsString( 'window.statuteSeoDrawer.bulkOptimizeError = {"code":"insufficient_credits"', $added[0][1] );
    }

    /**
     * Markup in a cloud-supplied field cannot close or confuse the inline script.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_error_hand_off_escapes_markup(): void {
        $added = '';
        Functions\when( 'wp_script_is' )->alias(
            function ( $handle, $state ) {
                return 'enqueued' === $state;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_add_inline_script' )->alias(
            function ( $handle, $data ) use ( &$added ) {
                $added = $data;
                return true;
            }
        );

        $this->render(
            array(
                'type'  => 'cloud',
                'error' => array(
                    'code'          => 'plan_required',
                    'message'       => 'Upgrade.',
                    'cta'           => 'upgrade',
                    'required_plan' => '<!--<script></script><img src=x onerror=alert(1)>&',
                ),
            )
        );

        $this->assertStringNotContainsString( '<', $added );
        $this->assertStringNotContainsString( '>', $added );
        $this->assertStringNotContainsString( '&', $added );
        $this->assertStringContainsString( trim( wp_json_encode( '<!--<script>', JSON_HEX_TAG ), '"' ), $added );
    }

    /**
     * Without the drawer a cloud error falls back to a notice with its message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_error_without_drawer_renders_its_message(): void {
        Functions\when( 'wp_script_is' )->justReturn( false );

        $html = $this->render(
            array(
                'type'  => 'cloud',
                'error' => array(
                    'code'    => 'plan_required',
                    'message' => 'Upgrade your plan.',
                    'cta'     => 'upgrade',
                ),
            )
        );

        $this->assertStringContainsString( 'notice-error', $html );
        $this->assertStringContainsString( 'Upgrade your plan.', $html );
    }

    /**
     * Other errors render their own message.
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
            )
        );

        $this->assertStringContainsString( 'notice-error', $html );
        $this->assertStringContainsString( 'No posts with content to optimize.', $html );
    }

    /**
     * The success notice counts the posts skipped for lack of an SEO audit,
     * naming the items by the listed post type's labels.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_success_notice_counts_posts_without_an_audit(): void {
        global $typenow;
        $typenow = 'licensio_article'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The listed post type of the screen under test.
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\expect( 'get_post_type_object' )->with( 'licensio_article' )->andReturn(
            (object) array(
                'labels' => (object) array(
                    'singular_name' => 'Article',
                    'name'          => 'Articles',
                ),
            )
        );

        $html    = $this->render(
            array(
                'type'        => 'success',
                'count'       => 3,
                'skipped'     => 1,
                'too_long'    => 2,
                'in_progress' => 1,
                'not_audited' => 2,
            )
        );
        $typenow = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the screen under test.

        $this->assertStringContainsString( 'notice-success', $html );
        $this->assertStringContainsString( '3 Articles queued for SEO optimization.', $html );
        $this->assertStringContainsString( '1 Article skipped: nothing to optimize.', $html );
        $this->assertStringContainsString( '2 Articles skipped: too long to optimize with AI.', $html );
        $this->assertStringContainsString( '1 Article skipped: an AI optimization is already running for it.', $html );
        $this->assertStringContainsString( '2 Articles skipped: they have no SEO audit yet.', $html );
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

    /**
     * The count of posts the optimize modal left out for lack of an audit is a non-negative number capped at one batch.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_requested_not_audited_is_a_capped_count(): void {
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        $method = new ReflectionMethod( BulkActions::class, 'requested_not_audited' );

        $_REQUEST[ BulkActions::NOT_AUDITED_FIELD ] = '4';
        $this->assertSame( 4, $method->invoke( new BulkActions() ) );

        $_REQUEST[ BulkActions::NOT_AUDITED_FIELD ] = '999';
        $this->assertSame( 50, $method->invoke( new BulkActions() ) );

        unset( $_REQUEST[ BulkActions::NOT_AUDITED_FIELD ] );
        $this->assertSame( 0, $method->invoke( new BulkActions() ) );
    }

    /**
     * The Posts list audit queues the posts the user may edit and counts the rest as skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_audit_queues_only_the_editable_posts(): void {
        $queued = array();
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\when( '_prime_post_caches' )->justReturn( null );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $post_id = 0 ): bool {
                return 'edit_post' === $cap && 9 !== $post_id;
            }
        );
        Functions\when( 'as_enqueue_async_action' )->alias(
            static function ( $hook, $args ) use ( &$queued ) {
                $queued[] = $args[0];
                return 1;
            }
        );
        Functions\when( 'add_query_arg' )->alias(
            static function ( array $args, string $url ): string {
                return $url . '?' . http_build_query( $args );
            }
        );

        $url = ( new BulkActions() )->handle_bulk_action( 'edit.php', BulkActions::ACTION_AUDIT, array( 4, 9, 7 ) );

        $this->assertSame( 'edit.php?statute_seo_audited=2&statute_seo_audit_skipped=1', $url );
        $this->assertSame( array( 4, 7 ), $queued );
    }

    /**
     * The audit notice names the listed items by their post type's labels.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_audit_notice_names_the_items_by_the_post_type_labels(): void {
        global $typenow;
        $typenow = 'licensio_article'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The listed post type of the screen under test.
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\expect( 'get_post_type_object' )->with( 'licensio_article' )->andReturn(
            (object) array(
                'labels' => (object) array(
                    'singular_name' => 'Article',
                    'name'          => 'Articles',
                ),
            )
        );

        $_GET['statute_seo_audited']       = '2';
        $_GET['statute_seo_audit_skipped'] = '1';
        $html                              = $this->render( array() );

        $this->assertStringContainsString( 'notice-success', $html );
        $this->assertStringContainsString( '2 Articles queued for SEO audit. 1 Article skipped: you are not allowed to edit it.', $html );

        $_GET['statute_seo_audited']       = '0';
        $_GET['statute_seo_audit_skipped'] = '3';
        $html                              = $this->render( array() );
        unset( $_GET['statute_seo_audited'], $_GET['statute_seo_audit_skipped'] );
        $typenow = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the screen under test.

        $this->assertStringContainsString( 'notice-warning', $html );
        $this->assertStringContainsString( '3 Articles skipped: you are not allowed to edit them.', $html );
        $this->assertStringNotContainsString( 'queued', $html );
    }
}
