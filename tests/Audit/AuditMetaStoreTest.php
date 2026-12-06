<?php
/**
 * Tests for AuditMetaStore.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Audit\AuditMetaStore;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * Covers how a post's audit result is stored in post meta.
 *
 * @covers \StatuteSeo\Audit\AuditMetaStore
 */
class AuditMetaStoreTest extends TestCase {

    use MetaSlashing;

    /**
     * Stored meta keyed by meta key, as WordPress would keep it.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and meta stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();
        $this->stub_wp_slash();

        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'current_time' )->justReturn( '2026-11-12 10:00:00' );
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
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The stored audit JSON decodes back to the same audit, quotes, backslashes and accents included, plus the time it was stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_audit_json_round_trips(): void {
        $audit = array(
            'score'    => 72,
            'criteria' => array(
                'basic' => array(
                    array(
                        'id'      => 'title',
                        'message' => 'Title "Café" uses C:\\Temp',
                    ),
                ),
            ),
        );

        $before = microtime( true );
        AuditMetaStore::save( 7, $audit );
        $stored = json_decode( $this->meta['_statute_seo_audit_data'], true );

        $this->assertGreaterThanOrEqual( $before, $stored['stored_at'] );
        $this->assertLessThanOrEqual( microtime( true ), $stored['stored_at'] );
        unset( $stored['stored_at'] );
        $this->assertSame( $audit, $stored );
        $this->assertSame( '2026-11-12 10:00:00', $this->meta['_statute_seo_last_audit'] );
        $this->assertSame( 72, $this->meta['_statute_seo_score'] );
    }

    /**
     * An audit without a score leaves the stored score alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_audit_without_score_leaves_score_alone(): void {
        AuditMetaStore::save( 7, array( 'criteria' => array() ) );

        $this->assertArrayNotHasKey( '_statute_seo_score', $this->meta );
    }
}
