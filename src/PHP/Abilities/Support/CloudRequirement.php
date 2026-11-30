<?php
/**
 * Statute Cloud check for abilities.
 *
 * @package StatuteSeo\Abilities\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Support;

use StatuteSeo\Cloud\CloudContext;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Gives an ability the Statute Cloud context, or the error an agent gets
 * when the cloud cannot serve it.
 *
 * Used by the credit guard and by the abilities that read Statute Cloud data
 * without spending credits (the credit balance, rankings and Search Console
 * data). The context is fetched with {@see CloudContext::fetch()} without a
 * forced refresh, so a cold cache calls the cloud once and a warm one is
 * reused for a few minutes.
 *
 * - `not_connected`, with the connect URL, when the site is not connected,
 *   the cloud cannot be reached, or the site moved to a new address since it
 *   connected (AI actions are not sent until it reconnects).
 * - `pricing_unavailable`, from {@see self::priced()}, when the cloud did not
 *   send the action prices.
 *
 * @since 1.0.0
 */
class CloudRequirement {

    /**
     * Statute Cloud context.
     *
     * @since 1.0.0
     *
     * @var CloudContext
     */
    private CloudContext $cloud;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CloudContext $cloud Statute Cloud context.
     */
    public function __construct( CloudContext $cloud ) {
        $this->cloud = $cloud;
    }

    /**
     * The context of a connected site.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Context, or `not_connected`.
     */
    public function connected() {
        $context = $this->cloud->fetch( false, false );
        if ( empty( $context['connected'] ) || ! empty( $context['site_moved'] ) ) {
            return AbilityError::create( 'not_connected', array( 'connect_url' => (string) ( $context['urls']['connect'] ?? '' ) ) );
        }

        return $context;
    }

    /**
     * The context of a connected site whose action prices are known.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Context, `not_connected` or `pricing_unavailable`.
     */
    public function priced() {
        $context = $this->connected();
        if ( is_wp_error( $context ) ) {
            return $context;
        }
        if ( ! is_array( $context['pricing']['actions'] ?? null ) ) {
            return AbilityError::create( 'pricing_unavailable' );
        }

        return $context;
    }
}
