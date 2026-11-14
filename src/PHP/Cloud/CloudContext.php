<?php
/**
 * Statute Cloud context for the AI features.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Optimize\OptimizePricing;
use StatuteSeo\Plugin;
use StatuteSeo\Services\RankTracking\RankCheckPricing;
use StatuteSeo\Writing\WritingPricing;

defined( 'ABSPATH' ) || exit;

/**
 * What the AI buttons need to know about Statute Cloud: whether the site is
 * connected, the plan, the credit balance, what each action costs and where
 * to connect, top up, subscribe or upgrade.
 *
 * Used by the Content AI page, the editor drawer AI tab, the Posts list bulk
 * actions and every AI tool (keyword research, internal link suggestions,
 * cloud audit, OG image, bulk titles and descriptions, bulk alt text, FAQ
 * generator, content brief, rank tracking). Admin screens get it as localized
 * data; the browser refreshes it from `GET statute-seo/v1/cloud/context`.
 *
 * The cloud part comes from `GET /v1/account` and is cached in a transient
 * for a few minutes, keyed by the account and its token expiry so a
 * reconnect or token refresh never shows stale data. Page loads only read the cache ({@see self::get()});
 * the REST route fetches ({@see self::fetch()}). When the site is not
 * connected, the credentials are no longer valid or the cloud is unreachable
 * the context reports `connected: false`. Once connected, the rank tracking
 * keyword limit of the account's plan comes from the account, so the rank
 * tracking panel and the editor drawer show it before the limit is hit.
 * While the site is not connected
 * (and the cloud is not unreachable) the prices, the free credits a new
 * account gets and the rank tracking keyword limit of every plan come from
 * the public price list ({@see PublicPricing}), so the Connect view, the
 * Connect dialog and the AI buttons can show them before connecting; when
 * the list is unavailable they stay null. A missing `pricing` or
 * `pricing.actions` key means the costs are unknown and is reported as null.
 * `pricing.actions` keeps flat prices only; the rank check price, an object
 * of credits per batch of keywords, is reported apart as `rank_check`, and
 * the keyword volumes price, an object of credits per 10 keywords, apart as
 * `keyword_volumes`.
 * `pricing.required_plans` (the lowest plan each plan-gated action needs) and
 * `pricing.plan_order` (plan slugs, lowest first) let the buttons show the
 * plan gate before the credits check; each is null when the cloud does not
 * send it, and the cloud then reports the gate itself when the action runs.
 * The plan, balance, allowance, renewal date and billing links come from the
 * account's `billing` block; without it they are null and the links are
 * empty strings, so the dialogs hide those buttons. `site_moved` reports a
 * connected site whose address no longer matches the one Statute Cloud has
 * ({@see CloudSiteUrl}); the AI buttons then ask the user to reconnect.
 *
 * @since 1.0.0
 */
final class CloudContext {

    /**
     * Transient holding the cached cloud snapshot.
     *
     * The version suffix is bumped whenever the cached snapshot shape changes,
     * so a snapshot cached in an older shape is never read back.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CACHE_TRANSIENT = 'statute_seo_cloud_context_v8';

    /**
     * How long a successful account snapshot is cached, in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const CACHE_TTL = 300;

    /**
     * How long a failed account lookup is cached, in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const ERROR_TTL = 60;

    /**
     * Transient prefix, completed with the user ID, marking a recent forced refresh.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REFRESH_TRANSIENT_PREFIX = 'statute_seo_cloud_context_refresh_';

    /**
     * Transient prefix, completed with the user ID, marking a recent refresh after a billing visit.
     *
     * Kept apart from {@see self::REFRESH_TRANSIENT_PREFIX} so a refresh made
     * just before the user left to top up, subscribe or upgrade cannot hold
     * back the one made when they come back.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BILLING_REFRESH_TRANSIENT_PREFIX = 'statute_seo_cloud_context_billing_refresh_';

    /**
     * Seconds a user waits between forced refreshes; within them the cache is served.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const REFRESH_THROTTLE = 30;

    /**
     * Seconds a user waits between forced refreshes after billing visits.
     *
     * Much shorter than {@see self::REFRESH_THROTTLE}: a user who tops up
     * twice in a row comes back twice within half a minute and must see the
     * second payment too. It still stops a loop of requests from hammering
     * Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const BILLING_REFRESH_THROTTLE = 5;

    /**
     * Credential store.
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $store;

    /**
     * Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Public price list, read while the site is not connected.
     *
     * @since 1.0.0
     *
     * @var PublicPricing
     */
    private PublicPricing $public_pricing;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CredentialStore $store          Credential store.
     * @param ApiClient       $api            Cloud API client.
     * @param PublicPricing   $public_pricing Public price list.
     */
    public function __construct( CredentialStore $store, ApiClient $api, PublicPricing $public_pricing ) {
        $this->store          = $store;
        $this->api            = $api;
        $this->public_pricing = $public_pricing;
    }

