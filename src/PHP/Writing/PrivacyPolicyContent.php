<?php
/**
 * Suggested privacy policy text for Content AI and social images.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Adds suggested privacy policy text for Content AI and social images to the WordPress Policy Guide.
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
            __( 'This text applies when your site uses Content AI or social images, the Statute SEO features that run on Statute Cloud. Remove what you do not use.', 'statute-seo' ),
            __( 'When someone writes with Content AI on this site, the text and context the feature needs are sent to Statute Cloud, a service operated by Statute SEO: for example the selected text, the form fields of a writing tool, the post title and content, the keyword and outline of an article, recent chat messages, product details, or the posts chosen to learn a writing voice from. Statute Cloud passes them to an AI provider to write the result, and keeps no copy of the prompts or of the text written after the run, only billing and usage records such as the action, word counts and credits. When a run has to finish in the background, its input waits for at most 30 minutes, and the text written is kept only until this site has received it, or for at most about 7 hours if this site cannot be reached.', 'statute-seo' ),
            __( 'When someone makes AI images, the description, style, shape, house style notes, brand colours and post language are sent to Statute Cloud. Unless Use my words exactly is on, so is context from the post: the title, focus keyword, excerpt or start of the content and post type, a section heading and text in the article wizard, or the name, categories and short description of a product. Before any of it reaches an AI model, Statute Cloud replaces anything that looks like an email address, phone number or card number in the description, the post context and the house style notes. Statute Cloud has its text model write a short image description from them, and the image model draws only that. Statute Cloud keeps no copy of the description, the post context or the image description, and deletes the generated images 24 to 26 hours after they were made.', 'statute-seo' ),
            __( 'When a social image is made, the post title and ID, the template, the site name, the brand colours and the addresses of the logo and of the background image (the featured image or a saved AI background) are sent to Statute Cloud. Statute Cloud downloads the background and logo, draws the image, stores it and sends it back to this site. It keeps the request with the job for 30 days, and the image until it has not been requested for 30 days. When a published post that already uses a generated social image is saved with a new title, background, template, brand or site name, this site asks for a new image automatically, for free.', 'statute-seo' ),
            __( 'Content AI writes with Google Gemini at Standard quality and with Anthropic Claude at Premium quality, and a run is never passed on to another provider. For AI images, Google Gemini writes the image description and reads back the text of a title poster to check it, and a Google image model draws the images. Social images are drawn by Statute Cloud itself; only an AI background is made with the AI image providers.', 'statute-seo' ),
            __( 'When the article wizard or a content brief researches a keyword, Statute Cloud sends the keyword, country and language to DataForSEO and uses only the search results it returns (titles, addresses and snippets) and the questions people ask. No ranking page is visited or read. The search results are kept for 24 hours so the same research does not fetch them again, and are deleted at the next daily clean-up after that.', 'statute-seo' ),
            __( 'The history of Content AI runs, chat conversations and voice profiles are stored on this site, not on Statute Cloud. For AI images, the history keeps the description and the image description that was used, and each image added to the Media Library keeps the image description. Users can ask for their history and chats to be exported or erased.', 'statute-seo' ),
            __( 'Statute Cloud does not receive WordPress user IDs. Each writing request carries a one-way hash of the user ID, keyed with a secret of this site, so usage can be counted per user without identifying who the user is.', 'statute-seo' ),
        );

        $html = '<p class="privacy-policy-tutorial">' . esc_html( array_shift( $paragraphs ) ) . '</p>';
        foreach ( $paragraphs as $index => $paragraph ) {
            $html .= '<p>' . ( 0 === $index ? $suggested : '' ) . esc_html( $paragraph ) . '</p>';
        }

        return $html;
    }
}
