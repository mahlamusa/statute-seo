<?php
/**
 * Tests for FailingMetricsSelector.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\FailingMetricsSelector;

/**
 * Covers metric selection from a local audit result.
 *
 * @covers \StatuteSeo\Optimize\FailingMetricsSelector
 */
class FailingMetricsSelectorTest extends TestCase {

    /**
     * Build an audit result in AuditEngine's section-grouped shape.
     *
     * @return array<string, mixed> Audit result.
     */
    private function audit(): array {
        return array(
            'score'    => 40,
            'criteria' => array(
                'basic'       => array(
                    array(
                        'id'     => 'focus_keyword_in_title',
                        'status' => 'fail',
                    ),
                    array(
                        'id'     => 'meta_description_length',
                        'status' => 'warning',
                    ),
                    array(
                        'id'     => 'seo_title_length',
                        'status' => 'pass',
                    ),
                    array(
                        'id'     => 'focus_keyword_in_url',
                        'status' => 'fail',
                    ),
                ),
                'additional'  => array(
                    array(
                        'id'     => 'external_links',
                        'status' => 'fail',
                    ),
                    array(
                        'id'     => 'internal_links',
                        'status' => 'fail',
                    ),
                ),
                'readability' => array(
                    array(
                        'id'     => 'passive_voice',
                        'status' => 'info',
                    ),
                    array(
                        'id'     => 'short_paragraphs',
                        'status' => 'warning',
                    ),
                    array(
                        'id'     => 'transition_words',
                        'status' => 'fail',
                    ),
                ),
                'technical'   => array(
                    array(
                        'id'     => 'og_image_present',
                        'status' => 'fail',
                    ),
                ),
            ),
        );
    }

    /**
     * Only failing or warning AI-fixable criteria are selected.
     *
     * @return void
     */
    public function test_selects_fail_and_warning_ai_fixable_only(): void {
        $this->assertSame(
            array( 'focus_keyword_in_title', 'meta_description_length', 'internal_links', 'short_paragraphs', 'transition_words' ),
            ( new FailingMetricsSelector() )->select( $this->audit(), 'en' )
        );
    }

    /**
     * Word-list metrics are only sent for English sites.
     *
     * @return void
     */
    public function test_word_list_metrics_need_english(): void {
        $this->assertSame(
            array( 'focus_keyword_in_title', 'meta_description_length', 'internal_links', 'short_paragraphs' ),
            ( new FailingMetricsSelector() )->select( $this->audit(), 'de' )
        );
    }

    /**
     * Scope groups limit the selection.
     *
     * @return void
     */
    public function test_groups_limit_selection(): void {
        $this->assertSame(
            array( 'focus_keyword_in_title', 'meta_description_length' ),
            ( new FailingMetricsSelector() )->select( $this->audit(), 'en', array( 'seo_title', 'meta_description' ) )
        );
        $this->assertSame( array(), ( new FailingMetricsSelector() )->select( $this->audit(), 'en', array() ) );
    }

    /**
     * Malformed audit data yields nothing.
     *
     * @return void
     */
    public function test_malformed_audit_yields_empty(): void {
        $selector = new FailingMetricsSelector();
        $this->assertSame( array(), $selector->select( array( 'error' => 'Post not found' ), 'en' ) );
        $this->assertSame( array(), $selector->select( array( 'criteria' => array( 'basic' => 'x' ) ), 'en' ) );
    }

    /**
     * Failing checks are counted per scope group.
     *
     * @return void
     */
    public function test_count_by_group(): void {
        $this->assertSame(
            array(
                'seo_title'        => 1,
                'meta_description' => 1,
                'focus_keywords'   => 0,
                'body'             => 2,
                'internal_links'   => 1,
                'image_alt'        => 0,
            ),
            ( new FailingMetricsSelector() )->count_by_group( $this->audit(), 'en' )
        );
        $this->assertSame( 1, ( new FailingMetricsSelector() )->count_by_group( $this->audit(), 'fr' )['body'] );
    }
}
