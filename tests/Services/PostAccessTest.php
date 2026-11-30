<?php
/**
 * Tests for PostAccess.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\PostAccess;
use StatuteSeo\Tests\Support\PostAccessFixture;

/**
 * Covers who may read and who may edit the SEO data of a post.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\PostAccess
 */
class PostAccessTest extends TestCase {

    use PostAccessFixture;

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
     * Tear down Brain\Monkey.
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
     * Published posts of public types need read_post; every other post needs edit_post; a missing ID is refused.
     *
     * @since 1.0.0
     *
     * @dataProvider read_cases
     *
     * @param string $role     Current user's role.
     * @param string $post     Post name from the fixture.
     * @param bool   $readable Expected result.
     *
     * @return void
     */
    public function test_can_read( string $role, string $post, bool $readable ): void {
        $this->act_as( $role );

        $this->assertSame( $readable, PostAccess::can_read( self::$post_ids[ $post ] ) );
    }

    /**
     * Read cases.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function read_cases(): array {
        return array(
            'author, own draft'                => array( 'author', 'own draft', true ),
            'author, other draft'              => array( 'author', 'other draft', false ),
            'author, other private'            => array( 'author', 'other private', false ),
            'author, other pending'            => array( 'author', 'other pending', false ),
            'author, other scheduled'          => array( 'author', 'other scheduled', false ),
            'author, other password protected' => array( 'author', 'other password', false ),
            'author, other published'          => array( 'author', 'other published', true ),
            'author, nonexistent'              => array( 'author', 'nonexistent', false ),
            'author, other reusable block'     => array( 'author', 'other block', false ),
            'editor, other reusable block'     => array( 'editor', 'other block', true ),
            'editor, other draft'              => array( 'editor', 'other draft', true ),
            'editor, other private'            => array( 'editor', 'other private', true ),
            'editor, other password protected' => array( 'editor', 'other password', true ),
            'editor, nonexistent'              => array( 'editor', 'nonexistent', false ),
            'anonymous, other published'       => array( 'anonymous', 'other published', false ),
            'anonymous, other draft'           => array( 'anonymous', 'other draft', false ),
        );
    }

    /**
     * Editing needs edit_post on an existing post.
     *
     * @since 1.0.0
     *
     * @dataProvider edit_cases
     *
     * @param string $role     Current user's role.
     * @param string $post     Post name from the fixture.
     * @param bool   $editable Expected result.
     *
     * @return void
     */
    public function test_can_edit( string $role, string $post, bool $editable ): void {
        $this->act_as( $role );

        $this->assertSame( $editable, PostAccess::can_edit( self::$post_ids[ $post ] ) );
    }

    /**
     * Edit cases.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function edit_cases(): array {
        return array(
            'author, own draft'          => array( 'author', 'own draft', true ),
            'author, own published'      => array( 'author', 'own published', true ),
            'author, other published'    => array( 'author', 'other published', false ),
            'author, other draft'        => array( 'author', 'other draft', false ),
            'author, other private'      => array( 'author', 'other private', false ),
            'author, nonexistent'        => array( 'author', 'nonexistent', false ),
            'editor, other published'    => array( 'editor', 'other published', true ),
            'editor, other private'      => array( 'editor', 'other private', true ),
            'editor, nonexistent'        => array( 'editor', 'nonexistent', false ),
            'anonymous, other published' => array( 'anonymous', 'other published', false ),
        );
    }

    /**
     * Post ID 0 is refused without asking WordPress, so the global post is never checked instead.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_zero_id_is_refused(): void {
        Functions\expect( 'get_post' )->never();
        Functions\expect( 'current_user_can' )->never();

        $this->assertFalse( PostAccess::can_read( 0 ) );
        $this->assertFalse( PostAccess::can_edit( 0 ) );
    }

    /**
     * The hidden posts lookup finds other users' password protected posts
     * for an author, and asks nothing for an editor.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_hidden_password_post_ids(): void {
        $this->act_as( 'author' );
        $this->assertSame( array( 16 ), PostAccess::hidden_password_post_ids( array( 'post' ) ) );

        $this->act_as( 'editor' );
        Functions\expect( 'get_posts' )->never();
        $this->assertSame( array(), PostAccess::hidden_password_post_ids( array( 'post' ) ) );
    }

    /**
     * The unpublished posts lookup finds other users' drafts, pending,
     * scheduled and private posts for an author, and asks nothing for an
     * editor or for published posts only.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_hidden_unpublished_post_ids(): void {
        $this->act_as( 'author' );
        $asked = array();
        Functions\when( 'get_posts' )->alias(
            static function ( array $args ) use ( &$asked ): array {
                $asked = $args;
                return array( 11, 12, 14, 15 );
            }
        );

        $this->assertSame( array( 11, 12, 14, 15 ), PostAccess::hidden_unpublished_post_ids( array( 'post' ), array( 'publish', 'draft', 'pending', 'private', 'future' ) ) );
        $this->assertSame( array( 'draft', 'pending', 'private', 'future' ), $asked['post_status'] );
        $this->assertSame( array( 2 ), $asked['author__not_in'] );

        Functions\expect( 'get_posts' )->never();
        $this->assertSame( array(), PostAccess::hidden_unpublished_post_ids( array( 'post' ), array( 'publish' ) ) );
        $this->act_as( 'editor' );
        Functions\expect( 'get_posts' )->never();
        $this->assertSame( array(), PostAccess::hidden_unpublished_post_ids( array( 'post' ), array( 'draft' ) ) );
    }
}
