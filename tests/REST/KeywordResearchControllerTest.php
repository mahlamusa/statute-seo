<?php
/**
 * Tests for KeywordResearchController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\KeywordResearchController;

/**
 * Covers reading the current user's keyword research run.
 *
 * @covers \StatuteSeo\REST\KeywordResearchController
 */
class KeywordResearchControllerTest extends TestCase {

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
     * Content Optimizers and administrators may use the tool; others may not.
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

        $this->assertSame( $allowed, ( new KeywordResearchController() )->check_permission() );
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
     * GET returns the current user's record.
     *
     * @return void
     */
    public function test_get_results_reads_the_current_user(): void {
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\expect( 'get_user_meta' )->once()->with( 3, '_statute_seo_keyword_research', true )->andReturn(
            array(
                'status'   => 'completed',
                'seed'     => 'shoes',
                'keywords' => array( array( 'term' => 'shoes' ) ),
            )
        );

        $response = ( new KeywordResearchController() )->get_results();

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'completed', $response->get_data()['status'] );
        $this->assertSame( 'shoes', $response->get_data()['keywords'][0]['term'] );
    }

    /**
     * GET reports a pending run whose pending job is gone as failed, without touching the stored record.
     *
     * @return void
     */
    public function test_get_results_fails_a_run_whose_pending_job_is_gone(): void {
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'get_user_meta' )->justReturn(
            array(
                'status' => 'pending',
                'seed'   => 'shoes',
                'job_id' => 'j1',
            )
        );
        Functions\expect( 'get_transient' )->once()->with( 'statute_seo_job_j1' )->andReturn( false );
        Functions\expect( 'update_user_meta' )->never();

        $data = ( new KeywordResearchController() )->get_results()->get_data();

        $this->assertSame( 'failed', $data['status'] );
        $this->assertNotSame( '', $data['message'] );
        $this->assertSame( 'shoes', $data['seed'] );
    }

    /**
     * GET keeps a run pending while its pending job is stored.
     *
     * @return void
     */
    public function test_get_results_keeps_a_run_with_a_pending_job_pending(): void {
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
                'type'       => 'keyword_research',
                'connection' => '',
            )
        );

        $data = ( new KeywordResearchController() )->get_results()->get_data();

        $this->assertSame( 'pending', $data['status'] );
        $this->assertSame( '', $data['message'] );
    }
}
