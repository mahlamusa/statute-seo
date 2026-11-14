<?php
/**
 * Tests for the chat conversations: repository, REST routes, exporter and eraser.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use StatuteSeo\REST\ChatController;
use StatuteSeo\Writing\ChatExchangeRequest;
use StatuteSeo\Writing\ChatPrivacyEraser;
use StatuteSeo\Writing\ChatPrivacyExporter;
use StatuteSeo\Writing\ConversationRepository;
use StatuteSeo\Writing\HistoryPruner;
use StatuteSeo\Writing\HistoryRepository;
use WP_REST_Request;

/**
 * Covers saving and reading conversations per user and post, permissions, validation, and personal data export and erase.
 *
 * @covers \StatuteSeo\REST\ChatController
 * @covers \StatuteSeo\Writing\ChatExchangeRequest
 * @covers \StatuteSeo\Writing\ConversationRepository
 * @covers \StatuteSeo\Writing\HistoryPruner
 * @covers \StatuteSeo\Writing\ChatPrivacyExporter
 * @covers \StatuteSeo\Writing\ChatPrivacyEraser
 */
class ChatTest extends WritingTestCase {

    /**
     * In-memory chat tables.
     *
     * @var FakeChatDb
     */
    private FakeChatDb $db;

    /**
     * Current user ID.
     *
     * @var int
     */
    private int $user_id = 3;

    /**
     * Posts the current user may edit.
     *
     * @var int[]
     */
    private array $editable = array( 12, 13 );

    /**
     * Owner of each history run, by run ID.
     *
     * @var array<int, int>
     */
    private array $run_owners = array(
        7 => 3,
        8 => 3,
        9 => 4,
    );

    /**
     * Set up the fakes.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->db        = new FakeChatDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        $this->caps      = array( 'statute_seo_optimizer' );
        Functions\when( 'wp_check_invalid_utf8' )->returnArg();
        Functions\when( 'wp_specialchars_decode' )->alias(
            static function ( $text ) {
                return htmlspecialchars_decode( (string) $text, ENT_QUOTES );
            }
        );
        Functions\when( 'wp_kses_post' )->alias(
            static function ( $value ) {
                // Like kses: drop scripts and encode a bare ampersand.
                return (string) preg_replace( '/&(?![a-z]+;)/', '&amp;', (string) preg_replace( '#<script\b.*?</script>#is', '', (string) $value ) );
            }
        );
        Functions\when( 'get_current_user_id' )->alias(
            function (): int {
                return $this->user_id;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap, $post_id = null ): bool {
                if ( 'edit_post' === $cap ) {
                    return in_array( (int) $post_id, $this->editable, true );
                }

                return in_array( $cap, $this->caps, true );
            }
        );
    }

    /**
     * The controller under test.
     *
     * @return ChatController Controller.
     */
    private function controller(): ChatController {
        $history = $this->createStub( HistoryRepository::class );
        $history->method( 'find' )->willReturnCallback(
            function ( int $id ): ?array {
                return isset( $this->run_owners[ $id ] ) ? array(
                    'id'      => $id,
                    'user_id' => $this->run_owners[ $id ],
                ) : null;
            }
        );

        return new ChatController( new ConversationRepository(), new ChatExchangeRequest(), $history );
    }

