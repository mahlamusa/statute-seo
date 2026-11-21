<?php
/**
 * Tests for BulkMetaSuggestions::has_pending().
 *
 * @package StatuteSeo\Tests\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\BulkMeta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\BulkMeta\BulkMetaSuggestions;

/**
 * Whether the current user has suggestions waiting on a post they may edit.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\BulkMeta\BulkMetaSuggestions
 */
class BulkMetaSuggestionsPendingTest extends TestCase {

    /**
     * Arguments of each get_posts() call.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    private array $queries = array();

    /**
     * Posts with suggestions, keyed by post ID, with their type and author.
     *
     * @since 1.0.0
     *
     * @var array<int, array{type: string, author: int}>
     */
    private array $posts = array();

    /**
     * Capabilities the current user has.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private array $caps = array();

    /**
     * Posts the current user may edit.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private array $editable = array();

    /**
     * Set up Brain Monkey with post type, capability and query stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\when( 'sanitize_key' )->returnArg();

        $this->queries  = array();
        $this->posts    = array();
        $this->caps     = array();
        $this->editable = array();

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page' ), true );
            }
        );
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $type ) {
                return (object) array(
                    'cap' => (object) array(
                        'edit_posts'        => 'edit_' . $type . 's',
                        'edit_others_posts' => 'edit_others_' . $type . 's',
                    ),
                );
            }
        );
        Functions\when( 'get_current_user_id' )->justReturn( 7 );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap, $post_id = 0 ) {
                if ( 'edit_post' === $cap ) {
                    return in_array( $post_id, $this->editable, true );
                }
                return in_array( $cap, $this->caps, true );
            }
        );
        Functions\when( 'get_posts' )->alias(
            function ( $args ) {
                $this->queries[] = $args;
                $ids             = array();
                foreach ( $this->posts as $id => $post ) {
                    if ( in_array( $post['type'], (array) $args['post_type'], true )
                        && ( ! isset( $args['author'] ) || $args['author'] === $post['author'] ) ) {
                        $ids[] = $id;
                    }
                }
                return array_slice( $ids, 0, $args['posts_per_page'] );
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
     * An editor of others' posts sees suggestions on anyone's post, in one query reading only IDs with the key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_editor_has_pending_on_any_post(): void {
        $this->caps     = array( 'edit_posts', 'edit_others_posts', 'edit_pages', 'edit_others_pages' );
        $this->posts    = array(
            5 => array(
                'type'   => 'page',
                'author' => 2,
            ),
        );
        $this->editable = array( 5 );

        $this->assertTrue( ( new BulkMetaSuggestions() )->has_pending() );
        $this->assertCount( 1, $this->queries );
        $this->assertSame( array( 'post', 'page' ), $this->queries[0]['post_type'] );
        $this->assertSame( BulkMetaSuggestions::META_KEY, $this->queries[0]['meta_key'] );
        $this->assertSame( 'ids', $this->queries[0]['fields'] );
        $this->assertArrayNotHasKey( 'author', $this->queries[0] );
    }

    /**
     * A user who may edit only their own posts reads only their own posts, so others' suggestions never show.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_author_reads_only_their_own_posts(): void {
        $this->caps     = array( 'edit_posts' );
        $this->posts    = array(
            5 => array(
                'type'   => 'post',
                'author' => 2,
            ),
        );
        $this->editable = array( 5 );

        $this->assertFalse( ( new BulkMetaSuggestions() )->has_pending() );
        $this->assertSame( 7, $this->queries[0]['author'] );
        $this->assertSame( array( 'post' ), $this->queries[0]['post_type'] );

        $this->posts[9] = array(
            'type'   => 'post',
            'author' => 7,
        );
        $this->editable = array( 9 );
        $this->assertTrue( ( new BulkMetaSuggestions() )->has_pending() );
    }

    /**
     * Each found post is checked with edit_post, as the review list does.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_posts_the_user_may_not_edit_do_not_count(): void {
        $this->caps     = array( 'edit_posts', 'edit_others_posts' );
        $this->posts    = array(
            5 => array(
                'type'   => 'post',
                'author' => 2,
            ),
        );
        $this->editable = array();

        $this->assertFalse( ( new BulkMetaSuggestions() )->has_pending() );
    }

    /**
     * Mixed rights: one query for the types with others' posts, one for the types with only the user's own.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_groups_types_by_edit_rights(): void {
        $this->caps     = array( 'edit_posts', 'edit_others_posts', 'edit_pages' );
        $this->posts    = array(
            4 => array(
                'type'   => 'page',
                'author' => 7,
            ),
        );
        $this->editable = array( 4 );

        $this->assertTrue( ( new BulkMetaSuggestions() )->has_pending() );
        $this->assertCount( 2, $this->queries );
        $this->assertSame( array( 'post' ), $this->queries[0]['post_type'] );
        $this->assertSame( array( 'page' ), $this->queries[1]['post_type'] );
        $this->assertSame( 7, $this->queries[1]['author'] );
    }

    /**
     * A user who may edit no tracked type runs no query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_query_without_edit_rights(): void {
        $this->posts = array(
            5 => array(
                'type'   => 'post',
                'author' => 7,
            ),
        );

        $this->assertFalse( ( new BulkMetaSuggestions() )->has_pending() );
        $this->assertSame( array(), $this->queries );
    }
}
