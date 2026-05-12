/**
 * SEO Maestro - Dropdown options for Gutenberg components.
 */
import { __ } from '@wordpress/i18n';

// AI Model options
export const MODEL_OPTIONS = [
	{ label: 'GPT-4o', value: 'gpt-4o' },
	{ label: 'GPT-4o Mini', value: 'gpt-4o-mini' },
	{ label: 'GPT-4 Turbo', value: 'gpt-4-turbo' },
	{ label: 'GPT-3.5 Turbo', value: 'gpt-3.5-turbo' },
];

// Writing tone options
export const TONE_OPTIONS = [
	{ label: __( 'Professional', 'seo-maestro' ), value: 'professional' },
	{ label: __( 'Casual', 'seo-maestro' ), value: 'casual' },
	{ label: __( 'Friendly', 'seo-maestro' ), value: 'friendly' },
	{ label: __( 'Formal', 'seo-maestro' ), value: 'formal' },
	{ label: __( 'Persuasive', 'seo-maestro' ), value: 'persuasive' },
	{ label: __( 'Informative', 'seo-maestro' ), value: 'informative' },
	{ label: __( 'Humorous', 'seo-maestro' ), value: 'humorous' },
	{ label: __( 'Academic', 'seo-maestro' ), value: 'academic' },
];

// Content type options
export const CONTENT_TYPE_OPTIONS = [
	{ label: __( 'Blog Post', 'seo-maestro' ), value: 'blog_post' },
	{ label: __( 'Product Description', 'seo-maestro' ), value: 'product_description' },
	{ label: __( 'Landing Page', 'seo-maestro' ), value: 'landing_page' },
	{ label: __( 'Email', 'seo-maestro' ), value: 'email' },
	{ label: __( 'Social Post', 'seo-maestro' ), value: 'social_post' },
	{ label: __( 'Technical Documentation', 'seo-maestro' ), value: 'technical_documentation' },
	{ label: __( 'How-To Guide', 'seo-maestro' ), value: 'how_to_guide' },
	{ label: __( 'Listicle', 'seo-maestro' ), value: 'listicle' },
	{ label: __( 'Review', 'seo-maestro' ), value: 'review' },
];

// Language options
export const LANGUAGE_OPTIONS = [
	{ label: __( 'English', 'seo-maestro' ), value: 'en' },
	{ label: __( 'Spanish', 'seo-maestro' ), value: 'es' },
	{ label: __( 'French', 'seo-maestro' ), value: 'fr' },
	{ label: __( 'German', 'seo-maestro' ), value: 'de' },
	{ label: __( 'Italian', 'seo-maestro' ), value: 'it' },
	{ label: __( 'Portuguese', 'seo-maestro' ), value: 'pt' },
	{ label: __( 'Dutch', 'seo-maestro' ), value: 'nl' },
	{ label: __( 'Russian', 'seo-maestro' ), value: 'ru' },
	{ label: __( 'Japanese', 'seo-maestro' ), value: 'ja' },
	{ label: __( 'Chinese', 'seo-maestro' ), value: 'zh' },
	{ label: __( 'Korean', 'seo-maestro' ), value: 'ko' },
	{ label: __( 'Arabic', 'seo-maestro' ), value: 'ar' },
	{ label: __( 'Hindi', 'seo-maestro' ), value: 'hi' },
];

// Schema type options
export const SCHEMA_TYPE_OPTIONS = [
	{ label: __( 'None', 'seo-maestro' ), value: '' },
	{ label: 'Article', value: 'Article' },
	{ label: 'NewsArticle', value: 'NewsArticle' },
	{ label: 'BlogPosting', value: 'BlogPosting' },
	{ label: 'Product', value: 'Product' },
	{ label: 'FAQPage', value: 'FAQPage' },
	{ label: 'HowTo', value: 'HowTo' },
	{ label: 'Recipe', value: 'Recipe' },
	{ label: 'Event', value: 'Event' },
	{ label: 'LocalBusiness', value: 'LocalBusiness' },
	{ label: 'Person', value: 'Person' },
	{ label: 'Organization', value: 'Organization' },
	{ label: 'WebPage', value: 'WebPage' },
];

// REST API base path
export const REST_BASE = 'seo-maestro/v1';

/**
 * Get default language from WordPress locale.
 */
export function getDefaultLanguage() {
	const locale = ( window.seoMaestroContentWriter?.locale ) || 'en_US';
	const lang = locale.split( '_' )[ 0 ] || 'en';
	const found = LANGUAGE_OPTIONS.some( ( opt ) => opt.value === lang );
	return found ? lang : 'en';
}

/**
 * Get default AI model from config.
 */
export function getDefaultModel() {
	return window.seoMaestroContentWriter?.defaultModel || 'gpt-4o';
}

/**
 * Get temperature label based on value.
 */
export function getTemperatureLabel( value ) {
	if ( value <= 0.3 ) return __( 'Precise', 'seo-maestro' );
	if ( value <= 0.7 ) return __( 'Balanced', 'seo-maestro' );
	if ( value <= 1.3 ) return __( 'Creative', 'seo-maestro' );
	return __( 'Very Creative', 'seo-maestro' );
}