    /**
     * A request with a JSON body and parameters.
     *
     * @param array<string, mixed> $body Body.
     *
     * @return WP_REST_Request Request.
     */
    private function request( array $body ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_json_params( $body );
        foreach ( $body as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return $request;
    }

    /**
     * Save an exchange through the route.
     *
     * @param array<string, mixed> $body Body.
     *
     * @return \WP_REST_Response Response.
     */
    private function save( array $body ) {
        return $this->controller()->save_exchange(
            $this->request(
                $body + array(
                    'conversation_id' => 0,
                    'post_id'         => 12,
                    'message'         => 'Write an SEO title',
                    'reply'           => 'Trail Running Shoes: A Buyer Guide',
                    'run_id'          => 7,
                )
            )
        );
    }

    /**
     * Content Optimizers and administrators may chat; others may not.
     *
     * @return void
     */
    public function test_permissions(): void {
        $this->assertTrue( $this->controller()->check_permission() );

        $this->caps = array( 'manage_options' );
        $this->assertTrue( $this->controller()->check_permission() );

        $this->caps = array();
        $this->assertFalse( $this->controller()->check_permission() );
    }

    /**
     * The first exchange starts a conversation titled after the message, and later ones are added to it in order.
     *
     * @return void
     */
    public function test_save_starts_and_continues_a_conversation(): void {
        $response = $this->save( array() );

        $this->assertSame( 201, $response->get_status() );
        $conversation = $response->get_data()['conversation'];
        $this->assertSame( 12, $conversation['post_id'] );
        $this->assertSame( 'Write an SEO title', $conversation['title'] );

        $this->db->conversations[1]['updated_at'] = '2000-01-01 00:00:00';
        $this->save(
            array(
                'conversation_id' => $conversation['id'],
                'message'         => 'Shorter please',
                'reply'           => 'Trail Shoes Guide',
                'run_id'          => 8,
            )
        );

        $this->assertCount( 1, $this->db->conversations );
        $this->assertNotSame( '2000-01-01 00:00:00', $this->db->conversations[1]['updated_at'] );

        $response = $this->controller()->get_conversation( $this->request( array( 'id' => $conversation['id'] ) ) );
        $this->assertSame( 200, $response->get_status() );
        $messages = $response->get_data()['messages'];
        $this->assertSame( array( 'user', 'assistant', 'user', 'assistant' ), array_column( $messages, 'role' ) );
        $this->assertSame( array( 'Write an SEO title', 'Trail Running Shoes: A Buyer Guide', 'Shorter please', 'Trail Shoes Guide' ), array_column( $messages, 'content' ) );
        $this->assertSame( array( 0, 7, 0, 8 ), array_column( $messages, 'run_id' ) );
    }

    /**
     * The reply is filtered like post content but kept as readable text, the message is kept as typed, and the title is short plain text.
     *
     * @return void
     */
    public function test_save_sanitizes_the_exchange(): void {
        $this->save(
            array(
                'message' => 'Why is my <h2> weak? ' . str_repeat( 'word ', 50 ),
                'reply'   => '<p>Tips & tricks</p><script>alert(1)</script>',
            )
        );

        $this->assertSame( '<p>Tips & tricks</p>', $this->db->messages[2]['content'] );
        $this->assertStringStartsWith( 'Why is my <h2> weak?', $this->db->messages[1]['content'] );
        $this->assertStringStartsWith( 'Why is my weak?', $this->db->conversations[1]['title'] );
        $this->assertLessThanOrEqual( ChatExchangeRequest::TITLE_MAX, mb_strlen( $this->db->conversations[1]['title'] ) );
    }

    /**
     * A conversation stays about the post it started on.
     *
     * @return void
     */
    public function test_save_refuses_another_post_for_a_conversation(): void {
        $id = $this->save( array() )->get_data()['conversation']['id'];

        $this->assertSame(
            400,
            $this->save(
                array(
                    'conversation_id' => $id,
                    'post_id'         => 13,
                )
            )->get_status()
        );
        $this->assertCount( 2, $this->db->messages );
    }

    /**
     * An exchange without a message or a reply, or without a post, is refused.
     *
     * @return void
     */
    public function test_save_refuses_an_incomplete_exchange(): void {
        $this->assertSame( 400, $this->save( array( 'reply' => '' ) )->get_status() );
        $this->assertSame( 400, $this->save( array( 'message' => '   ' ) )->get_status() );
        $this->assertSame( 400, $this->save( array( 'post_id' => 0 ) )->get_status() );
        $this->assertSame( array(), $this->db->conversations );
    }

    /**
     * A reply can only link to a history run of the current user: another user's run or a missing one is refused.
     *
     * @return void
     */
    public function test_save_refuses_a_run_of_another_user(): void {
        $this->assertSame( 400, $this->save( array( 'run_id' => 9 ) )->get_status() );
        $this->assertSame( 400, $this->save( array( 'run_id' => 404 ) )->get_status() );
        $this->assertSame( array(), $this->db->conversations );

        $this->assertSame( 201, $this->save( array( 'run_id' => 0 ) )->get_status() );
        $this->assertSame( 201, $this->save( array( 'run_id' => 7 ) )->get_status() );
    }

    /**
     * A user cannot start a chat about a post they may not edit.
     *
     * @return void
     */
    public function test_save_needs_the_right_to_edit_the_post(): void {
        $this->assertSame( 403, $this->save( array( 'post_id' => 99 ) )->get_status() );
        $this->assertSame( array(), $this->db->conversations );
    }

    /**
     * Another user's conversation is not found, for reading or for adding to.
     *
     * @return void
     */
    public function test_conversations_are_private_to_their_user(): void {
        $id = $this->save( array() )->get_data()['conversation']['id'];

        $this->user_id = 4;
        $this->assertSame( 404, $this->controller()->get_conversation( $this->request( array( 'id' => $id ) ) )->get_status() );
        $this->assertSame( 404, $this->save( array( 'conversation_id' => $id ) )->get_status() );
        $this->assertSame( array(), $this->controller()->list_conversations( $this->request( array( 'post_id' => 12 ) ) )->get_data()['conversations'] );
        $this->assertCount( 2, $this->db->messages );
    }

    /**
     * A conversation about a post the user can no longer edit is refused.
     *
     * @return void
     */
    public function test_reading_needs_the_right_to_edit_the_post(): void {
        $id = $this->save( array() )->get_data()['conversation']['id'];

        $this->editable = array();
        $this->assertSame( 403, $this->controller()->get_conversation( $this->request( array( 'id' => $id ) ) )->get_status() );
        $this->assertSame( 403, $this->controller()->list_conversations( $this->request( array( 'post_id' => 12 ) ) )->get_status() );
    }

    /**
     * The list holds the user's conversations about the post, the most recent first.
     *
     * @return void
     */
    public function test_list_for_a_post(): void {
        $this->save( array( 'message' => 'First chat' ) );
        $this->save(
            array(
                'message' => 'Other post',
                'post_id' => 13,
            )
        );
        $this->save( array( 'message' => 'Second chat' ) );
        $this->db->conversations[1]['updated_at'] = '2000-01-01 00:00:00';

        $list = $this->controller()->list_conversations( $this->request( array( 'post_id' => 12 ) ) )->get_data()['conversations'];

        $this->assertSame( array( 'Second chat', 'First chat' ), array_column( $list, 'title' ) );
    }

    /**
     * A failed write answers 500 and saves no messages.
     *
     * @return void
     */
    public function test_save_failure(): void {
        $this->db->fail_insert = true;

        $this->assertSame( 500, $this->save( array() )->get_status() );
        $this->assertSame( array(), $this->db->messages );
    }

    /**
     * The exporter adds each conversation with its transcript; the eraser deletes conversations and their messages.
     *
     * @return void
     */
    public function test_export_and_erase(): void {
        $id = $this->save( array() )->get_data()['conversation']['id'];
        $this->save( array( 'message' => 'Another' ) );
        $this->user_id = 5;
        $this->save(
            array(
                'message' => 'Not mine',
                'run_id'  => 0,
            )
        );

        Functions\when( 'get_user_by' )->alias(
            static function ( $field, $email ) {
                return 'a@example.com' === $email ? (object) array( 'ID' => 3 ) : false;
            }
        );

        $exporter = new ChatPrivacyExporter( new ConversationRepository() );
        $this->assertArrayHasKey( 'statute-seo-ai-chats', $exporter->register( array() ) );
        $export = $exporter->export( 'a@example.com', 1 );
        $this->assertTrue( $export['done'] );
        $this->assertCount( 2, $export['data'] );
        $this->assertSame( 'statute-seo-ai-chat-' . $id, $export['data'][0]['item_id'] );
        $transcript = array_column( $export['data'][0]['data'], 'value', 'name' )['Messages'];
        $this->assertStringContainsString( 'You: Write an SEO title', $transcript );
        $this->assertStringContainsString( 'AI: Trail Running Shoes: A Buyer Guide', $transcript );
        $this->assertSame(
            array(
                'data' => array(),
                'done' => true,
            ),
            $exporter->export( 'nobody@example.com', 1 )
        );

        $eraser = new ChatPrivacyEraser( new ConversationRepository() );
        $this->assertArrayHasKey( 'statute-seo-ai-chats', $eraser->register( array() ) );
        $result = $eraser->erase( 'a@example.com' );
        $this->assertTrue( $result['items_removed'] );
        $this->assertTrue( $result['done'] );
        $this->assertSame( array( 'Not mine' ), array_column( $this->db->conversations, 'title' ) );
        $this->assertSame( array( 'Not mine', 'Trail Running Shoes: A Buyer Guide' ), array_values( array_column( $this->db->messages, 'content' ) ) );
        $this->assertFalse( $eraser->erase( 'a@example.com' )['items_removed'] );
    }

    /**
     * Pruning deletes the chat messages and conversations older than the retention setting.
     *
     * A conversation counts from its last message, so a chat still in use
     * keeps its recent messages and loses only the old ones.
     *
     * @return void
     */
    public function test_pruning_removes_chats_older_than_the_setting(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return 'statute_seo_settings' === $name ? array( 'content_ai' => array( 'history_retention' => '30' ) ) : $fallback;
            }
        );
        $old    = gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS );
        $recent = gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS );

        $this->db->conversations = array(
            1 => array(
                'id'         => 1,
                'user_id'    => 1,
                'post_id'    => 7,
                'title'      => 'Stale',
                'created_at' => $old,
                'updated_at' => $old,
            ),
            2 => array(
                'id'         => 2,
                'user_id'    => 1,
                'post_id'    => 7,
                'title'      => 'In use',
                'created_at' => $old,
                'updated_at' => $recent,
            ),
        );
        $this->db->messages      = array(
            1 => array(
                'id'              => 1,
                'conversation_id' => 1,
                'role'            => 'user',
                'content'         => 'a',
                'run_id'          => 0,
                'created_at'      => $old,
            ),
            2 => array(
                'id'              => 2,
                'conversation_id' => 1,
                'role'            => 'assistant',
                'content'         => 'b',
                'run_id'          => 0,
                'created_at'      => $old,
            ),
            3 => array(
                'id'              => 3,
                'conversation_id' => 2,
                'role'            => 'user',
                'content'         => 'c',
                'run_id'          => 0,
                'created_at'      => $old,
            ),
            4 => array(
                'id'              => 4,
                'conversation_id' => 2,
                'role'            => 'assistant',
                'content'         => 'd',
                'run_id'          => 0,
                'created_at'      => $old,
            ),
            5 => array(
                'id'              => 5,
                'conversation_id' => 2,
                'role'            => 'user',
                'content'         => 'e',
                'run_id'          => 0,
                'created_at'      => $recent,
            ),
            6 => array(
                'id'              => 6,
                'conversation_id' => 2,
                'role'            => 'assistant',
                'content'         => 'f',
                'run_id'          => 0,
                'created_at'      => $recent,
            ),
        );

        $deleted = ( new HistoryPruner( $this->createStub( HistoryRepository::class ), new ConversationRepository() ) )->prune();

        $this->assertSame( 5, $deleted );
        $this->assertSame( array( 2 ), array_keys( $this->db->conversations ) );
        $this->assertSame( array( 5, 6 ), array_keys( $this->db->messages ) );
    }
}
