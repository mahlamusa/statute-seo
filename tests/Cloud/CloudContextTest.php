<?php
/**
 * Tests for CloudContext.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\CloudSiteUrl;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\PublicPricing;
use WP_Error;

/**
 * Covers the connection state, caching and pricing of the cloud context.
 *
 * @covers \StatuteSeo\Cloud\CloudContext
 */
class CloudContextTest extends TestCase {

    /**
     * Transient values written during a test.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Expiration in seconds of each transient set.
     *
     * @var array<string, int>
     */
    private array $expirations = array();

    /**
     * Option values set for a test.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Set up Brain\Monkey and WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        if ( ! defined( 'STATUTE_SEO_HUB_BASE_URL' ) ) {
            define( 'STATUTE_SEO_HUB_BASE_URL', 'https://hub.statuteseo.com' );
        }

        $this->transients  = array();
        $this->expirations = array();
        $this->options     = array();
        Functions\when( 'get_option' )->alias(
            function ( $key, $default_value = false ) {
                return $this->options[ $key ] ?? $default_value;
            }
        );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( '__' )->returnArg();
        Functions\when( 'apply_filters' )->returnArg( 2 );
        Functions\when( 'admin_url' )->alias(
            function ( $path ) {
                return 'https://example.test/wp-admin/' . $path;
            }
        );
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'get_current_user_id' )->justReturn( 7 );
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                return $this->transients[ $key ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value, $expiration = 0 ) {
                $this->transients[ $key ]  = $value;
                $this->expirations[ $key ] = $expiration;
                return true;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                unset( $this->transients[ $key ] );
                return true;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A connected account.
     *
     * @param string $id Account identifier.
     *
     * @return Account Account.
     */
    private function account( string $id = 'acc_1' ): Account {
        return new Account( $id, 'a@b.test', 'starter', 'token', 'refresh', 'secret', 4102444800 );
    }

