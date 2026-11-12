<?php
/**
 * Tests for ContentBriefController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ContentBriefController;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use WP_Error;

/**
 * Covers the content brief routes' permissions, reads and draft creation.
 *
 * @covers \StatuteSeo\REST\ContentBriefController
 */
class ContentBriefControllerTest extends TestCase {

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
     * Grant the current user a set of capabilities.
     *
     * @param string[] $caps Capabilities the user holds.
     *
     * @return void
     */
    private function caps( array $caps ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( string $cap ) use ( $caps ): bool {
                return in_array( $cap, $caps, true );
            }
        );
    }

    /**
     * Content Optimizers and administrators may use the tool; others may not.
     *
     * @dataProvider permission_cases
     *
     * @param string[] $caps    Capabilities the user holds.
     * @param bool     $allowed Expected result for the brief.
     * @param bool     $draft   Expected result for the draft.
     *
     * @return void
     */
    public function test_permissions( array $caps, bool $allowed, bool $draft ): void {
        $this->caps( $caps );
        $controller = new ContentBriefController();

        $this->assertSame( $allowed, $controller->check_permission() );
        $this->assertSame( $draft, $controller->check_draft_permission() );
    }

    /**
     * Capability sets for the permission checks.
     *
     * @return array<string, array{0: string[], 1: bool, 2: bool}>
     */
    public static function permission_cases(): array {
        return array(
            'optimizer who can write posts' => array( array( 'statute_seo_optimizer', 'edit_posts' ), true, true ),
            'optimizer who cannot write'    => array( array( 'statute_seo_optimizer' ), true, false ),
            'administrator'                 => array( array( 'manage_options', 'edit_posts' ), true, true ),
            'edit posts only (contributor)' => array( array( 'edit_posts' ), false, false ),
            'no capability'                 => array( array(), false, false ),
        );
    }

    /**
     * GET returns the current user's record.
     *
     * @return void
     */
    public function test_get_brief_reads_the_current_user(): void {
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\expect( 'get_user_meta' )->once()->with( 3, '_statute_seo_content_brief', true )->andReturn(
            array(
                'status'  => 'completed',
                'keyword' => 'shoes',
                'brief'   => array(
                    'outline' => array(
                        array(
                            'level' => 2,
                            'text'  => 'Intro',
                        ),
                    ),
                ),
            )
        );

        $response = ( new ContentBriefController() )->get_brief();

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'completed', $response->get_data()['status'] );
        $this->assertSame( 'Intro', $response->get_data()['brief']['outline'][0]['text'] );
    }

    /**
     * GET reports a pending brief whose pending job is gone as failed, without touching the stored record.
     *
     * @return void
     */
    public function test_get_brief_fails_a_brief_whose_pending_job_is_gone(): void {
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'get_user_meta' )->justReturn(
            array(
                'status'  => 'pending',
                'keyword' => 'shoes',
                'job_id'  => 'j1',
            )
        );
        Functions\expect( 'get_transient' )->once()->with( 'statute_seo_job_j1' )->andReturn( false );
        Functions\expect( 'update_user_meta' )->never();

        $data = ( new ContentBriefController() )->get_brief()->get_data();

        $this->assertSame( 'failed', $data['status'] );
        $this->assertNotSame( '', $data['message'] );
        $this->assertSame( 'shoes', $data['keyword'] );
    }

    /**
     * GET keeps a brief pending while its pending job is stored.
     *
     * @return void
     */
    public function test_get_brief_keeps_a_brief_with_a_pending_job_pending(): void {
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'get_user_meta' )->justReturn(
            array(
                'status' => 'pending',
                'job_id' => 'j1',
            )
        );
        Functions\when( 'get_option' )->justReturn( '' );
        Functions\when( 'get_transient' )->justReturn(
            array(
                'type'       => 'content_brief',
                'connection' => '',
            )
        );

        $data = ( new ContentBriefController() )->get_brief()->get_data();

        $this->assertSame( 'pending', $data['status'] );
        $this->assertSame( '', $data['message'] );
    }

    /**
     * Drafting without a brief answers 400 with the reason.
     *
     * @return void
     */
    public function test_create_draft_without_brief_is_refused(): void {
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'get_user_meta' )->justReturn( '' );
        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Holds the draft lock.

        $response = ( new ContentBriefController() )->create_draft();
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Holds the draft lock.

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'no_brief', $response->get_data()['code'] );
    }
}
