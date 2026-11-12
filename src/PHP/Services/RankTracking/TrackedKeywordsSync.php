<?php
/**
 * Tracked keywords sync.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

use StatuteSeo\Cloud\RankingsClient;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the local tracked keyword list match the one Statute Cloud tracks.
 *
 * Statute Cloud is the source of truth: a keyword it no longer tracks for the
 * site (stopped from another place, or never added because a request failed)
 * leaves the local list, and one it tracks that the list misses joins it.
 * A keyword on both lists keeps its post; its country and language come from
 * Statute Cloud. When Statute Cloud cannot be read, the local list is kept.
 * Run when the rank tracking panel loads.
 *
 * @since 1.0.0
 */
final class TrackedKeywordsSync {

    /**
     * Statute Cloud rank tracking client.
     *
     * @since 1.0.0
     *
     * @var RankingsClient
     */
    private RankingsClient $client;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param RankingsClient $client Statute Cloud rank tracking client.
     */
    public function __construct( RankingsClient $client ) {
        $this->client = $client;
    }

    /**
     * Replace the local list with the one Statute Cloud tracks.
     *
     * A keyword Statute Cloud tracks for more than one country or language
     * keeps the first entry it lists.
     *
     * @since 1.0.0
     *
     * @return bool True when the list was synced, false when Statute Cloud could not be read.
     */
    public function run(): bool {
        $tracked = $this->client->tracked();
        if ( is_wp_error( $tracked ) ) {
            return false;
        }

        $local   = RankTrackingStore::all();
        $entries = array();
        foreach ( $tracked as $item ) {
            $keyword = RankTrackingStore::normalise( $item['keyword'] );
            if ( '' === $keyword || isset( $entries[ $keyword ] ) ) {
                continue;
            }
            $since               = isset( $item['tracked_since'] ) && is_string( $item['tracked_since'] ) ? strtotime( $item['tracked_since'] ) : false;
            $entries[ $keyword ] = array(
                'post_id'       => $local[ $keyword ]['post_id'] ?? 0,
                'added_at'      => $local[ $keyword ]['added_at'] ?? ( false === $since ? time() : $since ),
                'location_code' => isset( $item['location_code'] ) ? (int) $item['location_code'] : RankTrackingLocale::location_code( RankTrackingLocale::DEFAULT_COUNTRY ),
                'language_code' => isset( $item['language_code'] ) && is_string( $item['language_code'] ) ? strtolower( $item['language_code'] ) : RankTrackingLocale::DEFAULT_LANGUAGE,
            );
        }

        RankTrackingStore::replace( $entries );

        return true;
    }
}
