<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * BbPress SEO integration.
 *
 * @since 1.0.0
 */
class BbPress {

    /**
     * Get the title template for a forum or topic.
     *
     * Reads the forum and topic title formats from the bbPress settings so
     * the document title follows them. The post type decides the format, so
     * the SEO audit resolves the same title as the forum or topic page.
     * Returns an empty string for any other post, when the module is off or
     * when bbPress is not active.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string Title template with variables, or an empty string.
     */
    public static function get_title_template( WP_Post $post ): string {
        if ( ! function_exists( 'bbp_get_forum_post_type' ) || ! ModuleRegistry::is_enabled( 'bbpress' ) ) {
            return '';
        }

        if ( bbp_get_forum_post_type() === $post->post_type ) {
            $template = Settings::get( 'bbpress', 'forum_title', '' );
        } elseif ( bbp_get_topic_post_type() === $post->post_type ) {
            $template = Settings::get( 'bbpress', 'topic_title', '' );
        } else {
            return '';
        }

        return is_string( $template ) ? $template : '';
    }

    /**
     * Register hooks.
     *
     * The forum page titles hook the WordPress document title parts, which
     * apply only when no SEO title template covers the page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'document_title_parts', array( $this, 'filter_title_parts' ) );
        add_filter( 'statute_seo_robots_directives', array( $this, 'filter_robots_directives' ) );
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_qa_page_schema' ) );
    }

    /**
     * Filter title parts for bbPress pages.
     *
     * @since 1.0.0
     *
     * @param array $parts Title parts.
     *
     * @return array Title parts, with the forum, topic, user or tag title on bbPress pages.
     */
    public function filter_title_parts( array $parts ): array {
        if ( ! $this->is_bbpress() ) {
            return $parts;
        }

        if ( bbp_is_forum_archive() ) {
            $parts['title'] = __( 'Forums', 'statute-seo' );
        } elseif ( bbp_is_single_forum() ) {
            $parts['title'] = bbp_get_forum_title();
        } elseif ( bbp_is_single_topic() ) {
            $parts['title'] = bbp_get_topic_title();
            $parts['forum'] = bbp_get_forum_title( bbp_get_topic_forum_id() );
        } elseif ( bbp_is_single_user() ) {
            $parts['title'] = bbp_get_user_display_name( bbp_get_user_id() );
        } elseif ( bbp_is_topic_tag() ) {
            $parts['title'] = sprintf(
                /* translators: %s: bbPress topic tag name. */
                __( 'Topic Tag: %s', 'statute-seo' ),
                bbp_get_topic_tag_name()
            );
        }

        return $parts;
    }

    /**
     * Filter robots directives for bbPress pages.
     *
     * @param array $directives Robots directives.
     * @return array
     */
    public function filter_robots_directives( array $directives ): array {
        if ( ! $this->is_bbpress() ) {
            return $directives;
        }

        $noindex_forums = Settings::get( 'bbpress', 'noindex_forums', array() );

        if ( bbp_is_single_forum() && in_array( (string) bbp_get_forum_id(), $noindex_forums, true ) ) {
            $directives['index'] = 'noindex';
        } elseif ( bbp_is_single_user() ) {
            $directives['index'] = 'noindex';
        } elseif ( bbp_is_topic_tag() ) {
            $directives['index'] = 'noindex';
        }

        return $directives;
    }

    /**
     * Add QAPage schema for bbPress topics.
     *
     * A password protected topic gets none: the question and answers are
     * the topic and reply text, which sit behind the password.
     *
     * @since 1.0.0
     *
     * @param array $graph Schema graph items.
     *
     * @return array Graph with the QAPage added.
     */
    public function add_qa_page_schema( array $graph ): array {
        if ( ! $this->is_bbpress() || ! bbp_is_single_topic() ) {
            return $graph;
        }

        if ( ! Settings::get( 'bbpress', 'enable_schema', true ) ) {
            return $graph;
        }

        $post = get_queried_object();
        if ( ! $post instanceof WP_Post || ProtectedPost::is_protected( $post ) ) {
            return $graph;
        }

        $graph[] = $this->get_qa_page_schema( $post );

        return $graph;
    }

    /**
     * Get QAPage schema for a bbPress topic.
     *
     * @param WP_Post $post Topic post object.
     * @return array
     */
    private function get_qa_page_schema( WP_Post $post ): array {
        $replies = $this->get_reply_schemas( $post );

        return array(
            '@type'      => 'QAPage',
            'mainEntity' => array(
                '@type'           => 'Question',
                'name'            => bbp_get_topic_title( $post->ID ),
                'text'            => bbp_get_topic_content( $post->ID ),
                'answerCount'     => (int) bbp_get_topic_reply_count( $post->ID, false ),
                'dateCreated'     => get_the_date( 'c', $post->ID ),
                'author'          => array(
                    '@type' => 'Person',
                    'name'  => bbp_get_topic_author_display_name( $post->ID ),
                ),
                'suggestedAnswer' => $replies,
            ),
        );
    }

    /**
     * Get reply schemas for a topic.
     *
     * @param WP_Post $post Topic post object.
     * @return array
     */
    private function get_reply_schemas( WP_Post $post ): array {
        $replies = array();

        if ( ! function_exists( 'bbp_has_replies' ) ) {
            return $replies;
        }

        // Limit to 50 replies to prevent memory issues on large topics.
        $args = array(
            'post_parent'    => $post->ID,
            'posts_per_page' => 50,
            'orderby'        => 'date',
            'order'          => 'ASC',
        );

        if ( ! bbp_has_replies( $args ) ) {
            return $replies;
        }

        while ( bbp_replies() ) {
            bbp_the_reply();
            $reply_id = bbp_get_reply_id();

            // Skip the topic post itself (first item in loop).
            if ( $reply_id === $post->ID ) {
                continue;
            }

            $replies[] = array(
                '@type'       => 'Answer',
                'text'        => bbp_get_reply_content( $reply_id ),
                'dateCreated' => get_the_date( 'c', $reply_id ),
                'author'      => array(
                    '@type' => 'Person',
                    'name'  => bbp_get_reply_author_display_name( $reply_id ),
                ),
                'url'         => bbp_get_reply_url( $reply_id ),
            );
        }

        wp_reset_postdata();

        return $replies;
    }

    /**
     * Check if the current page is a bbPress page.
     *
     * @return bool
     */
    private function is_bbpress(): bool {
        return function_exists( 'is_bbpress' ) && is_bbpress();
    }
}