    /**
     * Build the context with the plugin's shared API client.
     *
     * @since 1.0.0
     *
     * @return self Cloud context.
     */
    public static function create(): self {
        return new self( new CredentialStore(), Plugin::get_instance()->get_cloud_api(), new PublicPricing() );
    }

    /**
     * The context from the cache only; never calls the cloud.
     *
     * Used for the localized data on every admin page load. Without a cached
     * snapshot the plan comes from the stored account, the balance and costs
     * are null and `stale` is true so the browser knows to fetch.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Context, see {@see self::build()}.
     */
    public function get(): array {
        return $this->resolve( false, false );
    }

    /**
     * The context, calling the cloud when the cache is empty or a refresh is asked for.
     *
     * A user may force a refresh once every {@see self::REFRESH_THROTTLE}
     * seconds; a refresh asked for sooner is served from the cache, so
     * repeated requests cannot hammer Statute Cloud. A refresh after a
     * billing visit has its own allowance, of one per
     * {@see self::BILLING_REFRESH_THROTTLE} seconds, so coming back from
     * topping up always reaches the cloud, even when a refresh ran just
     * before the user left or they come back from a second top-up soon after
     * the first.
     *
     * @since 1.0.0
     *
     * @param bool $refresh       Skip the cache, for example after credits were spent.
     * @param bool $after_billing The user just came back from topping up, subscribing or upgrading.
     *
     * @return array<string, mixed> Context, see {@see self::build()}.
     */
    public function fetch( bool $refresh, bool $after_billing ): array {
        $prefix   = $after_billing ? self::BILLING_REFRESH_TRANSIENT_PREFIX : self::REFRESH_TRANSIENT_PREFIX;
        $throttle = $after_billing ? self::BILLING_REFRESH_THROTTLE : self::REFRESH_THROTTLE;

        return $this->resolve( true, $refresh && $this->claim_refresh( $prefix, $throttle ) );
    }

    /**
     * Forget the cached context, so the next read fetches it from the cloud.
     *
     * Called when a cloud job finishes, since the job has spent or refunded
     * credits. Without it a refresh asked for within the refresh throttle
     * (for example straight after the SEO drawer opened) would be served the
     * balance from before the job.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function forget(): void {
        delete_transient( self::CACHE_TRANSIENT );
    }

    /**
     * Whether the current user may force a refresh now; if so, start their wait.
     *
     * @since 1.0.0
     *
     * @param string $prefix   Transient prefix of the allowance to use.
     * @param int    $throttle Seconds the user then waits before this allowance refreshes again.
     *
     * @return bool True when the user has not used this allowance within the throttle.
     */
    private function claim_refresh( string $prefix, int $throttle ): bool {
        $key = $prefix . get_current_user_id();
        if ( false !== get_transient( $key ) ) {
            return false;
        }
        set_transient( $key, 1, $throttle );

        return true;
    }

