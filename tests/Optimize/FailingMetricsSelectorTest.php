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
                'media'       => array(
                    array(
                        'id'     => 'image_alt_focus_keyword',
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
            array( 'focus_keyword_in_title', 'meta_description_length', 'internal_links', 'short_paragraphs', 'transition_words', 'image_alt_focus_keyword' ),
            ( new FailingMetricsSelector() )->select( $this->audit(), 'en', true )
        );
    }

    /**
     * Word-list metrics are sent for a language the plugin has word lists for.
     *
     * @return void
     */
    public function test_word_list_metrics_sent_for_listed_language(): void {
        $this->assertContains( 'transition_words', ( new FailingMetricsSelector() )->select( $this->audit(), 'de', true ) );
    }

    /**
     * Word-list metrics are left out for a language without word lists.
     *
     * @return void
     */
    public function test_word_list_metrics_need_a_listed_language(): void {
        $this->assertSame(
            array( 'focus_keyword_in_title', 'meta_description_length', 'internal_links', 'short_paragraphs', 'image_alt_focus_keyword' ),
            ( new FailingMetricsSelector() )->select( $this->audit(), 'nl', true )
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
            ( new FailingMetricsSelector() )->select( $this->audit(), 'en', true, array( 'seo_title', 'meta_description' ) )
        );
        $this->assertSame( array(), ( new FailingMetricsSelector() )->select( $this->audit(), 'en', true, array() ) );
    }

    /**
     * Image alt checks are skipped when the content has no image to edit.
     *
     * @return void
     */
    public function test_image_alt_needs_an_image(): void {
        $selector = new FailingMetricsSelector();
        $this->assertNotContains( 'image_alt_focus_keyword', $selector->select( $this->audit(), 'en', false ) );
        $this->assertSame( 0, $selector->count_by_group( $this->audit(), 'en', false )['image_alt'] );
        $this->assertSame( 1, $selector->count_by_group( $this->audit(), 'en', false )['seo_title'] );
    }

    /**
     * Image detection in post content.
     *
     * @return void
     */
    public function test_content_has_images(): void {
        $this->assertTrue( FailingMetricsSelector::content_has_images( '<p>Hi</p><IMG src="a.jpg">' ) );
        $this->assertFalse( FailingMetricsSelector::content_has_images( '<p>No pictures here.</p>' ) );
    }

    /**
     * Malformed audit data yields nothing.
     *
     * @return void
     */
    public function test_malformed_audit_yields_empty(): void {
        $selector = new FailingMetricsSelector();
        $this->assertSame( array(), $selector->select( array( 'error' => 'Post not found' ), 'en', true ) );
        $this->assertSame( array(), $selector->select( array( 'criteria' => array( 'basic' => 'x' ) ), 'en', true ) );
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
                'image_alt'        => 1,
            ),
            ( new FailingMetricsSelector() )->count_by_group( $this->audit(), 'en', true )
        );
        $this->assertSame( 1, ( new FailingMetricsSelector() )->count_by_group( $this->audit(), 'nl', true )['body'] );
    }
}
