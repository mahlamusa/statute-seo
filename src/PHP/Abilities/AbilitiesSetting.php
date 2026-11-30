<?php
/**
 * The AI agent access settings.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the `abilities` settings group: its schema, edited on the AI Agent
 * Access module card, and the site ceiling the credit guard reads.
 *
 * The group has no Settings sub-nav entry. It controls credit spending, so
 * the settings ability refuses to change it: only a person in the admin
 * screens can.
 *
 * @since 1.0.0
 */
class AbilitiesSetting {

    /**
     * Settings group.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const GROUP = 'abilities';

    /**
     * Field holding the most credits any one ability call may spend.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MAX_CREDITS_PER_CALL = 'max_credits_per_call';

    /**
     * Ceiling when nothing is stored.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DEFAULT_MAX_CREDITS_PER_CALL = 50;

    /**
     * Highest ceiling the site may set.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CEILING = 100000;

    /**
     * The most credits any one ability call may spend.
     *
     * A stored value outside 0 to {@see self::MAX_CEILING} is clamped. 0 stops
     * agents from spending credits at all.
     *
     * @since 1.0.0
     *
     * @return int Ceiling.
     */
    public static function max_credits_per_call(): int {
        $value = Settings::get_raw( self::GROUP, self::MAX_CREDITS_PER_CALL, self::DEFAULT_MAX_CREDITS_PER_CALL );

        return is_numeric( $value ) ? min( self::MAX_CEILING, max( 0, (int) $value ) ) : self::DEFAULT_MAX_CREDITS_PER_CALL;
    }

    /**
     * Schema of the `abilities` settings group.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    public static function schema(): array {
        return array(
            'label'       => __( 'AI agent access', 'statute-seo' ),
            'description' => __( 'Limits for AI agents that use Statute SEO through the WordPress Abilities API.', 'statute-seo' ),
            'fields'      => array(
                self::MAX_CREDITS_PER_CALL => array(
                    'label'   => __( 'Max credits per agent call', 'statute-seo' ),
                    'help'    => __( 'The most Statute Cloud credits one AI agent call may spend, whatever budget the agent asks for. 0 stops agents from spending credits.', 'statute-seo' ),
                    'type'    => 'integer',
                    'default' => self::DEFAULT_MAX_CREDITS_PER_CALL,
                    'min'     => 0,
                    'max'     => self::MAX_CEILING,
                ),
            ),
        );
    }
}