    /**
     * The cloud part of the context from a GET /v1/account response.
     *
     * Plan, balance, allowance, renewal date, the end date of a cancelled
     * subscription and links are read from the `billing` block, plus the split of the balance into what is left of the
     * monthly allowance and top-up credits that survive the renewal; the
     * split is null when the cloud does not send it yet. The billing page
     * hosts both subscribing and upgrading, so the upgrade link is the
     * billing link. The rank tracking keyword limit of the account's plan
     * comes from the top-level `rankings.keyword_limit` (0 when the plan
     * cannot track keywords, null when the cloud does not send it).
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return array{plan: string|null, credit_balance: int|null, credits_per_period: int|null, period_renews_at: string|null, period_ends_at: string|null, allowance_balance: int|null, top_up_balance: int|null, free_bonus_credits: int|null, rankings: array{keyword_limit: int|null, keyword_limits: array<string, int>|null}, pricing: array{actions: array<string, int>|null, optimize: array{base: int, per_metric: int, max: int}|null, rank_check: array{credits: int, per_keywords: int}|null, writing: array<string, mixed>|null, keyword_volumes: int|null, required_plans: array<string, string>|null, plan_order: array<int, string>|null}, urls: array{billing: string, top_up: string, subscribe: string, upgrade: string}} Snapshot.
     */
    public static function snapshot_from_account( array $account ): array {
        $billing = isset( $account['billing'] ) && is_array( $account['billing'] ) ? $account['billing'] : array();

        return array(
            'plan'               => isset( $billing['plan'] ) && is_string( $billing['plan'] ) ? $billing['plan'] : null,
            'credit_balance'     => isset( $billing['credit_balance'] ) && is_numeric( $billing['credit_balance'] ) ? (int) $billing['credit_balance'] : null,
            'credits_per_period' => isset( $billing['monthly_allowance'] ) && is_numeric( $billing['monthly_allowance'] ) ? (int) $billing['monthly_allowance'] : null,
            'period_renews_at'   => isset( $billing['renews_at'] ) && is_string( $billing['renews_at'] ) ? $billing['renews_at'] : null,
            'period_ends_at'     => isset( $billing['ends_at'] ) && is_string( $billing['ends_at'] ) ? $billing['ends_at'] : null,
            'allowance_balance'  => isset( $billing['allowance_balance'] ) && is_numeric( $billing['allowance_balance'] ) ? (int) $billing['allowance_balance'] : null,
            'top_up_balance'     => isset( $billing['top_up_balance'] ) && is_numeric( $billing['top_up_balance'] ) ? (int) $billing['top_up_balance'] : null,
            'free_bonus_credits' => null,
            'rankings'           => array(
                'keyword_limit'  => self::keyword_limit( $account ),
                'keyword_limits' => null,
            ),
            'pricing'            => array(
                'actions'         => self::action_costs( $account ),
                'optimize'        => OptimizePricing::from_account( $account ),
                'rank_check'      => RankCheckPricing::from_account( $account ),
                'writing'         => WritingPricing::from_response( $account ),
                'keyword_volumes' => self::keyword_volumes_cost( $account ),
                'required_plans'  => self::required_plans( $account ),
                'plan_order'      => self::plan_order( $account ),
            ),
            'urls'               => array(
                'billing'   => self::billing_url( $billing, 'billing_url' ),
                'top_up'    => self::billing_url( $billing, 'top_up_url' ),
                'subscribe' => self::billing_url( $billing, 'subscribe_url' ),
                'upgrade'   => self::billing_url( $billing, 'billing_url' ),
            ),
        );
    }

    /**
     * The cloud part of the context from a GET /v1/pricing response, for a site that is not connected.
     *
     * The `pricing` block is the one GET /v1/account sends and is read the
     * same way. The plan, balances and billing links stay unknown. Adds the
     * free credits a new account gets (0 when the cloud gives none) and the
     * rank tracking keyword limit of every plan, keyed by plan slug.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $price_list Price list response.
     *
     * @return array<string, mixed> Snapshot, see {@see self::snapshot_from_account()}.
     */
    public static function snapshot_from_pricing( array $price_list ): array {
        $bonus = $price_list['free_bonus_credits'] ?? null;

        return array_merge(
            self::snapshot_from_account( array( 'pricing' => $price_list['pricing'] ?? null ) ),
            array(
                'free_bonus_credits' => is_numeric( $bonus ) ? max( 0, (int) $bonus ) : null,
                'rankings'           => array(
                    'keyword_limit'  => null,
                    'keyword_limits' => self::keyword_limits( $price_list ),
                ),
            )
        );
    }

