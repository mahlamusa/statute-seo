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
use ReflectionMethod;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use StatuteSeo\Services\RankTracking\RankTrackingTool;
use StatuteSeo\Tests\Support\PostAccessFixture;
use WP_Error;
use WP_REST_Request;

/**
 * Covers the rank tracking permissions and the tool registration.
 *
 * @covers \StatuteSeo\REST\RankTrackingController
 * @covers \StatuteSeo\Services\RankTracking\RankTrackingTool
 */
class RankTrackingControllerTest extends TestCase {

    use PostAccessFixture;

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
     * Track keywords in an in-memory store: shoes for the author's own draft,
     * boots for another author's draft, hats for another author's published
     * post, socks for no post, gloves for a post that no longer exists and
     * scarves for another author's trashed post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function store_keywords(): void {
        $options = array();
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) use ( &$options ) {
                return $options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            static function ( $name, $value ) use ( &$options ) {
                $options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        RankTrackingStore::add( array( 'shoes' ), self::$post_ids['own draft'], 2840, 'en' );
        RankTrackingStore::add( array( 'boots' ), self::$post_ids['other draft'], 2840, 'en' );
        RankTrackingStore::add( array( 'hats' ), self::$post_ids['other published'], 2840, 'en' );
        RankTrackingStore::add( array( 'socks' ), 0, 2840, 'en' );
        RankTrackingStore::add( array( 'gloves' ), self::$post_ids['nonexistent'], 2840, 'en' );
        RankTrackingStore::add( array( 'scarves' ), self::$post_ids['other trashed'], 2840, 'en' );
    }

    /**
     * An author cannot stop tracking a keyword added for another author's post; the cloud is never asked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_remove_refuses_a_keyword_of_a_post_the_user_cannot_edit(): void {
        Functions\when( '__' )->returnArg();
        $this->store_keywords();
        $this->act_as( 'author' );
        $request = new WP_REST_Request();
        $request->set_param( 'keyword', ' Boots ' );

        $response = ( new RankTrackingController() )->remove_keyword( $request );

        $this->assertSame( 403, $response->get_status() );
        $this->assertSame( 'invalid_post', $response->get_data()['code'] );
        $this->assertArrayHasKey( 'boots', RankTrackingStore::all() );
    }

    /**
     * An author gets the same refusal for a keyword of a deleted post as for
     * one of a post they may not edit, so it does not tell the post is gone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_remove_refusal_is_the_same_for_a_deleted_post(): void {
        Functions\when( '__' )->returnArg();
        $this->store_keywords();
        $this->act_as( 'author' );
        $responses = array();
        foreach ( array( 'boots', 'gloves' ) as $keyword ) {
            $request = new WP_REST_Request();
            $request->set_param( 'keyword', $keyword );
            $response    = ( new RankTrackingController() )->remove_keyword( $request );
            $responses[] = array( $response->get_status(), $response->get_data() );
        }

        $this->assertSame( 403, $responses[0][0] );
        $this->assertSame( $responses[0], $responses[1] );
    }

    /**
     * Who may stop tracking which keyword: the same rule as adding it.
     *
     * @since 1.0.0
     *
     * @dataProvider remove_cases
     *
     * @param string $role    Current user's role.
     * @param string $keyword Keyword.
     * @param bool   $allowed Expected result.
     *
     * @return void
     */
    public function test_who_may_remove_a_keyword( string $role, string $keyword, bool $allowed ): void {
        $this->store_keywords();
        $this->act_as( $role );

        $can_remove = new ReflectionMethod( RankTrackingController::class, 'can_remove' );
        $can_remove->setAccessible( true );

        $this->assertSame( $allowed, $can_remove->invoke( new RankTrackingController(), $keyword ) );
    }

    /**
     * Remove cases.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function remove_cases(): array {
        return array(
            'author, own post'               => array( 'author', 'shoes', true ),
            'author, other draft'            => array( 'author', 'boots', false ),
            'author, other published'        => array( 'author', 'hats', false ),
            'author, no post'                => array( 'author', 'socks', true ),
            'author, not tracked here'       => array( 'author', 'mittens', true ),
            'author, deleted post'           => array( 'author', 'gloves', false ),
            'author, other trashed'          => array( 'author', 'scarves', false ),
            'editor, other draft'            => array( 'editor', 'boots', true ),
            'editor, deleted post'           => array( 'editor', 'gloves', true ),
            'editor, other trashed'          => array( 'editor', 'scarves', true ),
            'subscriber, deleted post'       => array( 'subscriber', 'gloves', false ),
            'administrator, deleted post'    => array( 'administrator', 'gloves', true ),
            'administrator, other published' => array( 'administrator', 'hats', true ),
        );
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
