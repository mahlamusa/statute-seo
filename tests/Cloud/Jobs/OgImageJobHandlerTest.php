<?php
/**
 * Tests for OgImageJobHandler.
 *
 * @package StatuteSeo\Tests\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\OgImageJobHandler;

/**
 * Failure webhooks of social image renders.
 *
 * @covers \StatuteSeo\Cloud\Jobs\OgImageJobHandler
 * @since 1.0.0
 */
class OgImageJobHandlerTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey and Mockery.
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
     * A failed job of another type does not touch the post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_ignores_jobs_of_other_types(): void {
        Functions\expect( 'get_post_meta' )->never();
        Functions\expect( 'update_post_meta' )->never();
        Functions\expect( 'delete_post_meta' )->never();

        OgImageJobHandler::failed(
            'job-1',
            array(
                'type'    => 'faq',
                'post_id' => 5,
            ),
            array( 'error' => array( 'code' => 'render_failed' ) )
        );

        $this->addToAssertionCount( 1 );
    }

    /**
     * A failed job without a type does not touch the post either.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_ignores_jobs_without_a_type(): void {
        Functions\expect( 'get_post_meta' )->never();
        Functions\expect( 'update_post_meta' )->never();

        OgImageJobHandler::failed( 'job-1', array( 'post_id' => 5 ), array() );

        $this->addToAssertionCount( 1 );
    }
}
