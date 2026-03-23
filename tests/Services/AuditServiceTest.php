<?php
namespace SeoMaestro\Tests\Services;

use PHPUnit\Framework\TestCase;
use SeoMaestro\Services\AuditService;

/**
 * Tests for AuditService (per-section / per-criterion parity).
 * Requires WordPress when running full audit (set WP_TESTS_DIR).
 */
class AuditServiceTest extends TestCase {

    /** @var AuditService */
    private $service;

    protected function setUp(): void {
        parent::setUp();
        if ( ! getenv( 'WP_TESTS_DIR' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        $this->service = new AuditService();
    }

    public function test_run_quick_audit_returns_error_for_missing_post(): void {
        if ( ! function_exists( 'get_post' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        $result = $this->service->run_quick_audit( 999999 );
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'error', $result );
        $this->assertSame( 'Post not found', $result['error'] );
    }

    public function test_run_quick_audit_returns_structure_with_criteria_sections(): void {
        if ( ! function_exists( 'wp_insert_post' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        $post_id = wp_insert_post( array(
            'post_title'   => 'Test Post',
            'post_content' => str_repeat( 'word ', 400 ),
            'post_status'  => 'draft',
            'post_type'    => 'post',
        ) );
        $this->assertGreaterThan( 0, $post_id );

        $result = $this->service->run_quick_audit( $post_id );
        wp_delete_post( $post_id, true );

        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'score', $result );
        $this->assertArrayHasKey( 'criteria', $result );
        $this->assertArrayHasKey( 'date', $result );
        $this->assertArrayHasKey( 'findings', $result );
        $criteria = $result['criteria'];
        $this->assertArrayHasKey( 'basic_seo', $criteria );
        $this->assertArrayHasKey( 'additional', $criteria );
        $this->assertArrayHasKey( 'title_readability', $criteria );
        $this->assertArrayHasKey( 'content_readability', $criteria );
        $this->assertGreaterThanOrEqual( 0, $result['score'] );
        $this->assertLessThanOrEqual( 100, $result['score'] );
    }

    public function test_basic_seo_content_min_600_words_fails_for_short_content(): void {
        if ( ! function_exists( 'wp_insert_post' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        $post_id = wp_insert_post( array(
            'post_title'   => 'Short',
            'post_content' => 'Only a few words here.',
            'post_status'  => 'draft',
            'post_type'    => 'post',
        ) );
        $this->assertGreaterThan( 0, $post_id );

        $result = $this->service->run_quick_audit( $post_id );
        wp_delete_post( $post_id, true );

        $basic = $result['criteria']['basic_seo'] ?? array();
        $content_min = $this->find_criterion( $basic, 'content_min_600_words' );
        $this->assertNotNull( $content_min, 'content_min_600_words criterion should exist' );
        $this->assertSame( 'fail', $content_min['status'] );
    }

    public function test_additional_section_includes_content_ai_as_info(): void {
        if ( ! function_exists( 'wp_insert_post' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        $post_id = wp_insert_post( array(
            'post_title'   => 'Test',
            'post_content' => 'Content.',
            'post_status'  => 'draft',
            'post_type'    => 'post',
        ) );
        $this->assertGreaterThan( 0, $post_id );

        $result = $this->service->run_quick_audit( $post_id );
        wp_delete_post( $post_id, true );

        $additional = $result['criteria']['additional'] ?? array();
        $content_ai = $this->find_criterion( $additional, 'content_ai' );
        $this->assertNotNull( $content_ai, 'content_ai criterion should exist in additional' );
        $this->assertSame( 'info', $content_ai['status'] );
    }

    public function test_info_criteria_excluded_from_score(): void {
        if ( ! function_exists( 'wp_insert_post' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        $post_id = wp_insert_post( array(
            'post_title'   => 'Test',
            'post_content' => 'Content.',
            'post_status'  => 'draft',
            'post_type'    => 'post',
        ) );
        $this->assertGreaterThan( 0, $post_id );

        $result = $this->service->run_quick_audit( $post_id );
        wp_delete_post( $post_id, true );

        $all_criteria = array();
        foreach ( $result['criteria'] as $items ) {
            foreach ( $items as $c ) {
                $all_criteria[] = $c;
            }
        }
        $scored = array_filter( $all_criteria, function ( $c ) {
            return ( $c['status'] ?? '' ) !== 'info';
        } );
        $passed = count( array_filter( $scored, function ( $c ) {
            return ( $c['status'] ?? '' ) === 'pass';
        } ) );
        $expected_score = count( $scored ) > 0 ? (int) round( ( $passed / count( $scored ) ) * 100 ) : 0;
        $this->assertSame( $result['score'], $expected_score, 'Score should exclude info criteria' );
    }

    public function test_filter_sentiment_words_does_not_fatal(): void {
        if ( ! function_exists( 'wp_insert_post' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        add_filter( 'seo_maestro/audit/sentiment_words', function () {
            return array( 'custom' );
        } );
        $post_id = wp_insert_post( array(
            'post_title'   => 'Test',
            'post_content' => 'Content.',
            'post_status'  => 'draft',
            'post_type'    => 'post',
        ) );
        $this->assertGreaterThan( 0, $post_id );

        $result = $this->service->run_quick_audit( $post_id );
        remove_all_filters( 'seo_maestro/audit/sentiment_words' );
        wp_delete_post( $post_id, true );

        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'score', $result );
    }

    public function test_filter_power_words_does_not_fatal(): void {
        if ( ! function_exists( 'wp_insert_post' ) ) {
            $this->markTestSkipped( 'WordPress not loaded (set WP_TESTS_DIR).' );
        }
        add_filter( 'seo_maestro/audit/power_words', function () {
            return array( 'custom' );
        } );
        $post_id = wp_insert_post( array(
            'post_title'   => 'Test',
            'post_content' => 'Content.',
            'post_status'  => 'draft',
            'post_type'    => 'post',
        ) );
        $this->assertGreaterThan( 0, $post_id );

        $result = $this->service->run_quick_audit( $post_id );
        remove_all_filters( 'seo_maestro/audit/power_words' );
        wp_delete_post( $post_id, true );

        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'score', $result );
    }

    /**
     * @param array<int, array{id?: string, status?: string, message?: string}> $items
     * @return array{id: string, status: string, message: string}|null
     */
    private function find_criterion( array $items, string $id ): ?array {
        foreach ( $items as $c ) {
            if ( ( $c['id'] ?? '' ) === $id ) {
                return $c;
            }
        }
        return null;
    }
}
