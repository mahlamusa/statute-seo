<?php
/**
 * Rank tracking service.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\RankingsClient;
use StatuteSeo\Services\PostAccess;
use StatuteSeo\Utils\Logger;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Adds and removes tracked keywords and reads their positions.
 *
 * Statute Cloud enforces the plan's keyword limit when keywords are added:
 * over the limit it answers HTTP 429 with the `keyword_limit_reached` code,
 * which becomes a `keyword_limit_reached` error the rank tracking panel
 * answers with the upgrade dialog. The panel and the editor drawer show the
 * limit beforehand from the cloud context, against `count`, the keywords
 * tracked on this site. Reading positions never hides the tracked
 * keywords: when the cloud fails, the keywords come back without positions
 * and with the mapped cloud error.
 *
 * Positions come from a daily check on Statute Cloud, so a new keyword, or a
 * cloud without a ranking data provider, has no positions yet; the result
 * says so with `data_available`. Statute Cloud charges credits for the
 * daily check and limits or pauses it when the balance runs low; `tracking`
 * reports that status ({@see RankTrackingStatus}), or null when the cloud
 * does not send it or no keyword is tracked.
 *
 * @since 1.0.0
 */
final class RankTrackingService {

    /**
     * History ranges the tool offers, in days.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    public const RANGES = array( 30, 90 );

    /**
     * Most keywords added or removed in one request, as Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_KEYWORDS_PER_ADD = 1000;

    /**
     * Statute Cloud rank tracking client.
     *
     * @since 1.0.0
     *
     * @var RankingsClient
     */
    private RankingsClient $client;

    /**
     * Site the keywords are tracked for.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $site_url;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param RankingsClient $client   Statute Cloud rank tracking client.
     * @param string         $site_url Site the keywords are tracked for.
     */
    public function __construct( RankingsClient $client, string $site_url ) {
        $this->client   = $client;
        $this->site_url = $site_url;
    }

    /**
     * Every tracked keyword with its position, change and history.
     *
     * @since 1.0.0
     *
     * @param int $days Days of history.
     *
     * @return array{keywords: array<int, array<string, mixed>>, count: int, data_available: bool, cloud_error: array<string, mixed>|null, tracking: array<string, mixed>|null} Overview.
     */
    public function overview( int $days ): array {
        return $this->with_positions( RankTrackingStore::all(), $days );
    }

    /**
     * Tracked keywords of a post with their positions.
     *
     * A post's keywords are the tracked keywords added for it and its tracked
     * focus keywords. Its focus keywords that are not tracked are listed too.
     * `count` stays the number of keywords tracked on the whole site, the
     * figure the plan's keyword limit is shown against.
     *
     * @since 1.0.0
     *
     * @param int      $post_id        Post ID.
     * @param string[] $focus_keywords The post's focus keywords.
     * @param int      $days           Days of history.
     *
     * @return array{keywords: array<int, array<string, mixed>>, count: int, data_available: bool, cloud_error: array<string, mixed>|null, tracking: array<string, mixed>|null, untracked_focus_keywords: string[]} Overview of the post.
     */
    public function for_post( int $post_id, array $focus_keywords, int $days ): array {
        $focus   = self::normalise_list( $focus_keywords );
        $tracked = array_filter(
            RankTrackingStore::all(),
            static function ( array $entry, $keyword ) use ( $post_id, $focus ): bool {
                return $post_id === $entry['post_id'] || in_array( (string) $keyword, $focus, true );
            },
            ARRAY_FILTER_USE_BOTH
        );

        $overview                             = $this->with_positions( $tracked, $days );
        $overview['count']                    = count( RankTrackingStore::all() );
        $overview['untracked_focus_keywords'] = array_values( array_diff( $focus, array_map( 'strval', array_keys( RankTrackingStore::all() ) ) ) );

        return $overview;
    }

