<?php
/**
 * Tests for the Licensio KB FAQPage schema.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\LicensioKbFaqReader;
use StatuteSeo\Frontend\LicensioKbFaqSchema;
use WP_Post;

/**
 * The FAQPage node joins the graph of a knowledge base article whose FAQ
 * blocks list answered questions, once per page, and only there.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LicensioKbFaqSchema
 * @covers \StatuteSeo\Frontend\LicensioKb
 */
class LicensioKbFaqSchemaTest extends TestCase {

    /**
     * Set up Brain Monkey and a knowledge base article request with the schema on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, true );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( '__' )->returnArg();
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/kb/install/' );
        Functions\when( 'get_queried_object' )->justReturn( $this->post( LicensioKb::POST_TYPE ) );
    }

    /**
     * Tear down Brain Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, null );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build a post.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type.
     *
     * @return WP_Post
     */
    private function post( string $post_type ): WP_Post {
        $post            = new WP_Post();
        $post->ID        = 9;
        $post->post_type = $post_type;
        return $post;
    }

    /**
     * Schema builder with a reader that finds the given pairs.
     *
     * @since 1.0.0
     *
     * @param array<int, array{question: string, answer: string}> $pairs Pairs.
     *
     * @return LicensioKbFaqSchema
     */
    private function schema( array $pairs ): LicensioKbFaqSchema {
        $reader = Mockery::mock( LicensioKbFaqReader::class );
        $reader->shouldReceive( 'read' )->andReturn( $pairs );
        return new LicensioKbFaqSchema( $reader );
    }

    /**
     * Two answered questions make one FAQPage node.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_faq_page(): void {
        $graph = $this->schema(
            array(
                array(
                    'question' => 'Q1?',
                    'answer'   => 'A1.',
                ),
                array(
                    'question' => 'Q2?',
                    'answer'   => 'A2.',
                ),
            )
        )->add_schema_graph( array( array( '@type' => 'WebPage' ) ) );

        $this->assertCount( 2, $graph );
        $this->assertSame(
            array(
                '@type'      => 'FAQPage',
                '@id'        => 'https://example.test/kb/install/#faq',
                'mainEntity' => array(
                    array(
                        '@type'          => 'Question',
                        'name'           => 'Q1?',
                        'acceptedAnswer' => array(
                            '@type' => 'Answer',
                            'text'  => 'A1.',
                        ),
                    ),
                    array(
                        '@type'          => 'Question',
                        'name'           => 'Q2?',
                        'acceptedAnswer' => array(
                            '@type' => 'Answer',
                            'text'  => 'A2.',
                        ),
                    ),
                ),
            ),
            $graph[1]
        );
    }

    /**
     * No pairs, no node.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_pairs_adds_nothing(): void {
        $this->assertSame( array(), $this->schema( array() )->add_schema_graph( array() ) );
    }

    /**
     * A graph that already holds a FAQPage gets no second one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_when_graph_has_faq_page(): void {
        $graph = array( array( '@type' => 'FAQPage' ) );
        $pairs = array(
            array(
                'question' => 'Q?',
                'answer'   => 'A.',
            ),
        );

        $this->assertSame( $graph, $this->schema( $pairs )->add_schema_graph( $graph ) );
    }

    /**
     * Posts of other types are left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_post_types_add_nothing(): void {
        Functions\when( 'is_singular' )->alias(
            static function ( $post_type = '' ) {
                return 'post' === $post_type || '' === $post_type;
            }
        );
        Functions\when( 'get_queried_object' )->justReturn( $this->post( 'post' ) );
        $pairs = array(
            array(
                'question' => 'Q?',
                'answer'   => 'A.',
            ),
        );

        $this->assertSame( array(), $this->schema( $pairs )->add_schema_graph( array() ) );
    }

    /**
     * The module wires the breadcrumb and FAQPage filters.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_registers_filters(): void {
        ( new LicensioKb() )->register_hooks();

        $this->assertNotFalse( has_filter( 'statute_seo_breadcrumbs_items', 'StatuteSeo\Frontend\LicensioKbBreadcrumbs->filter_items()' ) );
        $this->assertSame( 15, has_filter( 'statute_seo_schema_graph', 'StatuteSeo\Frontend\LicensioKbFaqSchema->add_schema_graph()' ) );
    }
}
