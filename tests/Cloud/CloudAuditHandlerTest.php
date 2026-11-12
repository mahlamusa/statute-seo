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
 * Covers the normalised cloud-audit payload reception handler.
 *
 * @covers \StatuteSeo\Cloud\Jobs\CloudAuditHandler
 */
class CloudAuditHandlerTest extends TestCase {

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
        $this->captured_options = array();

        Functions\when( 'current_time' )->alias(
            function ( $type, $gmt = false ) {
                return '2026-05-29 12:00:00';
            }
        );

        $self = $this;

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
     * Build a representative normalised payload.
     *
     * @return array<string, mixed>
     */
    private function sample_payload(): array {
        return array(
            'audited_at'   => '2026-05-29T11:55:00Z',
            'site_url'     => 'https://example.test',
            'summary'      => array(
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
     * The payload is stored in the site option with received_at appended,
     * and the action hook fires exactly once.
     *
     * @return void
     */
    public function test_persists_site_option_and_fires_hook_once(): void {
        $payload = $this->sample_payload();

        CloudAuditHandler::handle( $payload );

        $this->assertCount( 1, $this->captured_options );

        $this->assertSame( CloudAuditHandler::SITE_OPTION_KEY, $this->captured_options[0]['name'] );
        $stored = $this->captured_options[0]['value'];
        $this->assertIsArray( $stored );
        $this->assertSame( '2026-05-29 12:00:00', $stored['received_at'] );
        $this->assertSame( $payload['site_url'], $stored['site_url'] );
        $this->assertSame( $payload['summary'], $stored['summary'] );

        $this->assertSame( 1, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Forbidden provider-specific keys in the payload (top-level) cause the
     * handler to reject the payload entirely — nothing persisted, hook not
     * fired.
     *
     * @return void
     */
    public function test_forbidden_top_level_key_is_rejected(): void {
        $payload                  = $this->sample_payload();
        $payload['domain_rating'] = 60; // Forbidden: native provider key.

        CloudAuditHandler::handle( $payload );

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
        $payload                               = $this->sample_payload();
        $payload['summary']['authority_score'] = 55; // Forbidden, nested.

        CloudAuditHandler::handle( $payload );

        $this->assertCount( 0, $this->captured_options );
        $this->assertSame( 0, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Malformed but non-forbidden payloads (e.g. missing summary) are
     * persisted as-is — the handler is permissive on unknown extra keys
     * and on missing optional fields.
     *
     * @return void
     */
    public function test_malformed_but_safe_payload_is_persisted(): void {
        $payload = array( 'something_unexpected' => true );

        CloudAuditHandler::handle( $payload );

        $this->assertCount( 1, $this->captured_options );
        $this->assertSame( CloudAuditHandler::SITE_OPTION_KEY, $this->captured_options[0]['name'] );
        $this->assertSame( 1, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }
}
