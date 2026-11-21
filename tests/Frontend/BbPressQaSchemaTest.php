<?php
/**
 * Tests for the bbPress QAPage schema.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\BbPress;
use stdClass;
use WP_Post;

/**
 * A topic gets a QAPage built from its text, except a password protected
 * topic, whose text and replies sit behind the password.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\BbPress
 */
class BbPressQaSchemaTest extends TestCase {

    /**
     * Set up Brain\Monkey and a single topic page with schema on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'is_bbpress' )->justReturn( true );
        Functions\when( 'bbp_is_single_topic' )->justReturn( true );
        Mockery::mock( 'alias:\StatuteSeo\Settings' )->shouldReceive( 'get' )->andReturn( true );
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
     * A topic with a password gets no QAPage, and its text is never read.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_topic_gets_no_qa_page(): void {
        $topic                = new WP_Post( new stdClass() );
        $topic->ID            = 7;
        $topic->post_password = 'secret';
        Functions\when( 'get_queried_object' )->justReturn( $topic );
        Functions\expect( 'bbp_get_topic_content' )->never();
        Functions\expect( 'bbp_has_replies' )->never();

        $graph = ( new BbPress() )->add_qa_page_schema( array( array( '@type' => 'WebPage' ) ) );

        $this->assertSame( array( array( '@type' => 'WebPage' ) ), $graph );
    }

    /**
     * A topic without a password gets a QAPage with its text.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_open_topic_gets_qa_page_with_its_text(): void {
        $topic     = new WP_Post( new stdClass() );
        $topic->ID = 7;
        Functions\when( 'get_queried_object' )->justReturn( $topic );
        Functions\when( 'bbp_get_topic_title' )->justReturn( 'Question' );
        Functions\when( 'bbp_get_topic_content' )->justReturn( 'Open topic text' );
        Functions\when( 'bbp_get_topic_reply_count' )->justReturn( 0 );
        Functions\when( 'get_the_date' )->justReturn( '2026-11-21T00:00:00+00:00' );
        Functions\when( 'bbp_get_topic_author_display_name' )->justReturn( 'Ana' );
        Functions\when( 'bbp_has_replies' )->justReturn( false );

        $graph = ( new BbPress() )->add_qa_page_schema( array() );

        $this->assertSame( 'QAPage', $graph[0]['@type'] );
        $this->assertSame( 'Open topic text', $graph[0]['mainEntity']['text'] );
    }
}
