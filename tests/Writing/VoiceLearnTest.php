<?php
/**
 * Tests for Learn from my posts.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use StatuteSeo\REST\VoiceLearnController;
use StatuteSeo\Writing\VoiceLearnPosts;
use StatuteSeo\Writing\VoiceLearnRequest;
use WP_Error;
use WP_Post;
use WP_Query;
use WP_REST_Request;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * Covers the post picker, the run a learn request builds and the ticket route's answers.
 *
 * @covers \StatuteSeo\Writing\VoiceLearnPosts
 * @covers \StatuteSeo\Writing\VoiceLearnRequest
 * @covers \StatuteSeo\REST\VoiceLearnController
 */
class VoiceLearnTest extends WritingTestCase {

    /**
     * Posts by ID.
     *
     * @var array<int, WP_Post>
     */
    private array $posts = array();

    /**
     * Fake ticket client.
     *
     * @var FakeTicketClient
     */
    private FakeTicketClient $tickets;

    /**
     * Set up the posts and WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->tickets = new FakeTicketClient();
        $this->posts   = array();
        foreach ( array( 1, 2, 3, 4, 5, 6 ) as $id ) {
            $this->add_post( $id, 'publish', '<p>Post ' . $id . ' text with <strong>markup</strong> [gallery ids="1"]</p>' );
        }

        Functions\when( 'get_post_types' )->justReturn(
            array(
                'post'       => 'post',
                'page'       => 'page',
                'attachment' => 'attachment',
            )
        );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return $this->posts[ (int) $id ] ?? null;
            }
        );
        Functions\when( 'get_the_title' )->alias(
            static function ( $post ) {
                return $post->post_title;
            }
        );
        Functions\when( 'strip_shortcodes' )->alias(
            static function ( $text ) {
                return (string) preg_replace( '/\[[^\]]*\]/', '', (string) $text );
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stub.
            }
        );
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
    }

    /**
     * Add a post.
     *
     * @param int    $id      Post ID.
     * @param string $status  Post status.
     * @param string $content Post content.
     *
     * @return void
     */
    private function add_post( int $id, string $status, string $content ): void {
        $post               = new WP_Post();
        $post->ID           = $id;
        $post->post_status  = $status;
        $post->post_type    = 'post';
        $post->post_title   = 'Title &amp; ' . $id;
        $post->post_content = $content;

        $this->posts[ $id ] = $post;
    }

    /**
     * The controller under test.
     *
     * @return VoiceLearnController Controller.
     */
    private function controller(): VoiceLearnController {
        $posts = new VoiceLearnPosts();

        return new VoiceLearnController( $this->tickets, new VoiceLearnRequest( $posts ), $posts );
    }

    /**
     * A learn request.
     *
     * @param mixed $post_ids Post IDs.
     *
     * @return WP_REST_Request Request.
     */
    private function request( $post_ids ): WP_REST_Request {
        $request = new WP_REST_Request( 'POST', '/statute-seo/v1/voice-learn' );
        $request->set_param( 'post_ids', $post_ids );

        return $request;
    }

    /**
     * Three to five published posts make a voice.learn run with their plain text.
     *
     * @return void
     */
    public function test_builds_a_voice_learn_run_from_the_posts(): void {
        $run = ( new VoiceLearnRequest( new VoiceLearnPosts() ) )->clean( array( 1, '2', 3, 3 ) );

        $this->assertIsArray( $run );
        $this->assertSame( 'voice.learn', $run['action'] );
        $this->assertSame( 'standard', $run['tier'] );
        $this->assertSame( 'en', $run['language'] );
        $this->assertSame( VoiceLearnRequest::MAX_WORDS, $run['max_words'] );
        $this->assertSame( 0, $run['post_id'] );
        $this->assertSame( '', $run['voice'] );
        $this->assertCount( 3, $run['input']['posts'] );
        $this->assertSame(
            array(
                'title'   => 'Title & 1',
                'content' => 'Post 1 text with markup',
            ),
            $run['input']['posts'][0]
        );
    }

    /**
     * Too few or too many posts, after removing duplicates, are refused.
     *
     * @dataProvider wrong_counts
     *
     * @param mixed $post_ids Post IDs.
     *
     * @return void
     */
    public function test_refuses_the_wrong_number_of_posts( $post_ids ): void {
        $run = ( new VoiceLearnRequest( new VoiceLearnPosts() ) )->clean( $post_ids );

        $this->assertInstanceOf( WP_Error::class, $run );
        $this->assertSame( 'invalid_run', $run->get_error_code() );
    }

    /**
     * Post ID lists with the wrong number of posts.
     *
     * @return array<string, array<int, mixed>> Cases.
     */
    public static function wrong_counts(): array {
        return array(
            'none'            => array( null ),
            'two'             => array( array( 1, 2 ) ),
            'two with repeat' => array( array( 1, 2, 2 ) ),
            'six'             => array( array( 1, 2, 3, 4, 5, 6 ) ),
            'not numbers'     => array( array( 'a', 'b', 'c' ) ),
        );
    }

