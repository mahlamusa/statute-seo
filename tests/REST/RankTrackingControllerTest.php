<?php
/**
 * Tests for RankTrackingController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\RankTrackingController;
use StatuteSeo\Services\RankTracking\RankTrackingTool;
use WP_Error;
use WP_REST_Request;

/**
 * Covers the rank tracking permissions and the tool registration.
 *
 * @covers \StatuteSeo\REST\RankTrackingController
 * @covers \StatuteSeo\Services\RankTracking\RankTrackingTool
 */
class RankTrackingControllerTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Content Optimizers and administrators may manage tracked keywords; others may not.
     *
     * @dataProvider permission_cases
     *
     * @param string[] $caps    Capabilities the user holds.
     * @param bool     $allowed Expected result.
     *
     * @return void
     */
    public function test_permission_requires_optimizer_or_manage_options( array $caps, bool $allowed ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( string $cap ) use ( $caps ): bool {
                return in_array( $cap, $caps, true );
            }
        );

        $this->assertSame( $allowed, ( new RankTrackingController() )->check_permission() );
    }

    /**
     * Capability sets for the permission check.
     *
     * @return array<string, array{0: string[], 1: bool}>
     */
    public static function permission_cases(): array {
        return array(
            'content optimizer'             => array( array( 'statute_seo_optimizer' ), true ),
            'manage options'                => array( array( 'manage_options' ), true ),
            'edit posts only (contributor)' => array( array( 'edit_posts' ), false ),
            'no capability'                 => array( array(), false ),
        );
    }

    /**
     * A post's positions need the right to edit that post.
     *
     * @return void
     */
    public function test_post_permission_checks_edit_post(): void {
        Functions\expect( 'current_user_can' )->once()->with( 'edit_post', 42 )->andReturn( true );
        $request = new WP_REST_Request();
        $request->set_param( 'id', '42' );

        $this->assertTrue( ( new RankTrackingController() )->check_post_permission( $request ) );
    }

    /**
     * Keywords cannot be added for a post the user may not edit, so its title never shows.
     *
     * @return void
     */
    public function test_add_refuses_a_post_the_user_cannot_edit(): void {
        Functions\when( '__' )->returnArg();
        Functions\expect( 'current_user_can' )->once()->with( 'edit_post', 9 )->andReturn( false );
        $request = new WP_REST_Request();
        $request->set_param( 'keywords', array( 'shoes' ) );
        $request->set_param( 'post_id', 9 );

        $response = ( new RankTrackingController() )->add_keywords( $request );

        $this->assertSame( 403, $response->get_status() );
        $this->assertSame( 'invalid_post', $response->get_data()['code'] );
    }

    /**
     * The keyword limit error answer carries the limit and the keywords the account tracks.
     *
     * @return void
     */
    public function test_keyword_limit_answer_keeps_limit_and_active_count(): void {
        Functions\when( '__' )->returnArg();
        $error = new WP_Error(
            'keyword_limit_reached',
            'Your plan tracks up to 50 keywords.',
            array(
                'status'         => 429,
                'limit'          => 50,
                'current_active' => 50,
            )
        );

        $response = RankTrackingController::add_error_response( $error );

        $this->assertSame( 429, $response->get_status() );
        $this->assertSame( 'keyword_limit_reached', $response->get_data()['code'] );
        $this->assertSame( 50, $response->get_data()['limit'] );
        $this->assertSame( 50, $response->get_data()['current_active'] );
    }

    /**
     * Other add errors pass through the cloud error mapper unchanged.
     *
     * @return void
     */
    public function test_other_add_errors_have_no_limit(): void {
        Functions\when( '__' )->returnArg();

        $response = RankTrackingController::add_error_response( new WP_Error( 'invalid_keywords', 'Enter a keyword.', array( 'status' => 400 ) ) );

        $this->assertSame( 400, $response->get_status() );
        $this->assertArrayNotHasKey( 'limit', $response->get_data() );
    }

    /**
     * The tool registers without a cost key, for Content Optimizers.
     *
     * @return void
     */
    public function test_tool_has_no_cost(): void {
        Functions\when( '__' )->returnArg();

        $tools = ( new RankTrackingTool() )->add_tool( array() );

        $this->assertSame( 'rank-tracking', $tools[0]['id'] );
        $this->assertSame( '', $tools[0]['action'] );
        $this->assertSame( 'statute_seo_optimizer', $tools[0]['capability'] );
    }

    /**
     * Saving the country and language returns the saved setting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_locale_returns_the_setting(): void {
        $saved = array();
        Functions\when( 'update_option' )->alias(
            static function ( $name, $value ) use ( &$saved ) {
                $saved[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) use ( &$saved ) {
                return $saved[ $name ] ?? $fallback;
            }
        );
        $request = new WP_REST_Request();
        $request->set_param( 'country', 'GB' );
        $request->set_param( 'language', 'en' );

        $response = ( new RankTrackingController() )->save_locale( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame(
            array(
                'country'  => 'GB',
                'language' => 'en',
            ),
            $response->get_data()
        );
    }
}
