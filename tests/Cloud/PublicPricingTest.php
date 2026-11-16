<?php
/**
 * Tests for PublicPricing.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\PublicPricing;
use WP_Error;

/**
 * Covers the request, caching and failure handling of the public price list.
 *
 * @covers \StatuteSeo\Cloud\PublicPricing
 */
class PublicPricingTest extends TestCase {

    /**
     * Transient values written during a test, keyed by name.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Lifetimes of the transients written during a test, keyed by name.
     *
     * @var array<string, int>
     */
    private array $ttls = array();

    /**
     * Set up Brain\Monkey and WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }

        $this->transients = array();
        $this->ttls       = array();
        Functions\when( 'apply_filters' )->returnArg( 2 );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                return $this->transients[ $key ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value, $ttl ) {
                $this->transients[ $key ] = $value;
                $this->ttls[ $key ]       = $ttl;
                return true;
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['status'];
            }
        );
        Functions\when( 'wp_remote_retrieve_body' )->alias(
            static function ( $response ) {
                return $response['body'];
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A price list answer with the given status and body.
     *
     * @param int    $status HTTP status.
     * @param string $body   Raw body.
     *
     * @return array{status: int, body: string} Response.
     */
    private function answer( int $status, string $body ): array {
        return array(
            'status' => $status,
            'body'   => $body,
        );
    }

    /**
     * The list is fetched without a token or the site address, with the API version header, and cached for an hour.
     *
     * @return void
     */
    public function test_fetches_and_caches_the_list(): void {
        $body = array(
            'pricing'            => array( 'actions' => array( 'generate_meta' => 1 ) ),
            'plans'              => array(),
            'free_bonus_credits' => 100,
            'rankings'           => array( 'keyword_limits' => array( 'starter' => 50 ) ),
        );
        Functions\expect( 'wp_remote_get' )->once()->andReturnUsing(
            function ( $url, $args ) use ( $body ) {
                $this->assertSame( 'https://api.statuteseo.com/v1/pricing', $url );
                $this->assertSame( '1', $args['headers']['Statute-API-Version'] );
                $this->assertArrayNotHasKey( 'Authorization', $args['headers'] );
                $this->assertSame( 'Statute SEO/' . STATUTE_SEO_VERSION, $args['user-agent'] );
                return $this->answer( 200, (string) json_encode( $body ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Raw body of the stubbed answer.
            }
        );

        $pricing = new PublicPricing();
        $list    = $pricing->get( true );

        unset( $body['plans'] );
        $this->assertSame( $body, $list );
        $this->assertSame( $body, $this->transients[ PublicPricing::CACHE_TRANSIENT ] );
        $this->assertSame( HOUR_IN_SECONDS, $this->ttls[ PublicPricing::CACHE_TRANSIENT ] );
        $this->assertSame( $body, $pricing->get( true ) );
    }

    /**
     * Without a cached list and without permission to fetch, the list is unknown.
     *
     * @return void
     */
    public function test_cache_only_without_list_is_null(): void {
        Functions\expect( 'wp_remote_get' )->never();

        $this->assertNull( ( new PublicPricing() )->get( false ) );
    }

    /**
     * Failed lookups give an empty list, cached briefly, and never mark the cloud unreachable.
     *
     * @dataProvider failures
     *
     * @param mixed $response What wp_remote_get returns.
     *
     * @return void
     */
    public function test_failure_is_an_empty_list( $response ): void {
        Functions\expect( 'wp_remote_get' )->once()->andReturn( $response );

        $pricing = new PublicPricing();

        $this->assertSame( array(), $pricing->get( true ) );
        $this->assertSame( array(), $pricing->get( false ) );
        $this->assertSame( 5 * MINUTE_IN_SECONDS, $this->ttls[ PublicPricing::CACHE_TRANSIENT ] );
        $this->assertArrayNotHasKey( ApiClient::UNREACHABLE_TRANSIENT, $this->transients );
    }

    /**
     * Answers that do not carry a price list.
     *
     * @return array<string, array<int, mixed>> Cases.
     */
    public static function failures(): array {
        return array(
            'transport error'  => array( new WP_Error( 'http_request_failed', 'timeout' ) ),
            'not found'        => array(
                array(
                    'status' => 404,
                    'body'   => '{"message":"Not found"}',
                ),
            ),
            'not json'         => array(
                array(
                    'status' => 200,
                    'body'   => '<html></html>',
                ),
            ),
            'no pricing block' => array(
                array(
                    'status' => 200,
                    'body'   => '{"free_bonus_credits":100}',
                ),
            ),
        );
    }
}
