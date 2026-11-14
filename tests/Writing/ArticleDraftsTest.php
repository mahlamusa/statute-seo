<?php
/**
 * Tests for the article wizard drafts and their REST controller.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use StatuteSeo\REST\ArticleDraftController;
use StatuteSeo\Writing\ArticleDrafts;
use WP_Post;
use WP_REST_Request;

/**
 * Covers reading and saving the wizard's draft, the draft-only rule and the route permissions.
 *
 * @covers \StatuteSeo\Writing\ArticleDrafts
 * @covers \StatuteSeo\REST\ArticleDraftController
 */
class ArticleDraftsTest extends WritingTestCase {

    /**
     * Posts by ID.
     *
     * @var array<int, WP_Post>
     */
    private array $posts = array();

    /**
     * Arguments of each `wp_update_post()` call.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $updates = array();

    /**
     * Posts the current user may edit.
     *
     * @var int[]
     */
    private array $editable = array();

    /**
     * ID of the user holding each post's lock.
     *
     * @var array<int, int>
     */
    private array $locks = array();

    /**
     * Post types without the editor.
     *
     * @var string[]
     */
    private array $no_editor = array();

    /**
     * Set up the post stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->posts     = array();
        $this->updates   = array();
        $this->editable  = array();
        $this->locks     = array();
        $this->no_editor = array();

        Functions\when( 'wp_check_post_lock' )->alias(
            function ( $id ) {
                return $this->locks[ (int) $id ] ?? false;
            }
        );
        Functions\when( 'post_type_supports' )->alias(
            function ( $type, $feature ): bool {
                return 'editor' !== $feature || ! in_array( $type, $this->no_editor, true );
            }
        );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return $this->posts[ (int) $id ] ?? null;
            }
        );
        Functions\when( 'wp_slash' )->returnArg();
        Functions\when( 'sanitize_title' )->alias(
            static function ( $value ) {
                return strtolower( trim( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', (string) $value ), '-' ) );
            }
        );
        Functions\when( 'wp_update_post' )->alias(
            function ( $update ) {
                $this->updates[]    = $update;
                $post               = $this->posts[ $update['ID'] ];
                $post->post_status  = $update['post_status'];
                $post->post_title   = $update['post_title'] ?? $post->post_title;
                $post->post_content = $update['post_content'] ?? $post->post_content;
                return $update['ID'];
            }
        );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap, $id = 0 ): bool {
                return 'edit_post' === $cap ? in_array( (int) $id, $this->editable, true ) : in_array( $cap, $this->caps, true );
            }
        );
    }

    /**
     * Add a post.
     *
     * @param int    $id     Post ID.
     * @param string $status Post status.
     *
     * @return void
     */
    private function add_post( int $id, string $status ): void {
        $post               = new WP_Post();
        $post->ID           = $id;
        $post->post_status  = $status;
        $post->post_type    = 'post';
        $post->post_title   = '';
        $post->post_content = '<p>Old</p>';
        $this->posts[ $id ] = $post;
    }

    /**
     * A request for a post with a JSON body.
     *
     * @param int                  $id   Post ID.
     * @param array<string, mixed> $body Body.
     *
     * @return WP_REST_Request Request.
     */
    private function request( int $id, array $body = array() ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'id', $id );
        $request->set_json_params( $body );

