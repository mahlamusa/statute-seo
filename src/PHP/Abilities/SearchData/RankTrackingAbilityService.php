<?php
/**
 * Rank tracking for AI agents.
 *
 * @package StatuteSeo\Abilities\SearchData
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\SearchData;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\RankingsClient;
use StatuteSeo\Services\RankTracking\RankTrackingLocale;
use StatuteSeo\Services\RankTracking\RankTrackingService;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use StatuteSeo\Services\RankTracking\TrackedKeywordsSync;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the tracked keywords with their positions and starts tracking new
 * ones, through the services of the rank tracking panel.
 *
 * Both need the site connected to Statute Cloud, else `not_connected` with
 * the connect URL. Reading first syncs the local keyword list with the one
 * Statute Cloud tracks, as the panel does when it loads; a keyword a
 * concurrent track call adds during that sync is kept. Adding is checked
 * beforehand against the plan's keyword limit (`rankings.keyword_limit`)
 * with the keywords tracked on this site; Statute Cloud still refuses with
 * `keyword_limit_reached` when the account's other sites fill the limit.
 *
 * @since 1.0.0
 */
class RankTrackingAbilityService {

    /**
     * Rank tracking service of the panel.
     *
     * @since 1.0.0
     *
     * @var RankTrackingService
     */
    private RankTrackingService $tracking;

    /**
     * Sync of the local keyword list with Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var TrackedKeywordsSync
     */
    private TrackedKeywordsSync $sync;

    /**
     * Statute Cloud check.
     *
     * @since 1.0.0
     *
     * @var CloudRequirement
     */
    private CloudRequirement $cloud;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param RankingsClient   $client Statute Cloud rank tracking client.
     * @param CloudRequirement $cloud  Statute Cloud check.
     */
    public function __construct( RankingsClient $client, CloudRequirement $cloud ) {
        $this->tracking = new RankTrackingService( $client, home_url( '/' ) );
        $this->sync     = new TrackedKeywordsSync( $client );
        $this->cloud    = $cloud;
    }

    /**
     * The tracked keywords with their positions, change and history.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `days`.
     *
     * @return AbilityOutcome|WP_Error The overview and the country and language setting, or `not_connected`.
     */
    public function rankings( array $input ) {
        $context = $this->cloud->connected();
        if ( is_wp_error( $context ) ) {
            return $context;
        }

        $this->sync->run();
        $overview           = $this->tracking->overview( (int) ( $input['days'] ?? RankTrackingService::RANGES[0] ) );
        $overview['locale'] = RankTrackingLocale::get();

        return AbilityOutcome::of( $overview );
    }

    /**
     * Refuse a track call the plan's keyword limit cannot take, before the credit guard.
     *
     * Also refuses a call whose keywords are all blank, or more than one
     * request to Statute Cloud may add, once split on commas and new lines.
     * A plan that cannot track keywords (a limit of 0) answers `plan_required`
     * with the lowest plan that can, when Statute Cloud names it.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `keywords`.
     *
     * @return WP_Error|null `invalid_input`, `plan_required` or `not_connected`, or null to go on.
     */
    public function limit_refusal( array $input ): ?WP_Error {
        $keywords = RankTrackingService::normalise_list( (array) ( $input['keywords'] ?? array() ) );
        if ( array() === $keywords ) {
            return AbilityError::create( 'invalid_input', array( 'reason' => __( 'keywords holds no keyword once blanks are removed', 'statute-seo' ) ) );
        }
        if ( count( $keywords ) > RankTrackingService::MAX_KEYWORDS_PER_ADD ) {
            /* translators: %d: most keywords added at once */
            return AbilityError::create( 'invalid_input', array( 'reason' => sprintf( __( 'add up to %d keywords at a time', 'statute-seo' ), RankTrackingService::MAX_KEYWORDS_PER_ADD ) ) );
        }

        $context = $this->cloud->connected();
        if ( is_wp_error( $context ) ) {
            return $context;
        }

        $limit = $context['rankings']['keyword_limit'] ?? null;
        if ( ! is_int( $limit ) ) {
            return null;
        }
        if ( 0 === $limit ) {
            $plan = $context['pricing']['required_plans'][ RankCheckEstimate::ACTION ] ?? null;

            return is_string( $plan )
                ? AbilityError::create( 'plan_required', array( 'plan' => $plan ) )
                : AbilityError::create( 'invalid_input', array( 'reason' => __( 'the Statute Cloud plan of this site does not include rank tracking', 'statute-seo' ) ) );
        }

        $tracked = count( RankTrackingStore::all() );
        $new     = count( RankTrackingService::new_keywords( $keywords ) );
        if ( $tracked + $new > $limit ) {
            return AbilityError::create(
                'invalid_input',
                array(
                    /* translators: 1: keywords the plan may track, 2: keywords tracked on this site, 3: new keywords in the call */
                    'reason' => sprintf( __( 'the Statute Cloud plan tracks up to %1$d keywords; %2$d are tracked on this site and this call adds %3$d', 'statute-seo' ), $limit, $tracked, $new ),
                )
            );
        }

        return null;
    }

    /**
     * Start tracking keywords.
     *
     * Runs after the permission check (rank tracking access, and `edit_post`
     * for `post_id`), the keyword limit and the credit guard.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `keywords` and `post_id`.
     *
     * @return AbilityOutcome|WP_Error The keywords now tracked, or the error of Statute Cloud. The log records no object IDs, as keywords are not IDs.
     */
    public function track( array $input ) {
        $keywords = (array) ( $input['keywords'] ?? array() );
        $new      = RankTrackingService::new_keywords( $keywords );
        $tracked  = $this->tracking->add( $keywords, (int) ( $input['post_id'] ?? 0 ) );
        if ( is_wp_error( $tracked ) ) {
            return $this->add_error( $tracked );
        }

        return AbilityOutcome::of(
            array(
                'keywords' => $tracked,
                'added'    => $new,
                'count'    => count( RankTrackingStore::all() ),
            )
        );
    }

    /**
     * The error an agent gets for keywords that could not be added.
     *
     * Shaped like the REST answer of the rank tracking panel: the mapped code
     * and message ({@see CloudErrorMapper}) with the HTTP status and, for
     * `keyword_limit_reached`, the plan's limit and the keywords the account
     * tracks, when Statute Cloud reports them. The rest of the cloud answer
     * is dropped. A lost connection answers `not_connected`.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error of the rank tracking service.
     *
     * @return WP_Error The error for the agent.
     */
    private function add_error( WP_Error $error ): WP_Error {
        $mapped = CloudErrorMapper::map( $error );
        if ( CloudErrorMapper::NOT_CONNECTED === $mapped['code'] ) {
            $context = $this->cloud->connected();

            return is_wp_error( $context ) ? $context : AbilityError::create( 'not_connected', array( 'connect_url' => (string) ( $context['urls']['connect'] ?? '' ) ) );
        }

        $data = array( 'status' => $mapped['status'] );
        $raw  = $error->get_error_data();
        foreach ( array( 'limit', 'current_active' ) as $key ) {
            if ( is_array( $raw ) && isset( $raw[ $key ] ) ) {
                $data[ $key ] = (int) $raw[ $key ];
            }
        }

        return new WP_Error( $mapped['code'], $mapped['message'], $data );
    }
}
