<?php
/**
 * Kinds of Content AI runs.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * The kinds of run the history keeps, and which Statute Cloud action makes which kind.
 *
 * Statute Cloud names what to do with an `action` (`freeform`, `command`,
 * `tool`, `custom`, `article.section`, `chat`, `voice.learn` and so on); the
 * history groups them in the kinds below. Used by {@see WritingRunRequest},
 * {@see RunSanitizer} and the ticket client.
 *
 * @since 1.0.0
 */
final class RunKinds {

    /**
     * Run kinds, as stored in the `kind` column of the AI runs table.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const ALL = array( 'command', 'tool', 'custom', 'article', 'chat', 'image', 'voice' );

    /**
     * Kind of a run for a Statute Cloud action.
     *
     * @since 1.0.0
     *
     * @param string $action Statute Cloud writing action.
     *
     * @return string One of {@see self::ALL}. The freeform action and any action this plugin does not know are `tool` runs.
     */
    public static function for_action( string $action ): string {
        if ( 0 === strpos( $action, 'article' ) ) {
            return 'article';
        }
        if ( 0 === strpos( $action, 'voice' ) ) {
            return 'voice';
        }

        return in_array( $action, array( 'command', 'custom', 'chat', 'image' ), true ) ? $action : 'tool';
    }
}
