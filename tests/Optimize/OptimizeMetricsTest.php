<?php
/**
 * Tests for OptimizeMetrics.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\OptimizeMetrics;

/**
 * Covers the AI-fixable metric registry and its scope groups.
 *
 * @covers \StatuteSeo\Optimize\OptimizeMetrics
 */
class OptimizeMetricsTest extends TestCase {

    /**
     * The registry holds exactly the AI-fixable IDs of the Connect contract.
     *
     * @return void
     */
    public function test_all_matches_contract_ai_fixable_list(): void {
        $expected = array(
            'focus_keyword_in_title',
            'focus_keyword_beginning_title',
            'seo_title_length',
            'title_contains_number',
            'title_power_word',
            'title_sentiment',
            'focus_keyword_in_meta_description',
            'meta_description_length',
            'focus_keyword_set',
            'focus_keyword_in_content',
            'focus_keyword_beginning_content',
            'keyword_density',
            'content_min_600_words',
            'focus_keyword_in_subheadings',
            'subheading_distribution',
            'short_paragraphs',
            'transition_words',
            'sentence_length',
            'sentence_start_variety',
            'passive_voice',
            'flesch_reading_ease',
            'single_h1',
            'heading_hierarchy',
            'internal_links',
            'image_alt_focus_keyword',
            'all_images_have_alt',
        );

        $actual = OptimizeMetrics::all();
        sort( $expected );
        sort( $actual );

        $this->assertSame( $expected, $actual );
    }

    /**
     * Checks handled by the plugin or left to a person are never AI-fixable.
     *
     * @return void
     */
    public function test_excludes_external_link_and_non_ai_metrics(): void {
        $never = array( 'external_links', 'dofollow_external_links', 'og_image_present', 'twitter_card_present', 'featured_image_set', 'focus_keyword_in_url' );
        foreach ( $never as $id ) {
            $this->assertNotContains( $id, OptimizeMetrics::all(), $id );
            $this->assertNull( OptimizeMetrics::group_of( $id ), $id );
        }
    }

    /**
     * Each ID belongs to exactly one group.
     *
     * @return void
     */
    public function test_ids_are_unique_across_groups(): void {
        $all = OptimizeMetrics::all();
        $this->assertSame( count( $all ), count( array_unique( $all ) ) );
        $this->assertSame( 'body', OptimizeMetrics::group_of( 'passive_voice' ) );
        $this->assertSame( 'image_alt', OptimizeMetrics::group_of( 'all_images_have_alt' ) );
    }

    /**
     * Group input is reduced to known, unique keys.
     *
     * @return void
     */
    public function test_sanitize_groups_drops_unknown_and_duplicates(): void {
        $this->assertSame(
            array( 'seo_title', 'body' ),
            OptimizeMetrics::sanitize_groups( array( 'seo_title', 'nope', 'body', 'seo_title', 3 ) )
        );
        $this->assertSame( array(), OptimizeMetrics::sanitize_groups( 'seo_title' ) );
    }

    /**
     * Group keys resolve to their IDs.
     *
     * @return void
     */
    public function test_ids_for_groups(): void {
        $this->assertSame(
            array( 'focus_keyword_in_meta_description', 'meta_description_length', 'focus_keyword_set' ),
            OptimizeMetrics::ids_for_groups( array( 'meta_description', 'focus_keywords' ) )
        );
    }
}
