<?php
/**
 * Tests for ContentBriefDraftCreator.
 *
 * @package StatuteSeo\Tests\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\ContentBrief;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\ContentBrief\ContentBriefDraftCreator;
use StatuteSeo\Services\ContentBrief\ContentBriefStore;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Services\KeywordResearch\StubsUserMeta;
use WP_Error;

/**
 * Covers turning a brief into a draft post.
 *
 * @covers \StatuteSeo\Services\ContentBrief\ContentBriefDraftCreator
 */
class ContentBriefDraftCreatorTest extends TestCase {

    use StubsUserMeta;

    /**
     * Post data passed to wp_insert_post().
     *
     * @var array<int, array<string, mixed>>
     */
    private array $inserted = array();

    /**
     * Post meta written with update_post_meta().
     *
     * @var array<int, array<string, mixed>>
     */
    private array $post_meta = array();

    /**
     * Set up Brain\Monkey and the WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_slash' )->returnArg();
        Functions\when( 'esc_html' )->alias(
            static function ( $text ) {
                return htmlspecialchars( (string) $text, ENT_QUOTES );
            }
        );
        Functions\when( 'wp_insert_post' )->alias(
            function ( $data ) {
                $this->inserted[] = $data;
                return 77;
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->post_meta[ $post_id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_edit_post_link' )->alias(
            static function ( $post_id ) {
                return 'https://site.test/wp-admin/post.php?post=' . $post_id . '&action=edit';
            }
        );
        $this->stub_user_meta();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Holds the draft lock.
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Holds the draft lock.
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Store a completed brief for user 5.
     *
     * @param int $draft_post_id Draft made before, or 0.
     *
     * @return void
     */
    private function completed_brief( int $draft_post_id = 0 ): void {
        ContentBriefStore::save(
            5,
            array(
                'status'        => 'completed',
                'keyword'       => 'trail shoes',
                'job_id'        => 'j1',
                'draft_post_id' => $draft_post_id,
                'brief'         => array(
                    'outline' => array(
                        array(
                            'level' => 2,
                            'text'  => 'Why grip & fit matter',
                        ),
                        array(
                            'level' => 3,
                            'text'  => 'Lugs',
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * The draft has the keyword as title and focus keyword and the outline as heading blocks.
     *
     * @return void
     */
    public function test_creates_a_draft_with_headings(): void {
        $this->completed_brief();

        $draft = ( new ContentBriefDraftCreator() )->create( 5 );

        $this->assertSame( 77, $draft['post_id'] );
        $this->assertStringContainsString( 'post=77', $draft['edit_url'] );
        $this->assertCount( 1, $this->inserted );
        $this->assertSame( 'draft', $this->inserted[0]['post_status'] );
        $this->assertSame( 'post', $this->inserted[0]['post_type'] );
        $this->assertSame( 5, $this->inserted[0]['post_author'] );
        $this->assertSame( 'trail shoes', $this->inserted[0]['post_title'] );
        $this->assertSame(
            "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Why grip &amp; fit matter</h2>\n<!-- /wp:heading -->\n\n"
            . "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Lugs</h3>\n<!-- /wp:heading -->",
            $this->inserted[0]['post_content']
        );
        $this->assertSame( array( 'trail shoes' ), $this->post_meta[77]['_statute_seo_focus_keywords'] );
        $this->assertSame( 77, ContentBriefStore::get( 5 )['draft_post_id'] );
    }

    /**
     * Markup in a stored heading is written as text, never as tags or block delimiters.
     *
     * @return void
     */
    public function test_heading_markup_is_escaped(): void {
        ContentBriefStore::save(
            5,
            array(
                'status'  => 'completed',
                'keyword' => 'trail shoes',
                'job_id'  => 'j1',
                'brief'   => array(
                    'outline' => array(
                        array(
                            'level' => 2,
                            'text'  => 'Grip</h2><!-- /wp:heading --><!-- wp:html --><script>alert(1)</script>',
                        ),
                    ),
                ),
            )
        );

        ( new ContentBriefDraftCreator() )->create( 5 );

        $content = $this->inserted[0]['post_content'];
        $this->assertStringNotContainsString( '<script', $content );
        $this->assertStringNotContainsString( '<!-- wp:html', $content );
        $this->assertSame( 1, substr_count( $content, '</h2>' ) );
        $this->assertStringContainsString( 'Grip&lt;/h2&gt;&lt;!-- /wp:heading --&gt;', $content );
    }

    /**
     * Asking again returns the draft made before instead of a second one.
     *
     * @return void
     */
    public function test_returns_the_existing_draft(): void {
        $this->completed_brief( 60 );
        Functions\when( 'get_post_status' )->justReturn( 'draft' );

        $draft = ( new ContentBriefDraftCreator() )->create( 5 );

        $this->assertSame( 60, $draft['post_id'] );
        $this->assertSame( array(), $this->inserted );
    }

    /**
     * A draft that was trashed is made again.
     *
     * @return void
     */
    public function test_trashed_draft_is_made_again(): void {
        $this->completed_brief( 60 );
        Functions\when( 'get_post_status' )->justReturn( 'trash' );

        $this->assertSame( 77, ( new ContentBriefDraftCreator() )->create( 5 )['post_id'] );
    }

    /**
     * Without a completed brief there is nothing to draft.
     *
     * @return void
     */
    public function test_needs_a_completed_brief(): void {
        $result = ( new ContentBriefDraftCreator() )->create( 5 );

        $this->assertSame( 'no_brief', $result->get_error_code() );
        $this->assertSame( array(), $this->inserted );
    }

    /**
     * While another request holds the user's draft lock, no second draft is
     * made; the lock is released once the draft exists.
     *
     * @return void
     */
    public function test_refuses_while_another_request_creates_the_draft(): void {
        $this->completed_brief();
        $GLOBALS['wpdb']->rows[ ContentBriefDraftCreator::LOCK_PREFIX . '5' ] = time() . '-other';

        $result = ( new ContentBriefDraftCreator() )->create( 5 );

        $this->assertSame( 'draft_in_progress', $result->get_error_code() );
        $this->assertSame( 409, $result->get_error_data()['status'] );
        $this->assertSame( array(), $this->inserted );

        unset( $GLOBALS['wpdb']->rows[ ContentBriefDraftCreator::LOCK_PREFIX . '5' ] );
        $this->assertSame( 77, ( new ContentBriefDraftCreator() )->create( 5 )['post_id'] );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows );
    }
}
