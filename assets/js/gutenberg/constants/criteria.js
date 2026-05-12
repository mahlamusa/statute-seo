/**
 * SEO Maestro - Default audit criteria.
 */
import { __ } from '@wordpress/i18n';

/**
 * Default SEO audit criteria by section.
 */
export const DEFAULT_CRITERIA = {
	basic_seo: [
		{
			id: 'focus_keyword_in_title',
			status: 'fail',
			message: __( 'Add Focus Keyword to the SEO title.', 'seo-maestro' ),
		},
		{
			id: 'focus_keyword_in_meta_description',
			status: 'fail',
			message: __( 'Add Focus Keyword to your SEO Meta Description.', 'seo-maestro' ),
		},
		{
			id: 'focus_keyword_in_url',
			status: 'fail',
			message: __( 'Use Focus Keyword in the URL.', 'seo-maestro' ),
		},
		{
			id: 'focus_keyword_beginning_content',
			status: 'fail',
			message: __( 'Use Focus Keyword at the beginning of your content.', 'seo-maestro' ),
		},
		{
			id: 'focus_keyword_in_content',
			status: 'fail',
			message: __( 'Use Focus Keyword in the content.', 'seo-maestro' ),
		},
		{
			id: 'content_min_600_words',
			status: 'fail',
			message: __( 'Content should be at least 600 words.', 'seo-maestro' ),
		},
	],
	additional: [
		{
			id: 'focus_keyword_in_subheadings',
			status: 'fail',
			message: __( 'Use Focus Keyword in subheading(s) like H2, H3, H4, etc..', 'seo-maestro' ),
		},
		{
			id: 'image_alt_focus_keyword',
			status: 'fail',
			message: __( 'Add an image with your Focus Keyword as alt text.', 'seo-maestro' ),
		},
		{
			id: 'keyword_density',
			status: 'fail',
			message: __( 'Keyword Density is 0. Aim for around 1% Keyword Density.', 'seo-maestro' ),
		},
		{
			id: 'url_length',
			status: 'fail',
			message: __( 'URL length will be checked when you run an audit.', 'seo-maestro' ),
		},
		{
			id: 'external_links',
			status: 'fail',
			message: __( 'Link out to external resources.', 'seo-maestro' ),
		},
		{
			id: 'dofollow_external_links',
			status: 'fail',
			message: __( 'Add DoFollow links pointing to external resources.', 'seo-maestro' ),
		},
		{
			id: 'internal_links',
			status: 'fail',
			message: __( 'Add internal links in your content.', 'seo-maestro' ),
		},
		{
			id: 'focus_keyword_set',
			status: 'fail',
			message: __( 'Set a Focus Keyword for this content.', 'seo-maestro' ),
		},
		{
			id: 'content_ai',
			status: 'info',
			message: __( 'Use Content AI to optimise.', 'seo-maestro' ),
		},
	],
	title_readability: [
		{
			id: 'focus_keyword_beginning_title',
			status: 'fail',
			message: __( 'Use the Focus Keyword near the beginning of SEO title.', 'seo-maestro' ),
		},
		{
			id: 'title_sentiment',
			status: 'fail',
			message: __( "Your title doesn't contain a positive or a negative sentiment word.", 'seo-maestro' ),
		},
		{
			id: 'title_power_word',
			status: 'fail',
			message: __( "Your title must contain 1 power word(s).", 'seo-maestro' ),
		},
		{
			id: 'title_contains_number',
			status: 'fail',
			message: __( "Your SEO title doesn't contain a number.", 'seo-maestro' ),
		},
	],
	content_readability: [
		{
			id: 'table_of_contents',
			status: 'fail',
			message: __( "You don't seem to be using a Table of Contents plugin.", 'seo-maestro' ),
		},
		{
			id: 'short_paragraphs',
			status: 'fail',
			message: __( 'Content should use short paragraphs.', 'seo-maestro' ),
		},
		{
			id: 'rich_media',
			status: 'fail',
			message: __( 'You are not using rich media like images or videos.', 'seo-maestro' ),
		},
	],
};

/**
 * Get criteria for a section, falling back to defaults if empty.
 *
 * @param {string} sectionKey - Section identifier (basic_seo, additional, etc.)
 * @param {Array}  criteria   - Criteria from API response
 * @return {Array} Criteria array with defaults if empty
 */
export function getCriteriaWithDefaults( sectionKey, criteria ) {
	if ( criteria && criteria.length > 0 ) {
		return criteria;
	}
	return DEFAULT_CRITERIA[ sectionKey ] || [];
}
