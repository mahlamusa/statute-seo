<?php
/**
 * AI tools registry.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the AI tools shown on the Content AI page.
 *
 * Empty until a tool registers itself through the `statute_seo_ai_tools`
 * filter. The Content AI page lists the tools, and the keyword research,
 * internal link suggestions, OG image, bulk titles and descriptions, bulk alt
 * text, FAQ generator, content brief and rank tracking tools register here.
 *
 * Each tool definition is an array:
 * - `id`          (string, required) Unique slug, for example `keyword-research`.
 * - `label`       (string, required) Translated tool name.
 * - `description` (string) Translated one-line description.
 * - `action`      (string) Key of the tool's cost in the cloud `pricing.actions` map;
 *                 empty when the tool has no fixed cost.
 * - `icon`        (string) Icon name from the shared icon set.
 * - `capability`  (string) Capability needed to see the tool; defaults to `edit_posts`.
 * - `url`         (string) http(s) link the card's Open button goes to, so a tool
 *                 with its own admin page can be added from PHP alone. Tools that
 *                 open in place on the AI page add their Vue component from JS.
 *
 * Definitions without an id or label are dropped, as are tools the current
 * user lacks the capability for. The filter can also change or remove the
 * built-in tools.
 *
 * @since 1.0.0
 */
final class AiToolRegistry {

    /**
     * Filter that tools hook into to register themselves.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FILTER = 'statute_seo_ai_tools';

    /**
     * Registered tools the current user may see, normalised.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, label: string, description: string, action: string, icon: string, capability: string, url: string}> Tool definitions.
     */
    public static function all(): array {
        // The literal name is self::FILTER, spelled out so the hook name visibly carries the plugin prefix.
        $tools = apply_filters( 'statute_seo_ai_tools', array() );
        if ( ! is_array( $tools ) ) {
            return array();
        }

        $normalised = array();
        foreach ( $tools as $tool ) {
            $tool = self::normalise( $tool );
            if ( null !== $tool && current_user_can( $tool['capability'] ) ) {
                $normalised[] = $tool;
            }
        }

        return $normalised;
    }

    /**
     * Normalise one tool definition.
     *
     * @since 1.0.0
     *
     * @param mixed $tool Definition from the filter.
     *
     * @return array{id: string, label: string, description: string, action: string, icon: string, capability: string, url: string}|null Normalised definition, or null when it is invalid.
     */
    private static function normalise( $tool ): ?array {
        if ( ! is_array( $tool ) || empty( $tool['id'] ) || ! is_string( $tool['id'] ) || empty( $tool['label'] ) || ! is_string( $tool['label'] ) ) {
            return null;
        }

        return array(
            'id'          => sanitize_key( $tool['id'] ),
            'label'       => $tool['label'],
            'description' => isset( $tool['description'] ) ? (string) $tool['description'] : '',
            'action'      => isset( $tool['action'] ) ? sanitize_key( (string) $tool['action'] ) : '',
            'icon'        => isset( $tool['icon'] ) ? sanitize_key( (string) $tool['icon'] ) : '',
            'capability'  => ! empty( $tool['capability'] ) ? (string) $tool['capability'] : 'edit_posts',
            'url'         => isset( $tool['url'] ) ? esc_url_raw( (string) $tool['url'], array( 'http', 'https' ) ) : '',
        );
    }
}