    /**
     * Start tracking keywords.
     *
     * New keywords are checked for the country and language of
     * {@see RankTrackingLocale}. Keywords already tracked are not sent again,
     * so a keyword tracked before the setting changed keeps its country and
     * language instead of being tracked twice.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords Keywords as typed; commas and new lines separate keywords.
     * @param int      $post_id  Post they are added for, 0 for none.
     *
     * @return string[]|WP_Error Keywords now tracked, or error.
     */
    public function add( array $keywords, int $post_id ): array|WP_Error {
        $keywords = self::normalise_list( $keywords );
        if ( empty( $keywords ) ) {
            return new WP_Error( 'invalid_keywords', __( 'Enter at least one keyword to track.', 'statute-seo' ), array( 'status' => 400 ) );
        }
        if ( count( $keywords ) > self::MAX_KEYWORDS_PER_ADD ) {
            /* translators: %d: most keywords added at once */
            return new WP_Error( 'invalid_keywords', sprintf( __( 'Add up to %d keywords at a time.', 'statute-seo' ), self::MAX_KEYWORDS_PER_ADD ), array( 'status' => 400 ) );
        }
        foreach ( $keywords as $keyword ) {
            if ( mb_strlen( $keyword ) > RankTrackingStore::KEYWORD_MAX_LENGTH ) {
                /* translators: %d: longest keyword allowed, in characters */
                return new WP_Error( 'invalid_keywords', sprintf( __( 'Keywords can be up to %d characters long.', 'statute-seo' ), RankTrackingStore::KEYWORD_MAX_LENGTH ), array( 'status' => 400 ) );
            }
        }

        $new = self::new_keywords( $keywords );
        if ( empty( $new ) ) {
            return $keywords;
        }

        $locale        = RankTrackingLocale::get();
        $location_code = RankTrackingLocale::location_code( $locale['country'] );
        $response      = $this->client->track( $new, $this->site_url, $location_code, $locale['language'] );
        if ( is_wp_error( $response ) ) {
            return $this->limit_or( $response );
        }

        RankTrackingStore::add( $new, $post_id, $location_code, $locale['language'] );

        return $keywords;
    }

    /**
     * The keywords of a list that are not tracked yet, the ones {@see self::add()} sends.
     *
     * Also used by the rank tracking abilities to price and log an add.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $keywords Keywords as typed; commas and new lines separate keywords.
     *
     * @return string[] Normalised keywords, once each, in order.
     */
    public static function new_keywords( array $keywords ): array {
        return array_values( array_diff( self::normalise_list( $keywords ), array_map( 'strval', array_keys( RankTrackingStore::all() ) ) ) );
    }

