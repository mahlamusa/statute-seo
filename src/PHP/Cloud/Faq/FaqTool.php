<?php
/**
 * FAQ generator AI tool definition.
 *
 * @package StatuteSeo\Cloud\Faq
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Faq;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the FAQ generator among the AI tools.
 *
 * Hooked to the `statute_seo_ai_tools` filter, so only users who may edit
 * posts get the card. The FAQ generator works on one post from the AI tab of
 * the SEO drawer; the JavaScript registration adds the Posts list link. The
 * cost is read from the cloud `pricing.actions` map under `faq`.
 *
 * @since 1.0.0
 */
final class FaqTool {

    /**
     * Tool ID, shared with the JavaScript registration.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'faq';

    /**
     * Add the tool to the AI tools list.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Tools registered so far.
     *
     * @return array<int, mixed> Tools including this one.
     */
    public static function register( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'FAQ generator', 'statute-seo' ),
            'description' => __( 'Generate questions and answers from a post, review them and insert them as a FAQ block with FAQPage schema. Open a post and use the AI tab of the SEO panel.', 'statute-seo' ),
            'action'      => 'faq',
            'icon'        => 'bolt',
            'capability'  => 'edit_posts',
        );
        return $tools;
    }
}