    /**
     * Credential store returning an account.
     *
     * @param Account|null $account Account, or null when not connected.
     *
     * @return CredentialStore Store mock.
     */
    private function store( ?Account $account ): CredentialStore {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );
        return $store;
    }

    /**
     * Account response the cloud returns.
     *
     * @return array<string, mixed> Response.
     */
    private function account_response(): array {
        return array(
            'plan'               => 'free',
            'credit_balance'     => 1,
            'credits_per_period' => 0,
            'period_renews_at'   => null,
            'billing'            => array(
                'billing_url'       => 'https://hub.example.test/billing?org=org_1',
                'subscribe_url'     => 'https://hub.example.test/billing?org=org_1&subscribe=1',
                'top_up_url'        => 'https://hub.example.test/billing?org=org_1&top_up=1',
                'plan'              => 'starter',
                'monthly_allowance' => 500,
                'renews_at'         => '2026-12-03T00:00:00+00:00',
                'credit_balance'    => 94,
                'allowance_balance' => 44,
                'top_up_balance'    => '50',
            ),
            'pricing'            => array(
                'optimize'       => array(
                    'base'       => 1,
                    'per_metric' => 1,
                    'max'        => 10,
                ),
                'required_plans' => array(
                    'internal_links' => 'starter',
                    'og_image'       => 'business',
                    'broken'         => 3,
                ),
                'plan_order'     => array( 'free', 'payg', 'starter', 7, 'business', 'agency' ),
                'actions'        => array(
                    'generate_meta'       => 1,
                    'keyword_research'    => '3',
                    'bad'                 => 'x',
                    'pagespeed_analyze'   => 1,
                    'rank_check'          => array(
                        'credits'      => 1,
                        'per_keywords' => 10,
                    ),
                    'dataforseo_keywords' => array( 'per_10_keywords' => 2 ),
                ),
            ),
            'rankings'           => array( 'keyword_limit' => '50' ),
        );
    }

    /**
     * Stub the public price list answer.
     *
     * @param int                       $status HTTP status.
     * @param array<string, mixed>|null $body   Decoded body, or null for an empty body.
     *
     * @return void
     */
    private function stub_public_pricing( int $status, ?array $body ): void {
        Functions\expect( 'wp_remote_get' )->once()->andReturn( array( 'status' => $status ) );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['status'];
            }
        );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( null === $body ? '' : json_encode( $body ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Raw body of the stubbed answer.
    }

    /**
     * Public price list Statute Cloud publishes.
     *
     * @return array<string, mixed> Response.
     */
    private function pricing_response(): array {
        return array(
            'pricing'            => $this->account_response()['pricing'],
            'plans'              => array(
                array(
                    'plan'               => 'free',
                    'name'               => 'Free',
                    'credits_per_period' => 0,
                ),
            ),
            'credit_packs'       => array( array( 'credits' => 100 ) ),
            'free_bonus_credits' => 100,
            'rankings'           => array(
                'keyword_limits' => array(
                    'free'    => 0,
                    'starter' => '50',
                    'bad'     => 'x',
                ),
            ),
        );
    }

    /**
     * Not connected: connected false, no account call, and the public prices.
     *
     * Before public prices existed a site that was not connected never
     * called the cloud; it now reads the public price list once.
     *
     * @return void
     */
    public function test_not_connected(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'get_account' );
        $this->stub_public_pricing( 200, $this->pricing_response() );

        $context = ( new CloudContext( $this->store( null ), $api, new PublicPricing() ) )->fetch( false, false );

        $this->assertFalse( $context['connected'] );
        $this->assertFalse( $context['stale'] );
        $this->assertNull( $context['credit_balance'] );
        $this->assertNull( $context['plan'] );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai', $context['urls']['connect'] );
        $this->assertSame( '', $context['urls']['top_up'] );
        $this->assertSame( '', $context['urls']['billing'] );
        $this->assertSame( 1, $context['pricing']['actions']['generate_meta'] );
        $this->assertSame( 10, $context['pricing']['optimize']['max'] );
        $this->assertSame( 100, $context['free_bonus_credits'] );
        $this->assertSame(
            array(
                'free'    => 0,
                'starter' => 50,
            ),
            $context['rankings']['keyword_limits']
        );
        $this->assertNull( $context['rankings']['keyword_limit'] );
    }

    /**
     * Not connected page loads read the cached price list only and are stale without it.
     *
     * @return void
     */
    public function test_not_connected_get_reads_cached_prices_only(): void {
        Functions\expect( 'wp_remote_get' )->never();
        $cloud = new CloudContext( $this->store( null ), Mockery::mock( ApiClient::class ), new PublicPricing() );

        $context = $cloud->get();
        $this->assertTrue( $context['stale'] );
        $this->assertNull( $context['pricing']['actions'] );
        $this->assertNull( $context['free_bonus_credits'] );

        $this->transients[ PublicPricing::CACHE_TRANSIENT ] = $this->pricing_response();
        $context = $cloud->get();
        $this->assertFalse( $context['stale'] );
        $this->assertSame( 100, $context['free_bonus_credits'] );
        $this->assertSame( 1, $context['pricing']['actions']['generate_meta'] );
    }

    /**
     * An unavailable price list shows no prices, is not stale and never marks the cloud unreachable.
     *
     * @return void
     */
    public function test_not_connected_without_price_list(): void {
        $this->stub_public_pricing( 404, array( 'message' => 'Not found' ) );
        $cloud = new CloudContext( $this->store( null ), Mockery::mock( ApiClient::class ), new PublicPricing() );

        $context = $cloud->fetch( false, false );

        $this->assertFalse( $context['connected'] );
        $this->assertFalse( $context['unreachable'] );
        $this->assertFalse( $context['stale'] );
        $this->assertNull( $context['pricing']['actions'] );
        $this->assertNull( $context['free_bonus_credits'] );
        $this->assertNull( $context['rankings']['keyword_limits'] );
        $this->assertFalse( $cloud->get()['stale'] );
        $this->assertArrayNotHasKey( ApiClient::UNREACHABLE_TRANSIENT, $this->transients );
    }

    /**
     * A free bonus of 0 is reported as 0, not as unknown.
     *
     * @return void
     */
    public function test_free_bonus_off_is_zero(): void {
        $list                       = $this->pricing_response();
        $list['free_bonus_credits'] = 0;

        $this->assertSame( 0, CloudContext::snapshot_from_pricing( $list )['free_bonus_credits'] );
    }

    /**
     * An unreachable cloud reports connected false without calling it.
     *
     * @return void
     */
    public function test_unreachable(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( true );
        $api->shouldNotReceive( 'get_account' );

        $context = ( new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() ) )->fetch( false, false );

        $this->assertFalse( $context['connected'] );
        $this->assertTrue( $context['unreachable'] );
    }

    /**
     * Page loads read the cache only and mark the context stale when it is empty.
     *
     * @return void
     */
    public function test_get_never_calls_cloud(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldNotReceive( 'get_account' );

        $context = ( new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() ) )->get();

        $this->assertTrue( $context['connected'] );
        $this->assertTrue( $context['stale'] );
        $this->assertSame( 'starter', $context['plan'] );
        $this->assertNull( $context['pricing']['actions'] );
        $this->assertNull( $context['pricing']['required_plans'] );
        $this->assertNull( $context['pricing']['plan_order'] );
    }

    /**
     * Fetch calls the cloud once, then serves the cache to later page loads.
     *
     * @return void
     */
    public function test_fetch_caches_snapshot(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->once()->andReturn( $this->account_response() );

        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $cloud->fetch( false, false );
        $context = $cloud->get();

        $this->assertTrue( $context['connected'] );
        $this->assertFalse( $context['stale'] );
        $this->assertSame( 94, $context['credit_balance'] );
        $this->assertSame(
            array(
                'generate_meta'     => 1,
                'keyword_research'  => 3,
                'pagespeed_analyze' => 1,
            ),
            $context['pricing']['actions']
        );
        $this->assertSame( 10, $context['pricing']['optimize']['max'] );
        $this->assertSame(
            array(
                'credits'      => 1,
                'per_keywords' => 10,
            ),
            $context['pricing']['rank_check']
        );
        $this->assertSame( 2, $context['pricing']['keyword_volumes'] );
        $this->assertSame(
            array(
                'internal_links' => 'starter',
                'og_image'       => 'business',
            ),
            $context['pricing']['required_plans']
        );
        $this->assertSame( array( 'free', 'payg', 'starter', 'business', 'agency' ), $context['pricing']['plan_order'] );
        $this->assertNull( $context['free_bonus_credits'] );
        $this->assertSame( 50, $context['rankings']['keyword_limit'] );
        $this->assertNull( $context['rankings']['keyword_limits'] );
    }

    /**
     * The account's keyword limit keeps 0 (cannot track) and is null when missing or malformed.
     *
     * @return void
     */
    public function test_account_keyword_limit(): void {
        $this->assertSame( 0, CloudContext::snapshot_from_account( array( 'rankings' => array( 'keyword_limit' => 0 ) ) )['rankings']['keyword_limit'] );
        $this->assertSame( 0, CloudContext::snapshot_from_account( array( 'rankings' => array( 'keyword_limit' => -3 ) ) )['rankings']['keyword_limit'] );
        $this->assertNull( CloudContext::snapshot_from_account( array() )['rankings']['keyword_limit'] );
        $this->assertNull( CloudContext::snapshot_from_account( array( 'rankings' => array( 'keyword_limit' => 'x' ) ) )['rankings']['keyword_limit'] );
        $this->assertNull( CloudContext::snapshot_from_account( array( 'rankings' => 'x' ) )['rankings']['keyword_limit'] );
    }

    /**
     * A connected site whose address differs from the one Statute Cloud has reports site_moved.
     *
     * @return void
     */
    public function test_site_moved_when_address_differs(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );

        $this->options[ CloudSiteUrl::OPTION ] = 'https://old.example.test/';

        $context = ( new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() ) )->get();

        $this->assertTrue( $context['connected'] );
        $this->assertTrue( $context['site_moved'] );
    }

    /**
     * The same address apart from a trailing slash or letter case, or no address at all, is not a move.
     *
     * @return void
     */
    public function test_site_not_moved_for_same_or_unknown_address(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );

        $this->assertFalse( $cloud->get()['site_moved'] );

        $this->options[ CloudSiteUrl::OPTION ] = 'HTTPS://Example.TEST';
        $this->assertFalse( $cloud->get()['site_moved'] );
    }

    /**
     * A site that is not connected never reports site_moved.
     *
     * @return void
     */
    public function test_site_moved_needs_a_connection(): void {
        $this->options[ CloudSiteUrl::OPTION ] = 'https://old.example.test/';

        $context = ( new CloudContext( $this->store( null ), Mockery::mock( ApiClient::class ), new PublicPricing() ) )->get();

        $this->assertFalse( $context['site_moved'] );
    }

    /**
     * A cache written for another account or an older token is ignored.
     *
     * @return void
     */
    public function test_cache_is_per_connection(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->once()->andReturn( new WP_Error( 'refresh_failed', 'x' ) );
        $this->stub_public_pricing( 200, $this->pricing_response() );

        ( new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() ) )->fetch( false, false );

        $other_account = ( new CloudContext( $this->store( $this->account( 'acc_other' ) ), $api, new PublicPricing() ) )->get();
        $this->assertTrue( $other_account['connected'] );
        $this->assertTrue( $other_account['stale'] );

        $reconnected = new Account( 'acc_1', 'a@b.test', 'starter', 'new-token', 'refresh', 'secret', 4102448400 );
        $context     = ( new CloudContext( $this->store( $reconnected ), $api, new PublicPricing() ) )->get();
        $this->assertTrue( $context['connected'] );
        $this->assertTrue( $context['stale'] );
    }

    /**
     * A token refresh during the fetch caches the snapshot for the new token.
     *
     * @return void
     */
    public function test_snapshot_cached_for_refreshed_token(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->once()->andReturn( $this->account_response() );

        $refreshed = new Account( 'acc_1', 'a@b.test', 'starter', 'new-token', 'refresh', 'secret', 4102448400 );
        $store     = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->account(), $refreshed );

        ( new CloudContext( $store, $api, new PublicPricing() ) )->fetch( false, false );

        $context = ( new CloudContext( $this->store( $refreshed ), $api, new PublicPricing() ) )->get();
        $this->assertFalse( $context['stale'] );
        $this->assertSame( 94, $context['credit_balance'] );
    }

    /**
     * Refresh skips the cache.
     *
     * @return void
     */
    public function test_refresh_skips_cache(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->twice()->andReturn( $this->account_response() );

        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $cloud->fetch( false, false );
        $cloud->fetch( true, false );

        $this->addToAssertionCount( 1 );
    }

    /**
     * A second forced refresh within the throttle window is served from the cache.
     *
     * @return void
     */
    public function test_refresh_is_throttled_per_user(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->once()->andReturn( $this->account_response() );

        $cloud  = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $first  = $cloud->fetch( true, false );
        $second = $cloud->fetch( true, false );

        $this->assertSame( 94, $second['credit_balance'] );
        $this->assertSame( $first, $second );
        $this->assertArrayHasKey( CloudContext::REFRESH_TRANSIENT_PREFIX . '7', $this->transients );
    }

    /**
     * After the cached context is forgotten, a refresh within the throttle window reaches the cloud.
     *
     * The SEO drawer forces a refresh when it opens; a job that finishes
     * soon after must not be shown the balance from before it ran.
     *
     * @return void
     */
    public function test_forget_lets_a_throttled_refresh_reach_the_cloud(): void {
        $after                              = $this->account_response();
        $after['billing']['credit_balance'] = 80;

        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->twice()->andReturn( $this->account_response(), $after );

        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $cloud->fetch( true, false );
        CloudContext::forget();

        $this->assertSame( 80, $cloud->fetch( true, false )['credit_balance'] );
    }

    /**
     * Another user may force a refresh while the first one waits.
     *
     * @return void
     */
    public function test_refresh_throttle_is_per_user(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->twice()->andReturn( $this->account_response() );

        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $cloud->fetch( true, false );
        Functions\when( 'get_current_user_id' )->justReturn( 8 );
        $cloud->fetch( true, false );

        $this->addToAssertionCount( 1 );
    }

    /**
     * A refresh after a billing visit reaches the cloud even right after an ordinary one, and is throttled itself.
     *
     * @return void
     */
    public function test_billing_return_refresh_has_its_own_allowance(): void {
        $topped_up                              = $this->account_response();
        $topped_up['billing']['credit_balance'] = 594;

        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->twice()->andReturn( $this->account_response(), $topped_up );

        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $cloud->fetch( true, false );
        $back  = $cloud->fetch( true, true );
        $again = $cloud->fetch( true, true );

        $this->assertSame( 594, $back['credit_balance'] );
        $this->assertSame( 594, $again['credit_balance'] );
        $this->assertArrayHasKey( CloudContext::BILLING_REFRESH_TRANSIENT_PREFIX . '7', $this->transients );
    }

    /**
     * The billing return allowance comes back after a few seconds, so a
     * second top-up soon after the first still refreshes the balance; the
     * ordinary allowance waits half a minute.
     *
     * @return void
     */
    public function test_billing_return_allowance_comes_back_sooner(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->andReturn( $this->account_response() );

        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $cloud->fetch( true, false );
        $cloud->fetch( true, true );

        $this->assertSame( 30, $this->expirations[ CloudContext::REFRESH_TRANSIENT_PREFIX . '7' ] );
        $this->assertSame( 5, $this->expirations[ CloudContext::BILLING_REFRESH_TRANSIENT_PREFIX . '7' ] );
    }

    /**
     * A fetch that does not ask for a refresh uses up no allowance.
     *
     * @return void
     */
    public function test_plain_fetch_uses_no_allowance(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->andReturn( $this->account_response() );

        $cloud = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $cloud->fetch( false, true );

        $this->assertArrayNotHasKey( CloudContext::BILLING_REFRESH_TRANSIENT_PREFIX . '7', $this->transients );
    }

    /**
     * Credentials the cloud rejects report connected false, with the public prices.
     *
     * @return void
     */
    public function test_rejected_credentials(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->once()->andReturn( new WP_Error( 'refresh_failed', 'x' ) );
        $this->stub_public_pricing( 200, $this->pricing_response() );

        $cloud   = new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() );
        $context = $cloud->fetch( false, false );

        $this->assertFalse( $context['connected'] );
        $this->assertNull( $context['plan'] );
        $this->assertSame( 100, $context['free_bonus_credits'] );
        $this->assertFalse( $cloud->get()['connected'] );
    }

    /**
     * Other cloud errors keep the site connected with unknown balance and costs.
     *
     * @return void
     */
    public function test_other_error_keeps_connection(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->andReturn( new WP_Error( 'invalid_response', 'x' ) );

        $context = ( new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() ) )->fetch( false, false );

        $this->assertTrue( $context['connected'] );
        $this->assertFalse( $context['stale'] );
        $this->assertNull( $context['credit_balance'] );
        $this->assertSame( 'starter', $context['plan'] );
    }

    /**
     * A transport failure during fetch reports the cloud unreachable.
     *
     * @return void
     */
    public function test_unreachable_during_fetch(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->andReturn( new WP_Error( 'cloud_unreachable', 'x' ) );

        $context = ( new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() ) )->fetch( false, false );

        $this->assertFalse( $context['connected'] );
        $this->assertTrue( $context['unreachable'] );
        $this->assertArrayNotHasKey( CloudContext::CACHE_TRANSIENT, $this->transients );
    }

    /**
     * Missing pricing means unknown costs, never an error.
     *
     * @return void
     */
    public function test_missing_pricing_is_null(): void {
        $snapshot = CloudContext::snapshot_from_account( array( 'billing' => array( 'plan' => 'free' ) ) );

        $this->assertNull( $snapshot['pricing']['actions'] );
        $this->assertNull( $snapshot['pricing']['optimize'] );
        $this->assertNull( $snapshot['pricing']['rank_check'] );
        $this->assertNull( $snapshot['pricing']['keyword_volumes'] );
        $this->assertNull( $snapshot['pricing']['required_plans'] );
        $this->assertNull( $snapshot['pricing']['plan_order'] );
        $this->assertNull( $snapshot['credit_balance'] );
        $this->assertSame( 'free', $snapshot['plan'] );
    }

    /**
     * Plan, balance, allowance, renewal date and links come from the billing block.
     *
     * @return void
     */
    public function test_billing_block_is_read(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'get_account' )->once()->andReturn( $this->account_response() );

        $context = ( new CloudContext( $this->store( $this->account() ), $api, new PublicPricing() ) )->fetch( false, false );

        $this->assertSame( 'starter', $context['plan'] );
        $this->assertSame( 94, $context['credit_balance'] );
        $this->assertSame( 500, $context['credits_per_period'] );
        $this->assertSame( '2026-12-03T00:00:00+00:00', $context['period_renews_at'] );
        $this->assertNull( $context['period_ends_at'] );
        $this->assertSame( 44, $context['allowance_balance'] );
        $this->assertSame( 50, $context['top_up_balance'] );
        $this->assertSame(
            array(
                'connect'   => 'https://example.test/wp-admin/admin.php?page=statute-seo-ai',
                'billing'   => 'https://hub.example.test/billing?org=org_1',
                'top_up'    => 'https://hub.example.test/billing?org=org_1&top_up=1',
                'subscribe' => 'https://hub.example.test/billing?org=org_1&subscribe=1',
                'upgrade'   => 'https://hub.example.test/billing?org=org_1',
            ),
            $context['urls']
        );
    }

    /**
     * A cancelled subscription reports when it ends instead of a renewal date.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancelled_subscription_end_date_is_read(): void {
        $response                         = $this->account_response();
        $response['billing']['renews_at'] = null;
        $response['billing']['ends_at']   = '2026-12-03T00:00:00+00:00';

        $snapshot = CloudContext::snapshot_from_account( $response );

        $this->assertNull( $snapshot['period_renews_at'] );
        $this->assertSame( '2026-12-03T00:00:00+00:00', $snapshot['period_ends_at'] );
    }

    /**
     * Without a billing block the plan details are unknown and the links empty.
     *
     * @return void
     */
    public function test_missing_billing_block(): void {
        $response = $this->account_response();
        unset( $response['billing'] );

        $snapshot = CloudContext::snapshot_from_account( $response );

        $this->assertNull( $snapshot['plan'] );
        $this->assertNull( $snapshot['credit_balance'] );
        $this->assertNull( $snapshot['credits_per_period'] );
        $this->assertNull( $snapshot['period_renews_at'] );
        $this->assertNull( $snapshot['period_ends_at'] );
        $this->assertNull( $snapshot['allowance_balance'] );
        $this->assertNull( $snapshot['top_up_balance'] );
        $this->assertSame(
            array(
                'billing'   => '',
                'top_up'    => '',
                'subscribe' => '',
                'upgrade'   => '',
            ),
            $snapshot['urls']
        );
    }

    /**
     * A billing block without the balance split keeps the total and leaves the split unknown.
     *
     * @return void
     */
    public function test_missing_balance_split_is_null(): void {
        $response = $this->account_response();
        unset( $response['billing']['allowance_balance'], $response['billing']['top_up_balance'] );

        $snapshot = CloudContext::snapshot_from_account( $response );

        $this->assertSame( 94, $snapshot['credit_balance'] );
        $this->assertNull( $snapshot['allowance_balance'] );
        $this->assertNull( $snapshot['top_up_balance'] );
    }

    /**
     * Billing links are limited to http and https.
     *
     * @return void
     */
    public function test_billing_links_are_http_only(): void {
        Functions\when( 'esc_url_raw' )->alias(
            function ( $url, $protocols ) {
                $this->assertSame( array( 'http', 'https' ), $protocols );
                return 0 === strpos( $url, 'https://' ) ? $url : '';
            }
        );

        $snapshot = CloudContext::snapshot_from_account(
            array(
                'billing' => array(
                    'billing_url'   => 'https://hub.example.test/billing',
                    'top_up_url'    => 'javascript:alert(1)',
                    'subscribe_url' => 42,
                ),
            )
        );

        $this->assertSame( 'https://hub.example.test/billing', $snapshot['urls']['billing'] );
        $this->assertSame( '', $snapshot['urls']['top_up'] );
        $this->assertSame( '', $snapshot['urls']['subscribe'] );
    }
}
