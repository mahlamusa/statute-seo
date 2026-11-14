<?php
/**
 * Learn from my posts request validator.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the posts an administrator picked into a `voice.learn` writing run.
 *
 * The browser sends only post IDs; the text comes from the posts here, so a
 * run can only ever learn from published posts of this site. The run has the
 * shape {@see WritingRunRequest::clean()} returns, so the ticket client sends
 * it like any other writing run. Its input is
 * `{ posts: [ { title, content } ] }`, three to five posts, each cut to
 * {@see VoiceLearnPosts::WORDS_PER_POST} words. Statute Cloud answers with a
 * draft voice profile as JSON (tone, audience, style notes, words to use,
 * words to avoid, reading level) that the administrator edits and saves.
 *
 * @since 1.0.0
 */
class VoiceLearnRequest {

    /**
     * Statute Cloud action that drafts a voice profile.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACTION = 'voice.learn';

    /**
     * Fewest posts to learn from.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MIN_POSTS = 3;

    /**
     * Most posts to learn from.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_POSTS = 5;

    /**
     * Most words the draft profile may have.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_WORDS = 600;

    /**
     * Post reader.
     *
     * @since 1.0.0
     *
     * @var VoiceLearnPosts
     */
    private VoiceLearnPosts $posts;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param VoiceLearnPosts $posts Post reader.
     */
    public function __construct( VoiceLearnPosts $posts ) {
        $this->posts = $posts;
    }

    /**
     * Validate the picked posts and build the run.
     *
     * @since 1.0.0
     *
     * @param mixed $post_ids Picked post IDs, as the request sent them.
     *
     * @return array{action: string, tool: string, tier: string, language: string, max_words: int, post_id: int, voice_id: string, input: array{posts: array<int, array{title: string, content: string}>}, voice: string}|WP_Error The run, or `invalid_run` (400).
     */
    public function clean( $post_ids ): array|WP_Error {
        $ids = array();
        foreach ( is_array( $post_ids ) ? $post_ids : array() as $id ) {
            if ( is_numeric( $id ) && (int) $id > 0 ) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values( array_unique( $ids ) );
        if ( count( $ids ) < self::MIN_POSTS || count( $ids ) > self::MAX_POSTS ) {
            return $this->invalid(
                sprintf(
                    /* translators: 1: fewest posts, 2: most posts. */
                    __( 'Pick %1$d to %2$d published posts.', 'statute-seo' ),
                    self::MIN_POSTS,
                    self::MAX_POSTS
                )
            );
        }

        $posts = array();
        foreach ( $ids as $id ) {
            $post = $this->posts->text( $id );
            if ( null === $post ) {
                return $this->invalid( __( 'One of the posts is not published or has no text. Pick another.', 'statute-seo' ) );
            }
            $posts[] = $post;
        }

        return array(
            'action'    => self::ACTION,
            'tool'      => '',
            'tier'      => 'standard',
            'language'  => substr( (string) get_locale(), 0, 2 ),
            'max_words' => self::MAX_WORDS,
            'post_id'   => 0,
            'voice_id'  => '',
            'input'     => array( 'posts' => $posts ),
            // Learning describes the posts as they are, so no voice steers it.
            'voice'     => '',
        );
    }

    /**
     * A 400 error for posts that cannot be learned from.
     *
     * @since 1.0.0
     *
     * @param string $message What to fix.
     *
     * @return WP_Error Error.
     */
    private function invalid( string $message ): WP_Error {
        return new WP_Error( 'invalid_run', $message, array( 'status' => 400 ) );
    }
}
