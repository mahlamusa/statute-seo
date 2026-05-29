<?php
/**
 * Tests for CloudAuditHandler.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\CloudAuditHandler;

/**
 * Covers the normalised cloud-audit payload reception handler introduced
 * by spec 053.
 *
 * @covers \StatuteSeo\Cloud\Jobs\CloudAuditHandler
 */
class CloudAuditHandlerTest extends TestCase {

    /**
     * Captured post-meta writes during a test.
     *
     * @var array<int, array{post_id:int, key:string, value:mixed}>
     */
    private array $captured_meta = array();

    /**
     * Captured option writes during a test.
     *
     * @var array<int, array{name:string, value:mixed}>
     */
    private array $captured_options = array();

    /**
     * Set up Brain\Monkey and reset captured state.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->captured_meta    = array();
        $this->captured_options = array();

        Functions\when( 'current_time' )->alias(
            function ( $type, $gmt = false ) {
                return '2026-05-29 12:00:00';
            }
        );

        $self = $this;

        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) use ( $self ) {
                $self->captured_meta[] = array(
                    'post_id' => $post_id,
                    'key'     => $key,
                    'value'   => $value,
                );
                return true;
            }
        );

        Functions\when( 'update_option' )->alias(
            function ( $name, $value, $autoload = null ) use ( $self ) {
                $self->captured_options[] = array(
                    'name'  => $name,
                    'value' => $value,
                );
                return true;
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Build a representative normalised payload matching C13 §4.7.
     *
     * @return array<string, mixed>
     */
    private function sample_payload(): array {
        return array(
            'audited_at' => '2026-05-29T11:55:00Z',
            'site_url'   => 'https://example.test',
            'summary'    => array(
                'authority'                 => 42,
                'backlinks'                 => 1024,
                'referring_domains'         => 128,
                'organic_traffic_estimate'  => 5000,
                'organic_keywords_estimate' => 300,
            ),
            'top_pages'    => array(
                array(
                    'url'               => 'https://example.test/post-a',
                    'estimated_traffic' => 1500,
                    'top_keyword'       => 'seo audit',
                ),
            ),
            'top_keywords' => array(
                array(
                    'keyword'           => 'seo audit',
                    'position'          => 3,
                    'estimated_traffic' => 1500,
                    'url'               => 'https://example.test/post-a',
                ),
            ),
        );
    }

    /**
     * Per-post audits with an existing post persist to the documented post
     * meta key, appending received_at, and fire the action hook exactly
     * once.
     *
     * @return void
     */
    public function test_persists_per_post_meta_and_fires_hook_once(): void {
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                return (object) array( 'ID' => $post_id );
            }
        );

        $payload = $this->sample_payload();

        CloudAuditHandler::handle( 42, $payload );

        $this->assertCount( 1, $this->captured_meta );
        $this->assertSame( 42, $this->captured_meta[0]['post_id'] );
        $this->assertSame( CloudAuditHandler::POST_META_KEY, $this->captured_meta[0]['key'] );

        $stored = $this->captured_meta[0]['value'];
        $this->assertIsArray( $stored );
        $this->assertArrayHasKey( 'received_at', $stored );
        $this->assertSame( '2026-05-29 12:00:00', $stored['received_at'] );
        $this->assertSame( $payload['audited_at'], $stored['audited_at'] );
        $this->assertSame( $payload['summary'], $stored['summary'] );

        $this->assertCount( 0, $this->captured_options );

        $this->assertSame( 1, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Site-level audits (post_id === 0) persist to the documented site
     * option and fire the action hook exactly once.
     *
     * @return void
     */
    public function test_persists_site_option_when_post_id_is_zero(): void {
        $payload = $this->sample_payload();

        CloudAuditHandler::handle( 0, $payload );

        $this->assertCount( 0, $this->captured_meta );
        $this->assertCount( 1, $this->captured_options );

        $this->assertSame( CloudAuditHandler::SITE_OPTION_KEY, $this->captured_options[0]['name'] );
        $stored = $this->captured_options[0]['value'];
        $this->assertIsArray( $stored );
        $this->assertArrayHasKey( 'received_at', $stored );
        $this->assertSame( $payload['site_url'], $stored['site_url'] );

        $this->assertSame( 1, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Missing post (post_id > 0 but get_post() returns null) drops the
     * payload silently, persists nothing, and does NOT fire the hook.
     *
     * @return void
     */
    public function test_missing_post_drops_silently(): void {
        Functions\when( 'get_post' )->justReturn( null );

        CloudAuditHandler::handle( 999, $this->sample_payload() );

        $this->assertCount( 0, $this->captured_meta );
        $this->assertCount( 0, $this->captured_options );
        $this->assertSame( 0, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Forbidden provider-specific keys in the payload (top-level) cause the
     * handler to reject the payload entirely — nothing persisted, hook not
     * fired.
     *
     * @return void
     */
    public function test_forbidden_top_level_key_is_rejected(): void {
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                return (object) array( 'ID' => $post_id );
            }
        );

        $payload                    = $this->sample_payload();
        $payload['domain_rating']   = 60; // Forbidden: native provider key.

        CloudAuditHandler::handle( 42, $payload );

        $this->assertCount( 0, $this->captured_meta );
        $this->assertCount( 0, $this->captured_options );
        $this->assertSame( 0, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Forbidden provider-specific keys nested inside a sub-array are also
     * detected by the recursive scan and reject the payload.
     *
     * @return void
     */
    public function test_forbidden_nested_key_is_rejected(): void {
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                return (object) array( 'ID' => $post_id );
            }
        );

        $payload                                = $this->sample_payload();
        $payload['summary']['authority_score']  = 55; // Forbidden, nested.

        CloudAuditHandler::handle( 42, $payload );

        $this->assertCount( 0, $this->captured_meta );
        $this->assertCount( 0, $this->captured_options );
        $this->assertSame( 0, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Malformed but non-forbidden payloads (e.g. missing summary) are
     * persisted as-is — the handler is permissive on unknown extra keys
     * and on missing optional fields per spec §8.
     *
     * @return void
     */
    public function test_malformed_but_safe_payload_is_persisted(): void {
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                return (object) array( 'ID' => $post_id );
            }
        );

        $payload = array( 'something_unexpected' => true );

        CloudAuditHandler::handle( 7, $payload );

        $this->assertCount( 1, $this->captured_meta );
        $this->assertSame( 7, $this->captured_meta[0]['post_id'] );
        $this->assertSame( CloudAuditHandler::POST_META_KEY, $this->captured_meta[0]['key'] );
        $this->assertSame( 1, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }
}
