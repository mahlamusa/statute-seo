<?php
/**
 * Tests for MetaBatchClient and BulkMetaSelector.
 *
 * @package StatuteSeo\Tests\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\BulkMeta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\BulkMeta\BulkMetaSelector;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\MetaBatchClient;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use WP_Error;
use WP_Post;

/**
 * Covers submitting a generate-meta batch and selecting the posts and fields it covers.
 *
 * @covers \StatuteSeo\Cloud\MetaBatchClient
 * @covers \StatuteSeo\BulkMeta\BulkMetaSelector
 */
class MetaBatchClientTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain Monkey and stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        $this->stub_pending_jobs();
        $this->meta = array();

        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return new WP_Post(
                    (object) array(
                        'ID'        => $id,
                        'post_type' => 5 === $id ? 'attachment' : 'post',
                    )
                );
            }
        );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id ) {
                return 99 !== $id;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
    }

    /**
     * Tear down Brain Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Posts the cloud failed to queue are left out; the rest become pending jobs.
     *
     * @return void
     */
    public function test_records_a_pending_job_per_queued_post(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'post_batch_job' )
            ->once()
            ->with( 'generate-meta/batch', Mockery::type( 'array' ) )
            ->andReturn(
                array(
                    'batch_id' => 'b-1',
                    'status'   => 'queued',
                    'jobs'     => array(
                        array(
                            'post_id' => 3,
                            'job_id'  => 'j-3',
                            'cached'  => true,
                            'failed'  => false,
                        ),
                        array(
                            'post_id' => 4,
                            'job_id'  => 'j-4',
                            'cached'  => false,
                            'failed'  => true,
                        ),
                    ),
                )
            );

        $receipt = ( new MetaBatchClient( $api ) )->submit(
            array( array( 'post_id' => 3 ), array( 'post_id' => 4 ) ),
            array(
                3 => array( 'title' ),
                4 => array( 'description' ),
            ),
            7
        );

        $this->assertInstanceOf( BatchReceipt::class, $receipt );
        $this->assertSame( array( 3 => 'j-3' ), $receipt->jobs );
        $this->assertSame( array( 'j-3' ), array_keys( $this->pending_jobs ) );
        $this->assertSame( 'bulk_meta', $this->pending_jobs['j-3']['type'] );
        $this->assertSame( 'b-1', $this->pending_jobs['j-3']['batch_id'] );
        $this->assertSame( 7, $this->pending_jobs['j-3']['user_id'] );
        $this->assertSame( array( 'title' ), $this->pending_jobs['j-3']['fields'] );
    }

    /**
     * A Statute Cloud without the endpoint reads as not available yet.
     *
     * @return void
     */
    public function test_missing_endpoint_is_reported_as_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'post_batch_job' )->andReturn( new WP_Error( 'api_error', 'Not found', array( 'status' => 404 ) ) );

        $result = ( new MetaBatchClient( $api ) )->submit( array( array( 'post_id' => 3 ) ), array(), 7 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'not_available', $result->get_error_code() );
        $this->assertSame( array(), $this->pending_jobs );
    }

    /**
     * Empty fields are always picked; set ones only when failing mode finds a
     * failing check. Posts the user may not edit and post types without SEO are skipped.
     *
     * @return void
     */
    public function test_selects_empty_and_failing_fields(): void {
        $audit      = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test fixture outside WordPress.
            array(
                'criteria' => array(
                    'basic_seo' => array(
                        array(
                            'id'     => 'seo_title_length',
                            'status' => 'pass',
                        ),
                        array(
                            'id'     => 'meta_description_length',
                            'status' => 'fail',
                        ),
                    ),
                ),
            )
        );
        $this->meta = array(
            1  => array(
                '_statute_seo_title'      => 'Set title',
                '_statute_seo_audit_data' => $audit,
            ),
            2  => array(
                '_statute_seo_title'            => 'Set title',
                '_statute_seo_meta_description' => 'Too short.',
                '_statute_seo_audit_data'       => $audit,
            ),
            5  => array(),
            99 => array(),
        );

        $selector = new BulkMetaSelector();

        $this->assertSame(
            array( 1 => array( 'description' ) ),
            $selector->select( array( 1, 2, 5, 99 ), array( 'title', 'description' ), 'empty' )
        );
        $this->assertSame(
            array(
                1 => array( 'description' ),
                2 => array( 'description' ),
            ),
            $selector->select( array( 1, 2, 5, 99 ), array( 'title', 'description' ), 'failing' )
        );
    }
}
