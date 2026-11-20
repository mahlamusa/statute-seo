<?php
/**
 * Tests for BulkMetaHandler.
 *
 * @package StatuteSeo\Tests\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\BulkMeta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\BulkMeta\BulkMetaApplier;
use StatuteSeo\BulkMeta\BulkMetaSuggestions;
use StatuteSeo\Cloud\Jobs\BulkMetaHandler;
use StatuteSeo\Tests\Support\MetaSlashing;
use WP_Post;

/**
 * Covers applying or storing one post's bulk title and description result.
 *
 * @covers \StatuteSeo\Cloud\Jobs\BulkMetaHandler
 * @covers \StatuteSeo\BulkMeta\BulkMetaSuggestions
 * @covers \StatuteSeo\BulkMeta\BulkMetaApplier
 */
class BulkMetaHandlerTest extends TestCase {

    use MetaSlashing;

    /**
     * Post meta of post 5, keyed by meta key.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Stored content_ai settings.
     *
     * @var array<string, mixed>
     */
    private array $content_ai = array();

    /**
     * Async actions queued.
     *
     * @var array<int, string>
     */
    private array $queued = array();

    /**
     * Set up Brain Monkey and post meta, settings and scheduler stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();

        $this->meta       = array();
        $this->content_ai = array();
        $this->queued     = array();
        $this->stub_wp_slash();

        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        Functions\when( 'sanitize_textarea_field' )->alias( 'trim' );
        Functions\when( 'get_post' )->justReturn( new WP_Post( (object) array( 'ID' => 5 ) ) );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $key ] = self::meta_unslash( $value );
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                unset( $this->meta[ $key ] );
                return true;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return 'statute_seo_settings' === $name ? array( 'content_ai' => $this->content_ai ) : $fallback;
            }
        );
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            function ( $hook ) {
                $this->queued[] = $hook;
                return 1;
            }
        );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A result with one passing title and one passing description.
     *
     * @return array<string, mixed> Webhook result.
     */
    private function webhook_result(): array {
        return array(
            'titles'       => array( 'Too short', str_pad( 'Good title', 55, '.' ) ),
            'descriptions' => array( str_pad( 'Good description', 140, '.' ) ),
            'confidence'   => 0.9,
        );
    }

    /**
     * With the setting never saved, auto-apply is on: empty fields are filled, nothing waits for review.
     *
     * @return void
     */
    public function test_auto_apply_is_on_by_default(): void {
        $this->assertTrue( BulkMetaHandler::handle( 5, $this->webhook_result(), array( 'fields' => array( 'title', 'description' ) ) ) );

        $this->assertSame( str_pad( 'Good title', 55, '.' ), $this->meta['_statute_seo_title'] );
        $this->assertSame( str_pad( 'Good description', 140, '.' ), $this->meta['_statute_seo_meta_description'] );
        $this->assertArrayNotHasKey( BulkMetaSuggestions::META_KEY, $this->meta );
        $this->assertSame( array( 'statute_seo_run_audit_post' ), $this->queued );
    }

    /**
     * With auto-apply turned off the suggestions wait for review and nothing is written.
     *
     * @return void
     */
    public function test_stores_suggestions_for_review_when_auto_apply_is_off(): void {
        $this->content_ai = array( BulkMetaHandler::AUTO_APPLY_SETTING => false );

        $this->assertTrue( BulkMetaHandler::handle( 5, $this->webhook_result(), array( 'fields' => array( 'title', 'description' ) ) ) );

        $this->assertArrayNotHasKey( '_statute_seo_title', $this->meta );
        $this->assertSame( array(), $this->queued );
        $stored = $this->meta[ BulkMetaSuggestions::META_KEY ]['fields'];
        $this->assertSame( array( str_pad( 'Good title', 55, '.' ) ), $stored['title']['options'] );
        $this->assertSame( '', $stored['title']['current'] );
        $this->assertCount( 1, $stored['description']['options'] );
    }

    /**
     * With auto-apply an empty field is filled, the old stored audit is
     * cleared and the post is re-audited.
     *
     * @return void
     */
    public function test_auto_apply_fills_empty_fields(): void {
        $this->content_ai                      = array( BulkMetaHandler::AUTO_APPLY_SETTING => true );
        $this->meta['_statute_seo_audit_data'] = '{"criteria":[]}';

        $this->assertTrue( BulkMetaHandler::handle( 5, $this->webhook_result(), array( 'fields' => array( 'title' ) ) ) );

        $this->assertSame( str_pad( 'Good title', 55, '.' ), $this->meta['_statute_seo_title'] );
        $this->assertSame( array( 'statute_seo_run_audit_post' ), $this->queued );
        $this->assertArrayNotHasKey( BulkMetaSuggestions::META_KEY, $this->meta );
        $this->assertArrayNotHasKey( '_statute_seo_audit_data', $this->meta, 'The audit from before the new values is not kept.' );
    }

    /**
     * With auto-apply a field that already has a value is never overwritten.
     *
     * @return void
     */
    public function test_auto_apply_never_overwrites_a_set_value(): void {
        $this->content_ai                            = array( BulkMetaHandler::AUTO_APPLY_SETTING => true );
        $this->meta['_statute_seo_meta_description'] = 'Written by hand.';

        $this->assertTrue( BulkMetaHandler::handle( 5, $this->webhook_result(), array( 'fields' => array( 'description' ) ) ) );

        $this->assertSame( 'Written by hand.', $this->meta['_statute_seo_meta_description'] );
        $this->assertSame( 'Written by hand.', $this->meta[ BulkMetaSuggestions::META_KEY ]['fields']['description']['current'] );
    }

    /**
     * A result with no suggestion that passes the checks fails the post.
     *
     * @return void
     */
    public function test_fails_when_no_suggestion_passes(): void {
        $this->assertFalse(
            BulkMetaHandler::handle(
                5,
                array(
                    'titles'       => array( 'Short' ),
                    'descriptions' => array(),
                ),
                array( 'fields' => array( 'title', 'description' ) )
            )
        );
        $this->assertSame( array(), $this->meta );
    }

    /**
     * An applied title keeps its quotes, backslashes and non-ASCII characters.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_apply_keeps_backslashes_quotes_and_unicode(): void {
        $title = 'Say "hi" in C:\\Temp é';

        ( new BulkMetaApplier() )->apply( 5, array( 'title' => $title ) );

        $this->assertSame( $title, $this->meta['_statute_seo_title'] );
    }

    /**
     * Stored suggestions keep their backslashes, quotes and accents, also after one field is forgotten.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_suggestions_keep_backslashes_quotes_and_unicode(): void {
        $title       = array(
            'current' => 'Old C:\\Temp',
            'options' => array( 'Say "hi" in C:\\Temp é' ),
        );
        $suggestions = new BulkMetaSuggestions();

        $suggestions->save(
            5,
            array(
                'title'       => $title,
                'description' => array(
                    'current' => '',
                    'options' => array( 'A \\"quoted\\" café' ),
                ),
            )
        );
        $this->assertSame( $title, $suggestions->get( 5 )['fields']['title'] );

        $suggestions->forget_fields( 5, array( 'description' ) );
        $this->assertSame( array( 'title' => $title ), $suggestions->get( 5 )['fields'] );
    }
}
