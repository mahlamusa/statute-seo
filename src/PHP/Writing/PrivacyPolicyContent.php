<?php
/**
 * Suggested privacy policy text for Content AI.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Adds suggested privacy policy text for Content AI to the WordPress Policy Guide.
 *
 * Registered on `admin_init`, the earliest point WordPress accepts the text.
 * Site owners find it under Settings > Privacy > Policy Guide and can copy it
 * into their own privacy policy.
 *
 * @since 1.0.0
 */
class PrivacyPolicyContent {

    /**
     * Add the suggested text to the Policy Guide.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register(): void {
        wp_add_privacy_policy_content( 'Statute SEO', $this->content() );
    }

    /**
     * The suggested text, with guidance for the site owner.
     *
     * Follows the WordPress convention: guidance paragraphs carry the
     * `privacy-policy-tutorial` class, so they are left out when the text is
     * copied.
     *
     * @since 1.0.0
     *
     * @return string HTML.
     */
    public function content(): string {
        $suggested = '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'statute-seo' ) . ' </strong>';

        $paragraphs = array(
            __( 'This text applies when your site uses Content AI, the Statute SEO writing features that run on Statute Cloud. Remove what you do not use.', 'statute-seo' ),
            __( 'When someone writes with Content AI on this site, the text and context the feature needs are sent to Statute Cloud, a service operated by Statute SEO: for example the selected text, the form fields of a writing tool, the post title and content, the keyword and outline of an article, recent chat messages, product details, or the posts chosen to learn a writing voice from. Statute Cloud passes them to an AI provider to write the result, and keeps no copy of the prompts or of the text written after the run, only billing and usage records such as word counts and credits. The input of a run that finishes in the background is kept until its result is delivered, at most 30 minutes, and generated images for about a day.', 'statute-seo' ),
            __( 'The AI providers used are Google Gemini and Anthropic Claude for text, and a Google image model for images.', 'statute-seo' ),
            __( 'When the article wizard researches a keyword, Statute Cloud asks DataForSEO for the search results and then visits the public pages that rank, identifying itself as StatuteBot. The page text is kept for 24 hours.', 'statute-seo' ),
            __( 'The history of Content AI runs, chat conversations and voice profiles are stored on this site, not on Statute Cloud. Users can ask for their history and chats to be exported or erased.', 'statute-seo' ),
            __( 'Statute Cloud does not receive WordPress user IDs. Each writing request carries a one-way hash of the user ID, keyed with a secret of this site, so usage can be counted per user without identifying who the user is.', 'statute-seo' ),
        );

        $html = '<p class="privacy-policy-tutorial">' . esc_html( array_shift( $paragraphs ) ) . '</p>';
        foreach ( $paragraphs as $index => $paragraph ) {
            $html .= '<p>' . ( 0 === $index ? $suggested : '' ) . esc_html( $paragraph ) . '</p>';
        }

        return $html;
    }
}