    /**
     * Rank tracking keyword limit of the account's plan, from `rankings.keyword_limit`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return int|null Keywords the plan may track (0 when it cannot track any), or null when the cloud does not report it.
     */
    private static function keyword_limit( array $account ): ?int {
        $limit = $account['rankings']['keyword_limit'] ?? null;

        return is_numeric( $limit ) ? max( 0, (int) $limit ) : null;
    }

    /**
     * Rank tracking keyword limit of every plan, from `rankings.keyword_limits`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $price_list Price list response.
     *
     * @return array<string, int>|null Keyword limit keyed by plan slug, or null when the cloud does not report it.
     */
    private static function keyword_limits( array $price_list ): ?array {
        if ( ! isset( $price_list['rankings']['keyword_limits'] ) || ! is_array( $price_list['rankings']['keyword_limits'] ) ) {
            return null;
        }

        $limits = array();
        foreach ( $price_list['rankings']['keyword_limits'] as $plan => $limit ) {
            if ( is_string( $plan ) && is_numeric( $limit ) ) {
                $limits[ $plan ] = max( 0, (int) $limit );
            }
        }

        return $limits;
    }

    /**
     * An http(s) link from the `billing` block.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $billing Billing block of the account response.
     * @param string               $key     Link key.
     *
     * @return string Link, or an empty string when it is missing or not http(s).
     */
    private static function billing_url( array $billing, string $key ): string {
        if ( ! isset( $billing[ $key ] ) || ! is_string( $billing[ $key ] ) ) {
            return '';
        }

        return esc_url_raw( $billing[ $key ], array( 'http', 'https' ) );
    }

    /**
     * Per-action credit costs from `pricing.actions`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return array<string, int>|null Cost keyed by action, or null when the cloud does not report costs.
     */
    private static function action_costs( array $account ): ?array {
        if ( ! isset( $account['pricing']['actions'] ) || ! is_array( $account['pricing']['actions'] ) ) {
            return null;
        }

        $costs = array();
        foreach ( $account['pricing']['actions'] as $action => $cost ) {
            if ( is_string( $action ) && is_numeric( $cost ) ) {
                $costs[ $action ] = max( 0, (int) $cost );
            }
        }

        return $costs;
    }

    /**
     * Keyword volumes price from `pricing.actions.dataforseo_keywords`.
     *
     * Statute Cloud prices the keyword volume lookup per 10 keywords and
     * sends it as `{per_10_keywords: int}`, so it is not a flat price.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return int|null Credits per 10 keywords, or null when the cloud does not report it.
     */
    private static function keyword_volumes_cost( array $account ): ?int {
        $price = $account['pricing']['actions']['dataforseo_keywords']['per_10_keywords'] ?? null;

        return is_numeric( $price ) ? max( 0, (int) $price ) : null;
    }