        return $request;
    }

    /**
     * Saving an auto-draft makes it a draft, filters the content and sets the title and slug.
     *
     * @return void
     */
    public function test_save_auto_draft(): void {
        $this->add_post( 7, 'auto-draft' );

        $saved = ( new ArticleDrafts() )->save(
            7,
            array(
                'title'   => 'Trail <b>shoes</b>',
                'content' => '<h2>Fit</h2><p>Snug.</p><script>alert(1)</script>',
                'slug'    => 'Trail Shoes Guide',
            )
        );

        $this->assertSame( 'draft', $saved['status'] );
        $this->assertSame( 'Trail shoes', $saved['title'] );
        $this->assertSame( '<h2>Fit</h2><p>Snug.</p>', $saved['content'] );
        $this->assertSame( 'trail-shoes-guide', $this->updates[0]['post_name'] );
    }

    /**
     * An author allowed to post any HTML keeps it, as on a normal save.
     *
     * @return void
     */
    public function test_save_keeps_html_for_unfiltered_html(): void {
        $this->add_post( 11, 'draft' );
        $this->caps = array( 'unfiltered_html' );

        $saved = ( new ArticleDrafts() )->save( 11, array( 'content' => '<p>Embed</p><script>track()</script>' ) );

        $this->assertSame( '<p>Embed</p><script>track()</script>', $saved['content'] );
    }

    /**
     * A post waiting for review stays so, and fields that are not sent are left alone.
     *
     * @return void
     */
    public function test_save_keeps_pending_and_missing_fields(): void {
        $this->add_post( 8, 'pending' );

        $saved = ( new ArticleDrafts() )->save( 8, array( 'title' => 'New' ) );

        $this->assertSame( 'pending', $saved['status'] );
        $this->assertSame( '<p>Old</p>', $saved['content'] );
        $this->assertArrayNotHasKey( 'post_content', $this->updates[0] );
        $this->assertArrayNotHasKey( 'post_name', $this->updates[0] );
    }

    /**
     * A published post is never saved, and a missing post is reported.
     *
     * @return void
     */
    public function test_refuses_published_and_missing_posts(): void {
        $this->add_post( 9, 'publish' );
        $drafts = new ArticleDrafts();

        $published = $drafts->save( 9, array( 'content' => '<p>New</p>' ) );
        $this->assertSame( 'not_a_draft', $published->get_error_code() );
        $this->assertSame( array(), $this->updates );

        $this->assertSame( 'post_not_found', $drafts->save( 404, array() )->get_error_code() );
        $this->assertSame( 'post_not_found', $drafts->get( 404 )->get_error_code() );
    }

    /**
     * Content is refused for a post type without the editor; a slug alone is still saved.
     *
     * @return void
     */
    public function test_refuses_content_for_post_type_without_editor(): void {
        $this->add_post( 12, 'draft' );
        $this->posts[12]->post_type = 'statute_form';
        $this->no_editor            = array( 'statute_form' );
        $drafts                     = new ArticleDrafts();

        $refused = $drafts->save( 12, array( 'content' => '<p>New</p>' ) );
        $this->assertSame( 'no_editor', $refused->get_error_code() );
        $this->assertSame( array(), $this->updates );

        $saved = $drafts->save( 12, array( 'slug' => 'form' ) );
        $this->assertSame( 'draft', $saved['status'] );
        $this->assertSame( 'form', $this->updates[0]['post_name'] );
    }

    /**
     * A post another user has open is not saved.
     *
     * @return void
     */
    public function test_refuses_locked_post(): void {
        $this->add_post( 13, 'draft' );
        $this->locks[13] = 2;

        $result = ( new ArticleDrafts() )->save( 13, array( 'content' => '<p>New</p>' ) );

        $this->assertSame( 'post_locked', $result->get_error_code() );
        $this->assertSame( 423, $result->get_error_data()['status'] );
        $this->assertSame( array(), $this->updates );
    }

    /**
     * Content that is far too long is refused.
     *
     * @return void
     */
    public function test_refuses_long_content(): void {
        $this->add_post( 10, 'draft' );

        $result = ( new ArticleDrafts() )->save( 10, array( 'content' => str_repeat( 'a', 400001 ) ) );

        $this->assertSame( 'content_too_long', $result->get_error_code() );
    }

    /**
     * The routes need the writing capability and the right to edit the post.
     *
     * @return void
     */
    public function test_permissions(): void {
        $controller = new ArticleDraftController( new ArticleDrafts() );

        $this->editable = array( 7 );
        $this->assertFalse( $controller->check_permission( $this->request( 7 ) ) );

        $this->caps = array( 'statute_seo_optimizer' );
        $this->assertTrue( $controller->check_permission( $this->request( 7 ) ) );
        $this->assertFalse( $controller->check_permission( $this->request( 8 ) ) );
        $this->assertFalse( $controller->check_permission( $this->request( 0 ) ) );

        $this->caps = array( 'manage_options' );
        $this->assertTrue( $controller->check_permission( $this->request( 7 ) ) );
    }

    /**
     * The controller answers the draft, and maps errors to their status.
     *
     * @return void
     */
    public function test_controller_responses(): void {
        $this->add_post( 7, 'draft' );
        $this->add_post( 9, 'publish' );
        $controller = new ArticleDraftController( new ArticleDrafts() );

        $show = $controller->show( $this->request( 7 ) );
        $this->assertSame( 200, $show->get_status() );
        $this->assertSame( '<p>Old</p>', $show->get_data()['content'] );

        $saved = $controller->save( $this->request( 7, array( 'content' => '<p>New</p>' ) ) );
        $this->assertSame( 200, $saved->get_status() );
        $this->assertSame( '<p>New</p>', $saved->get_data()['content'] );

        $refused = $controller->save( $this->request( 9, array( 'content' => '<p>New</p>' ) ) );
        $this->assertSame( 409, $refused->get_status() );
        $this->assertSame( 'not_a_draft', $refused->get_data()['code'] );
    }
}