    /**
     * Drafts, private posts, password protected posts, attachments and empty posts are refused.
     *
     * @return void
     */
    public function test_refuses_posts_that_do_not_qualify(): void {
        $this->add_post( 7, 'draft', 'Draft text' );
        $this->add_post( 8, 'publish', '<p> </p>[gallery]' );
        $this->add_post( 9, 'publish', 'Secret' );
        $this->posts[9]->post_password = 'pw';
        $this->add_post( 10, 'publish', 'Media' );
        $this->posts[10]->post_type = 'attachment';

        $request = new VoiceLearnRequest( new VoiceLearnPosts() );
        foreach ( array( 7, 8, 9, 10, 99 ) as $id ) {
            $this->assertInstanceOf( WP_Error::class, $request->clean( array( 1, 2, $id ) ), "Post $id" );
        }
    }

    /**
     * A long post is cut to the word limit.
     *
     * @return void
     */
    public function test_cuts_long_posts(): void {
        $this->add_post( 7, 'publish', str_repeat( 'word ', VoiceLearnPosts::WORDS_PER_POST + 50 ) );

        $post = ( new VoiceLearnPosts() )->text( 7 );

        $this->assertSame( VoiceLearnPosts::WORDS_PER_POST, count( explode( ' ', $post['content'] ) ) );
    }

    /**
     * The picker lists published posts of public types, newest first, without attachments.
     *
     * @return void
     */
    public function test_search_queries_published_public_posts(): void {
        Functions\when( 'get_post_type_object' )->justReturn( null );
        Functions\when( 'get_the_date' )->justReturn( 'May 1, 2026' );

        $found = ( new VoiceLearnPosts() )->search( 'coffee' );

        $this->assertSame( array(), $found );
        $this->assertSame( array( 'post', 'page' ), WP_Query::$last_args['post_type'] );
        $this->assertSame( 'publish', WP_Query::$last_args['post_status'] );
        $this->assertFalse( WP_Query::$last_args['has_password'] );
        $this->assertSame( 'coffee', WP_Query::$last_args['s'] );
    }

    /**
     * Only users who manage AI templates and may write with AI can learn a voice.
     *
     * @return void
     */
    public function test_needs_the_manage_ai_templates_capability(): void {
        $this->caps = array( 'statute_seo_optimizer' );
        $this->assertFalse( $this->controller()->check_permission() );

        $this->caps = array( 'statute_seo_ai_templates' );
        $this->assertFalse( $this->controller()->check_permission() );

        $this->caps = array( 'statute_seo_ai_templates', 'statute_seo_optimizer' );
        $this->assertTrue( $this->controller()->check_permission() );

        $this->caps = array( 'manage_options' );
        $this->assertTrue( $this->controller()->check_permission() );
    }

    /**
     * A good request answers with the ticket and sends the run for the current user.
     *
     * @return void
     */
    public function test_answers_with_the_ticket(): void {
        $response = $this->controller()->ticket( $this->request( array( 1, 2, 3 ) ) );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'ticket-1', $response->get_data()['ticket'] );
        $this->assertSame( 'voice.learn', $this->tickets->calls[0]['run']['action'] );
        $this->assertSame( 3, $this->tickets->calls[0]['user_id'] );
    }

    /**
     * Bad posts answer 400 without asking Statute Cloud.
     *
     * @return void
     */
    public function test_bad_posts_answer_400(): void {
        $response = $this->controller()->ticket( $this->request( array( 1 ) ) );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'invalid_run', $response->get_data()['code'] );
        $this->assertSame( array(), $this->tickets->calls );
    }

    /**
     * Statute Cloud rejecting the action means voice learning is not available yet.
     *
     * @return void
     */
    public function test_rejected_action_means_not_available_yet(): void {
        $this->tickets->ticket = new WP_Error(
            'api_error',
            'The selected action is invalid.',
            array(
                'status'         => 422,
                'code'           => '',
                'invalid_fields' => array( 'action' ),
            )
        );

        $response = $this->controller()->ticket( $this->request( array( 1, 2, 3 ) ) );

        $this->assertSame( 501, $response->get_status() );
        $this->assertSame( VoiceLearnController::UNAVAILABLE, $response->get_data()['code'] );
    }

    /**
     * Other validation answers and cloud errors pass through the cloud error mapper.
     *
     * @return void
     */
    public function test_other_errors_pass_through(): void {
        $this->tickets->ticket = new WP_Error(
            'api_error',
            'The posts field is required.',
            array(
                'status'         => 422,
                'code'           => '',
                'invalid_fields' => array( 'input.posts' ),
            )
        );
        $response              = $this->controller()->ticket( $this->request( array( 1, 2, 3 ) ) );
        $this->assertSame( 422, $response->get_status() );
        $this->assertSame( 'api_error', $response->get_data()['code'] );

        $this->tickets->ticket = new WP_Error(
            'api_error',
            'Out of credits.',
            array(
                'status' => 402,
                'code'   => '',
            )
        );
        $response              = $this->controller()->ticket( $this->request( array( 1, 2, 3 ) ) );
        $this->assertSame( 402, $response->get_status() );
        $this->assertSame( 'insufficient_credits', $response->get_data()['code'] );
    }
}
