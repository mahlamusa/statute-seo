<?php
/**
 * Tests for AuditJobHandler.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0 Added to cover how the cloud audit result is stored.
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\AuditJobHandler;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * Covers merging the cloud audit into the stored audit JSON.
 *
 * @since 1.0.0 Added to cover how the cloud audit result is stored.
 *
 * @covers \StatuteSeo\Cloud\Jobs\AuditJobHandler
 */
class AuditJobHandlerTest extends TestCase {

    use MetaSlashing;

    /**
     * Stored meta keyed by meta key, as WordPress would keep it.
     *
     * @since 1.0.0 Added to cover how the cloud audit result is stored.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and meta stubs.
     *
     * @since 1.0.0 Added to cover how the cloud audit result is stored.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();
        $this->stub_wp_slash();

        Functions\when( 'get_post' )->justReturn( (object) array( 'ID' => 7 ) );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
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
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0 Added to cover how the cloud audit result is stored.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The cloud criteria are merged into the stored audit JSON, which keeps the on-site criteria and decodes intact.
     *
     * @since 1.0.0 Added to cover how the cloud audit result is stored.
     *
     * @return void
     */
    public function test_merges_into_stored_json_and_keeps_backslashes(): void {
        $on_site                               = array(
            'id'      => 'links_internal',
            'status'  => 'pass',
            'message' => 'Links to "C:\\Docs" page',
        );
        $this->meta['_statute_seo_audit_data'] = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- wp_json_encode is not loaded in unit tests.
            array(
                'score'      => 40,
                'criteria'   => array( 'links' => array( $on_site ) ),
                'audited_at' => 100,
            )
        );

        AuditJobHandler::handle(
            7,
            array(
                'technical_audit' => array(
                    'seo_checklist' => array(
                        'title_contains_number' => array(
                            'pass' => true,
                            'note' => 'Title "Café" has a number',
                        ),
                    ),
                    'seo_score'     => array( 'score_percent' => 81 ),
                ),
            )
        );

        $stored = json_decode( $this->meta['_statute_seo_audit_data'], true );
        $this->assertIsArray( $stored );
        $this->assertSame( 81, $stored['score'] );
        $this->assertSame( 100, $stored['audited_at'] );
        $this->assertSame( array( $on_site ), $stored['criteria']['links'] );
        $this->assertSame( 'Title "Café" has a number', $stored['criteria']['title_readability'][0]['message'] );
        $this->assertSame( 81, $this->meta['_statute_seo_score'] );
    }
}