    /**
     * Lowest plan each plan-gated action needs, from `pricing.required_plans`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return array<string, string>|null Plan slug keyed by action, or null when the cloud does not report it.
     */
    private static function required_plans( array $account ): ?array {
        if ( ! isset( $account['pricing']['required_plans'] ) || ! is_array( $account['pricing']['required_plans'] ) ) {
            return null;
        }

        return array_filter(
            $account['pricing']['required_plans'],
            static function ( $plan, $action ): bool {
                return is_string( $action ) && is_string( $plan ) && '' !== $plan;
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Plan slugs from lowest to highest, from `pricing.plan_order`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return array<int, string>|null Plan slugs, or null when the cloud does not report them.
     */
    private static function plan_order( array $account ): ?array {
        if ( ! isset( $account['pricing']['plan_order'] ) || ! is_array( $account['pricing']['plan_order'] ) ) {
            return null;
        }

        return array_values(
            array_filter(
                $account['pricing']['plan_order'],
                static function ( $plan ): bool {
                    return is_string( $plan ) && '' !== $plan;
                }
            )
        );
    }

    /**
     * Resolve the context from the stored account, the cache and optionally the cloud.
     *
     * @since 1.0.0
     *
     * @param bool $allow_fetch Whether the cloud may be called.
     * @param bool $refresh     Skip the cache.
     *
     * @return array<string, mixed> Context.
     */
    private function resolve( bool $allow_fetch, bool $refresh ): array {
        $account = $this->store->get_account();
        if ( null === $account ) {
            return $this->not_connected( $allow_fetch );
        }
        if ( $this->api->is_cloud_unreachable() ) {
            return $this->build( false, true, null );
        }

        $cache_key = self::cache_key( $account );
        $cached    = $refresh ? null : $this->read_cache( $cache_key );
        if ( null === $cached && $allow_fetch ) {
            $cached = $this->fetch_snapshot();
        }

        if ( null === $cached ) {
            return $this->build( true, false, null, $account->get_plan(), true );
        }
        if ( isset( $cached['error'] ) ) {
            if ( CloudErrorMapper::NOT_CONNECTED === $cached['error'] ) {
                return $this->not_connected( $allow_fetch );
            }
            $unreachable = 'cloud_unreachable' === $cached['error'];

            return $this->build( ! $unreachable, $unreachable, null, $unreachable ? null : $account->get_plan() );
        }

        return $this->build( true, false, $cached );
    }

    /**
     * The context of a site that is not connected, with the public prices when known.
     *
     * Stale while nothing about the price list is cached and the cloud may
     * not be called, so the browser fetches it from the REST route.
     *
     * @since 1.0.0
     *
     * @param bool $allow_fetch Whether the cloud may be called.
     *
     * @return array<string, mixed> Context.
     */
    private function not_connected( bool $allow_fetch ): array {
        $price_list = $this->public_pricing->get( $allow_fetch );

        return $this->build( false, false, empty( $price_list ) ? null : self::snapshot_from_pricing( $price_list ), null, null === $price_list );
    }

    /**
     * Call GET /v1/account and cache the result.
     *
     * Failures are cached briefly so a broken connection does not call the
     * cloud on every request; an unreachable cloud is already remembered by
     * ApiClient. The cache key is read after the call because the call may
     * refresh the token, and a snapshot keyed by the old token would never be
     * read again.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Snapshot, or `['error' => code]` on failure.
     */
    private function fetch_snapshot(): array {
        $response = $this->api->get_account();
        $account  = $this->store->get_account();

        if ( is_wp_error( $response ) ) {
            $snapshot = array( 'error' => CloudErrorMapper::map( $response )['code'] );
            if ( null !== $account && 'cloud_unreachable' !== $snapshot['error'] ) {
                $this->write_cache( self::cache_key( $account ), $snapshot, self::ERROR_TTL );
            }

            return $snapshot;
        }

        $snapshot = self::snapshot_from_account( $response );
        if ( null !== $account ) {
            $this->write_cache( self::cache_key( $account ), $snapshot, self::CACHE_TTL );
        }

        return $snapshot;
    }

    /**
     * Cache key for a connection: the account plus its token expiry.
     *
     * A reconnect or token refresh changes the key, so a cached failure
     * never outlives the connection it was recorded for.
     *
     * @since 1.0.0
     *
     * @param Account $account Connected account.
     *
     * @return string Cache key.
     */
    private static function cache_key( Account $account ): string {
        return $account->get_account_id() . ':' . $account->get_token_expires_at();
    }

    /**
     * Read the cached snapshot for a connection.
     *
     * @since 1.0.0
     *
     * @param string $cache_key Cache key for the connected account.
     *
     * @return array<string, mixed>|null Snapshot, or null when none is cached for this connection.
     */
    private function read_cache( string $cache_key ): ?array {
        $cached = get_transient( self::CACHE_TRANSIENT );
        if ( ! is_array( $cached ) || ( $cached['key'] ?? null ) !== $cache_key || ! isset( $cached['snapshot'] ) || ! is_array( $cached['snapshot'] ) ) {
            return null;
        }

        return $cached['snapshot'];
    }

    /**
     * Cache a snapshot for a connection.
     *
     * @since 1.0.0
     *
     * @param string               $cache_key Cache key for the connected account.
     * @param array<string, mixed> $snapshot  Snapshot or error marker.
     * @param int                  $ttl       Lifetime in seconds.
     *
     * @return void
     */
    private function write_cache( string $cache_key, array $snapshot, int $ttl ): void {
        set_transient(
            self::CACHE_TRANSIENT,
            array(
                'key'      => $cache_key,
                'snapshot' => $snapshot,
            ),
            $ttl
        );
    }

    /**
     * Assemble the context array.
     *
     * Shape: `connected`, `unreachable`, `stale` (no cloud data yet; fetch
     * from the REST route), `plan`, `credit_balance`, `credits_per_period`,
     * `period_renews_at`, `period_ends_at` (when a cancelled subscription
     * ends, null otherwise), `allowance_balance` and `top_up_balance` (the
     * balance split, null when the cloud does not send it), `free_bonus_credits`
     * (credits a new account gets, known only before connecting), `rankings`
     * (`keyword_limit`, the rank tracking keyword limit of the account's plan,
     * 0 when it cannot track keywords, known only once connected, and
     * `keyword_limits`, the limit of every plan keyed by plan slug, known
     * only before connecting), `pricing` (`actions` cost map or null, `optimize`
     * base / per_metric / max or null, `rank_check` credits / per_keywords or null,
     * `writing` the per-word writing prices ({@see WritingPricing}) or null,
     * `keyword_volumes` credits per 10 keywords or null,
     * `required_plans` action to plan slug map or null, `plan_order` plan slugs lowest first or null), `urls` (`connect`, and the
     * `billing`, `top_up`, `subscribe` and `upgrade` links from the cloud,
     * empty when unknown), `can_connect` (the user may connect the site) and
     * `site_moved` (connected, but the site address changed since it
     * connected, so AI actions are not sent until it reconnects).
     *
     * @since 1.0.0
     *
     * @param bool                      $connected   Whether the site can use the cloud.
     * @param bool                      $unreachable Whether the cloud is unreachable.
     * @param array<string, mixed>|null $snapshot    Cloud snapshot, or null when unknown.
     * @param string|null               $plan        Plan to report when there is no snapshot.
     * @param bool                      $stale       Whether the browser should fetch the cloud data.
     *
     * @return array<string, mixed> Context.
     */
    private function build( bool $connected, bool $unreachable, ?array $snapshot, ?string $plan = null, bool $stale = false ): array {
        $billing_urls = null !== $snapshot ? $snapshot['urls'] : array(
            'billing'   => '',
            'top_up'    => '',
            'subscribe' => '',
            'upgrade'   => '',
        );

        return array(
            'connected'          => $connected,
            'unreachable'        => $unreachable,
            'stale'              => $stale,
            'plan'               => null !== $snapshot ? $snapshot['plan'] : $plan,
            'credit_balance'     => null !== $snapshot ? $snapshot['credit_balance'] : null,
            'credits_per_period' => null !== $snapshot ? $snapshot['credits_per_period'] : null,
            'period_renews_at'   => null !== $snapshot ? $snapshot['period_renews_at'] : null,
            'period_ends_at'     => null !== $snapshot ? $snapshot['period_ends_at'] : null,
            'allowance_balance'  => null !== $snapshot ? $snapshot['allowance_balance'] : null,
            'top_up_balance'     => null !== $snapshot ? $snapshot['top_up_balance'] : null,
            'free_bonus_credits' => null !== $snapshot ? $snapshot['free_bonus_credits'] : null,
            'rankings'           => null !== $snapshot ? $snapshot['rankings'] : array(
                'keyword_limit'  => null,
                'keyword_limits' => null,
            ),
            'pricing'            => null !== $snapshot ? $snapshot['pricing'] : array(
                'actions'         => null,
                'optimize'        => null,
                'rank_check'      => null,
                'writing'         => null,
                'keyword_volumes' => null,
                'required_plans'  => null,
                'plan_order'      => null,
            ),
            'urls'               => array( 'connect' => admin_url( 'admin.php?page=statute-seo-ai' ) ) + $billing_urls,
            'can_connect'        => current_user_can( 'manage_options' ),
            'site_moved'         => $connected && CloudSiteUrl::has_moved(),
        );
    }
}