    /**
     * Stop tracking a keyword.
     *
     * Sends the country and language the keyword was tracked for, so Statute
     * Cloud stops that entry; a keyword missing from the local list uses the
     * current setting.
     *
     * @since 1.0.0
     *
     * @param string $keyword Keyword.
     *
     * @return true|WP_Error True when it is no longer tracked, or error.
     */
    public function remove( string $keyword ): bool|WP_Error {
        $keyword = RankTrackingStore::normalise( $keyword );
        if ( '' === $keyword ) {
            return new WP_Error( 'invalid_keywords', __( 'Choose a keyword to stop tracking.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $entry = RankTrackingStore::all()[ $keyword ] ?? null;
        if ( null === $entry ) {
            $locale = RankTrackingLocale::get();
            $entry  = array(
                'location_code' => RankTrackingLocale::location_code( $locale['country'] ),
                'language_code' => $locale['language'],
            );
        }

        $response = $this->client->untrack( array( $keyword ), $this->site_url, $entry['location_code'], $entry['language_code'] );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        RankTrackingStore::remove( $keyword );

        return true;
    }

    /**
     * Stop tracking every keyword on Statute Cloud and forget them locally.
     *
     * Runs before the site disconnects or the plugin is uninstalled, so
     * Statute Cloud stops charging for daily checks of keywords nobody reads
     * any more. Best effort: a failed request is logged and the local list is
     * kept; the caller goes on either way. Keywords go in lists per country
     * and language, of at most the number Statute Cloud accepts in one request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function untrack_all(): void {
        $groups = array();
        foreach ( RankTrackingStore::all() as $keyword => $entry ) {
            $groups[ $entry['location_code'] . '|' . $entry['language_code'] ][] = (string) $keyword;
        }
        if ( empty( $groups ) ) {
            return;
        }

        foreach ( $groups as $group => $keywords ) {
            list( $location_code, $language_code ) = explode( '|', (string) $group, 2 );
            foreach ( array_chunk( $keywords, self::MAX_KEYWORDS_PER_ADD ) as $chunk ) {
                $response = $this->client->untrack( $chunk, $this->site_url, (int) $location_code, $language_code );
                if ( is_wp_error( $response ) ) {
                    Logger::log(
                        'rank_tracking_untrack_all',
                        'error',
                        array(
                            'code'    => $response->get_error_code(),
                            'message' => $response->get_error_message(),
                        )
                    );
                    return;
                }
            }
        }

        RankTrackingStore::clear();
    }

    /**
     * Attach positions to tracked keywords.
     *
     * @since 1.0.0
     *
     * @param array<int|string, array{post_id: int, added_at: int, location_code: int, language_code: string}> $entries Tracked keywords.
     * @param int                                                                                              $days    Days of history.
     *
     * @return array{keywords: array<int, array<string, mixed>>, count: int, data_available: bool, cloud_error: array<string, mixed>|null, tracking: array<string, mixed>|null} Overview.
     */
    private function with_positions( array $entries, int $days ): array {
        $positions   = array();
        $tracking    = null;
        $cloud_error = null;
        if ( ! empty( $entries ) ) {
            $from     = gmdate( 'Y-m-d', time() - $this->range( $days ) * DAY_IN_SECONDS );
            $response = $this->client->positions( array_map( 'strval', array_keys( $entries ) ), $from );
            if ( is_wp_error( $response ) ) {
                $cloud_error = CloudErrorMapper::map( $response );
                unset( $cloud_error['status'] );
            } else {
                $positions = $response['keywords'];
                $tracking  = $response['tracking'];
            }
        }

        $rows           = array();
        $data_available = false;
        foreach ( $entries as $keyword => $entry ) {
            $row            = $this->row( (string) $keyword, $entry, $positions[ $keyword ] ?? array() );
            $data_available = $data_available || null !== $row['current_position'] || ! empty( $row['history'] );
            $rows[]         = $row;
        }

        return array(
            'keywords'       => $rows,
            'count'          => count( $rows ),
            'data_available' => $data_available,
            'cloud_error'    => $cloud_error,
            'tracking'       => $tracking,
        );
    }

    /**
     * One keyword row.
     *
     * The post is named only when the current user may read it; otherwise
     * the row has no post ID or title. `can_remove` tells whether the user
     * may stop tracking the keyword ({@see KeywordAccess}); when it is false
     * the keyword was added for a post, even if the row does not name it.
     *
     * @since 1.0.0
     *
     * @param string                                                                        $keyword  Keyword.
     * @param array{post_id: int, added_at: int, location_code: int, language_code: string} $entry    Stored entry.
     * @param mixed                                                                         $position Position data from the cloud.
     *
     * @return array<string, mixed> Row: keyword, post, country and language checked, current and previous position, change, ranking URL, history and whether the user may remove it.
     */
    private function row( string $keyword, array $entry, $position ): array {
        $position = is_array( $position ) ? $position : array();
        $history  = array();
        foreach ( (array) ( $position['history'] ?? array() ) as $point ) {
            if ( is_array( $point ) && isset( $point['date'] ) ) {
                $history[] = array(
                    'date'     => (string) $point['date'],
                    'position' => isset( $point['position'] ) ? (int) $point['position'] : null,
                );
            }
        }

        $post_id = PostAccess::can_read( $entry['post_id'] ) ? $entry['post_id'] : 0;

        return array(
            'keyword'           => $keyword,
            'post_id'           => $post_id,
            'post_title'        => $post_id > 0 ? get_the_title( $post_id ) : '',
            'country'           => RankTrackingLocale::country( $entry['location_code'] ),
            'language'          => $entry['language_code'],
            'current_position'  => isset( $position['current_position'] ) ? (int) $position['current_position'] : null,
            'previous_position' => isset( $position['previous_position'] ) ? (int) $position['previous_position'] : null,
            'delta'             => isset( $position['delta'] ) ? (int) $position['delta'] : null,
            'url'               => isset( $position['url'] ) ? esc_url_raw( (string) $position['url'] ) : '',
            'history'           => $history,
            'can_remove'        => KeywordAccess::can_remove( $entry['post_id'] ),
        );
    }

    /**
     * A supported history range.
     *
     * @since 1.0.0
     *
     * @param int $days Days asked for.
     *
     * @return int The days when supported, otherwise the shortest range.
     */
    private function range( int $days ): int {
        return in_array( $days, self::RANGES, true ) ? $days : self::RANGES[0];
    }

    /**
     * Split, normalise and dedupe keywords.
     *
     * Commas separate keywords because Statute Cloud reads keyword lists as
     * comma separated text. Public so the rank tracking abilities count the
     * keywords an add sends the way {@see self::add()} does.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $keywords Keywords as typed.
     *
     * @return string[] Unique normalised keywords.
     */
    public static function normalise_list( array $keywords ): array {
        $list = array();
        foreach ( $keywords as $keyword ) {
            if ( ! is_string( $keyword ) ) {
                continue;
            }
            foreach ( preg_split( '/[,\r\n]+/', $keyword ) as $part ) {
                $part = RankTrackingStore::normalise( $part );
                if ( '' !== $part ) {
                    $list[] = $part;
                }
            }
        }

        return array_values( array_unique( $list ) );
    }

    /**
     * Turn a keyword limit answer into a `keyword_limit_reached` error.
     *
     * A plan without rank tracking gets a neutral message: the rank tracking
     * panel opens the plan dialog with it, and that dialog offers Subscribe or
     * Upgrade for the account. The limit and the keywords the account already
     * tracks across all its sites are passed on when the cloud reports them,
     * so the panel can tell whether the account is at its limit.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Cloud error.
     *
     * @return WP_Error The keyword limit error, otherwise the error unchanged.
     */
    private function limit_or( WP_Error $error ): WP_Error {
        $data = $error->get_error_data();
        if ( ! is_array( $data ) || 429 !== (int) ( $data['status'] ?? 0 ) || 'keyword_limit_reached' !== ( $data['code'] ?? '' ) ) {
            return $error;
        }

        if ( ! isset( $data['limit'] ) ) {
            $message = __( 'Tracking these keywords would go over the keyword limit of your Statute Cloud plan. Upgrade your plan or stop tracking other keywords.', 'statute-seo' );
        } elseif ( 0 === (int) $data['limit'] ) {
            $message = __( 'Your Statute Cloud plan does not include rank tracking.', 'statute-seo' );
        } else {
            $message = sprintf(
                /* translators: %d: keywords the plan may track */
                _n(
                    'Your Statute Cloud plan tracks up to %d keyword. Upgrade your plan or stop tracking other keywords.',
                    'Your Statute Cloud plan tracks up to %d keywords. Upgrade your plan or stop tracking other keywords.',
                    (int) $data['limit'],
                    'statute-seo'
                ),
                (int) $data['limit']
            );
        }
        $error_data = array( 'status' => 429 );
        foreach ( array( 'limit', 'current_active' ) as $key ) {
            if ( isset( $data[ $key ] ) ) {
                $error_data[ $key ] = (int) $data[ $key ];
            }
        }

        return new WP_Error( 'keyword_limit_reached', $message, $error_data );
    }
}
