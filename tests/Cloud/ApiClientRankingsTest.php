<?php
/**
 * Tests for ApiClient rank tracking requests.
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
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\OAuthClient;
use WP_Error;

/**
 * Covers the rank tracking URL, method and body, the keyword limit answer,
 * and that existing GET and empty POST calls still send no body now that
 * every method but GET sends its parameters as JSON.
 *
 * @covers \StatuteSeo\Cloud\ApiClient
 */
class ApiClientRankingsTest extends TestCase {

    /**
     * Arguments captured from wp_remote_request().
     *
     * @var array<string, mixed>
     */
    private array $args = array();

    /**
     * URL captured from wp_remote_request().
     *
     * @var string
     */
    private string $url = '';

    /**
     * Response status the stub answers with.
     *
     * @var int
     */
    private int $status = 200;

    /**
     * Response body the stub answers with.
     *
     * @var string
     */
    private string $body = '{}';

    /**
     * Set up Brain\Monkey and HTTP stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) {
                $this->url  = $url;
                $this->args = $args;
                return array();
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            function () {
                return $this->status;
            }
        );
        Functions\when( 'wp_remote_retrieve_body' )->alias(
            function () {
                return $this->body;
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
     * A client with a connected, unexpired account.
     *
     * @return ApiClient Client.
     */
    private function client(): ApiClient {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn(
            new Account( 'acc', 'a@b.test', 'pro', 'token', 'refresh', 'secret', time() + 3600 )
        );
        return new ApiClient( $store, Mockery::mock( OAuthClient::class ) );
    }

    /**
     * GET puts the parameters in the query string and sends no body.
     *
     * @return void
     */
    public function test_get_uses_query_string(): void {
        $this->body = '{"keywords":{}}';

        $this->client()->rankings(
            'GET',
            'positions',
            array(
                'keywords' => 'red shoes,boots',
                'from'     => '2026-10-01',
            )
        );

        $this->assertStringEndsWith( '/v1/rankings/positions?keywords=red+shoes%2Cboots&from=2026-10-01', $this->url );
        $this->assertSame( 'GET', $this->args['method'] );
        $this->assertArrayNotHasKey( 'body', $this->args );
    }

    /**
     * DELETE sends its parameters as the JSON body.
     *
     * @return void
     */
    public function test_delete_sends_body(): void {
        $this->body = '{"untracked":1}';

        $result = $this->client()->rankings( 'DELETE', 'track', array( 'keywords' => array( 'shoes' ) ) );

        $this->assertSame( array( 'untracked' => 1 ), $result );
        $this->assertStringEndsWith( '/v1/rankings/track', $this->url );
        $this->assertSame( 'DELETE', $this->args['method'] );
        $this->assertSame( array( 'keywords' => array( 'shoes' ) ), json_decode( $this->args['body'], true ) );
    }

    /**
     * A GET without parameters, such as the Search Console coverage fetch, sends no body.
     *
     * @return void
     */
    public function test_get_without_params_sends_no_body(): void {
        $this->body = '{}';

        $this->client()->gsc_coverage();

        $this->assertSame( 'GET', $this->args['method'] );
        $this->assertStringEndsWith( '/v1/gsc/coverage', $this->url );
        $this->assertArrayNotHasKey( 'body', $this->args );
    }

    /**
     * A POST without a body, such as the Search Console disconnect, still sends none.
     *
     * @return void
     */
    public function test_empty_post_sends_no_body(): void {
        $this->body = '{"disconnected":true}';

        $this->client()->gsc_disconnect();

        $this->assertSame( 'POST', $this->args['method'] );
        $this->assertArrayNotHasKey( 'body', $this->args );
    }

    /**
     * A POST with parameters keeps sending them as JSON.
     *
     * @return void
     */
    public function test_post_sends_json_body(): void {
        $this->body = '{}';

        $this->client()->gsc_select_property( 'https://example.test/' );

        $this->assertSame( 'POST', $this->args['method'] );
        $this->assertSame( array( 'site_url' => 'https://example.test/' ), json_decode( $this->args['body'], true ) );
    }

    /**
     * The keyword limit answer keeps its code, plan, limit and active count.
     *
     * @return void
     */
    public function test_keyword_limit_answer_keeps_the_limit(): void {
        $this->status = 429;
        $this->body   = '{"error":{"code":"keyword_limit_reached","message":"Over the limit.","plan":"starter","limit":50,"current_active":50}}';

        $error = $this->client()->rankings( 'POST', 'track', array( 'keywords' => array( 'shoes' ) ) );
        $data  = $error->get_error_data();

        $this->assertSame( 429, $data['status'] );
        $this->assertSame( 'keyword_limit_reached', $data['code'] );
        $this->assertSame( 'starter', $data['plan'] );
        $this->assertSame( 50, $data['limit'] );
        $this->assertSame( 50, $data['current_active'] );
    }
}
