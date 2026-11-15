<?php
/**
 * Tests for the bulk titles and descriptions review endpoints.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\BulkMeta\BulkMetaSuggestions;
use StatuteSeo\REST\BulkMetaController;
use StatuteSeo\Settings;
use WP_Post;
use WP_REST_Request;

/**
 * Covers the paged review list and the re-check on Accept.
 *
 * @covers \StatuteSeo\REST\BulkMetaController
 * @covers \StatuteSeo\BulkMeta\BulkMetaSuggestions
 * @covers \StatuteSeo\BulkMeta\SuggestionRecheck
 */
class BulkMetaControllerTest extends TestCase {

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Arguments of the last get_posts() call.
     *
     * @var array<string, mixed>
     */
    private array $query = array();

    /**
     * IDs of posts with suggestions, in list order.
     *
     * @var int[]
     */
    private array $pending = array();

    /**
     * A title suggestion that passes the length check and contains the focus keyword.
     *
     * @var string
     */
    private string $title = '';

    /**
     * Set up Brain Monkey and post, meta and query stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();

        $this->meta    = array();
        $this->query   = array();
        $this->pending = array();
        $this->title   = str_pad( 'Best garden tools', 55, '.' );

        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page' ), true );
            }
        );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'get_the_title' )->alias(
            static function ( $id ) {
                return 'Post ' . $id;
            }
        );
        Functions\when( 'get_edit_post_link' )->justReturn( '' );
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->justReturn( 1 );
        Functions\when( 'get_posts' )->alias(
            function ( $args ) {
                $this->query = $args;
                return array_slice( $this->pending, $args['offset'], $args['posts_per_page'] );
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                unset( $this->meta[ $id ][ $key ] );
                return true;
            }
        );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The review list is read one page at a time and says whether more follow.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_suggestions_are_paged(): void {
        $this->pending = range( 1, BulkMetaSuggestions::PAGE_SIZE + 5 );
        foreach ( $this->pending as $post_id ) {
            $this->store_title_suggestion( $post_id, '' );
        }
        $controller = new BulkMetaController();

        $first  = $controller->suggestions( $this->request( array( 'page' => 1 ) ) )->get_data();
        $second = $controller->suggestions( $this->request( array( 'page' => 2 ) ) )->get_data();

        $this->assertCount( BulkMetaSuggestions::PAGE_SIZE, $first['items'] );
        $this->assertTrue( $first['has_more'] );
        $this->assertSame( range( BulkMetaSuggestions::PAGE_SIZE + 1, BulkMetaSuggestions::PAGE_SIZE + 5 ), array_column( $second['items'], 'post_id' ) );
        $this->assertFalse( $second['has_more'] );
        $this->assertSame( 2, $second['page'] );
        $this->assertSame( BulkMetaSuggestions::PAGE_SIZE, $this->query['offset'] );
    }

    /**
     * A saved list of only unregistered post types falls back to the default
     * post types, as the optimization queue does, instead of offering none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_unregistered_post_types_fall_back_to_the_defaults(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return Settings::OPTION_KEY === $name
                    ? array( 'optimization' => array( 'post_types' => array( 'book' ) ) )
                    : $fallback;
            }
        );
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $name ) {
                return (object) array( 'labels' => (object) array( 'name' => ucfirst( $name ) . 's' ) );
            }
        );
        $controller = new BulkMetaController();

        $this->assertSame(
            array(
                array(
                    'name'  => 'post',
                    'label' => 'Posts',
                ),
                array(
                    'name'  => 'page',
                    'label' => 'Pages',
                ),
            ),
            $controller->post_types()->get_data()['items']
        );
        $this->assertSame( 400, $controller->preview( $this->request( array( 'post_type' => 'book' ) ) )->get_status() );
    }

    /**
     * Accept writes the chosen suggestion when the post is as it was.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_accept_writes_a_suggestion_that_still_fits(): void {
        $this->meta[3]['_statute_seo_focus_keywords'] = array( 'garden tools' );
        $this->store_title_suggestion( 3, '' );

        $response = ( new BulkMetaController() )->accept(
            $this->request(
                array(
                    'id'          => 3,
                    'title'       => 0,
                    'description' => -1,
                )
            )
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $this->title, $this->meta[3]['_statute_seo_title'] );
        $this->assertArrayNotHasKey( BulkMetaSuggestions::META_KEY, $this->meta[3] );
    }

    /**
     * A title edited after the suggestion arrived is never overwritten; the outdated suggestion is dropped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_accept_refuses_when_the_field_was_edited(): void {
        $this->store_title_suggestion( 3, '' );
        $this->meta[3]['_statute_seo_title'] = 'Written by hand meanwhile';

        $response = ( new BulkMetaController() )->accept(
            $this->request(
                array(
                    'id'          => 3,
                    'title'       => 0,
                    'description' => -1,
                )
            )
        );

        $this->assertSame( 409, $response->get_status() );
        $this->assertSame( 'suggestion_stale', $response->get_data()['code'] );
        $this->assertSame( 'Written by hand meanwhile', $this->meta[3]['_statute_seo_title'] );
        $this->assertArrayNotHasKey( BulkMetaSuggestions::META_KEY, $this->meta[3] );
    }

    /**
     * A suggestion without the focus keyword set since it arrived is refused;
     * the post's other field keeps its suggestions.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_accept_refuses_when_the_focus_keyword_changed(): void {
        $description = str_pad( 'A description', 140, '.' );
        $this->store_title_suggestion( 3, '' );
        $this->meta[3][ BulkMetaSuggestions::META_KEY ]['fields']['description'] = array(
            'current' => '',
            'options' => array( $description ),
        );
        $this->meta[3]['_statute_seo_focus_keywords']                            = array( 'lawn mowers' );

        $response = ( new BulkMetaController() )->accept(
            $this->request(
                array(
                    'id'          => 3,
                    'title'       => 0,
                    'description' => -1,
                )
            )
        );

        $this->assertSame( 409, $response->get_status() );
        $this->assertArrayNotHasKey( '_statute_seo_title', $this->meta[3] );
        $this->assertSame( array( 'description' ), array_keys( $this->meta[3][ BulkMetaSuggestions::META_KEY ]['fields'] ) );
    }

    /**
     * A preview by post type answers one batch with its offset and where the next batch starts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_preview_by_post_type_pages_through_the_posts(): void {
        $this->pending = range( 1, 120 );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return new WP_Post(
                    (object) array(
                        'ID'        => $id,
                        'post_type' => 'post',
                    )
                );
            }
        );

        $data = ( new BulkMetaController() )->preview(
            $this->request(
                array(
                    'post_type' => 'post',
                    'offset'    => 50,
                    'fields'    => array( 'title' ),
                    'mode'      => 'empty',
                )
            )
        )->get_data();

        $this->assertSame( 50, $this->query['offset'] );
        $this->assertSame( range( 51, 100 ), $data['post_ids'] );
        $this->assertTrue( $data['limited'] );
        $this->assertSame( 50, $data['offset'] );
        $this->assertSame( 100, $data['next_offset'] );
    }

    /**
     * Store a title suggestion for a post.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $current Title when the suggestion arrived.
     *
     * @return void
     */
    private function store_title_suggestion( int $post_id, string $current ): void {
        $this->meta[ $post_id ][ BulkMetaSuggestions::META_KEY ] = array(
            'created_at' => 1,
            'fields'     => array(
                'title' => array(
                    'current' => $current,
                    'options' => array( $this->title ),
                ),
            ),
        );
    }

    /**
     * A request with the given parameters.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Parameters.
     *
     * @return WP_REST_Request Request.
     */
    private function request( array $params ): WP_REST_Request {
        $request = new WP_REST_Request();
        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }
        return $request;
    }
}
