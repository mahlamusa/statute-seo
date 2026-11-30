<?php
/**
 * Tests for SchemaPreview.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use StatuteSeo\Frontend\SchemaOutput;
use StatuteSeo\Frontend\SchemaPreview;
use WP_Post;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * The graph is built with the main query pointing at the post, and the main
 * query is put back afterwards, even when building fails.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\SchemaPreview
 */
class SchemaPreviewTest extends TestCase {

    /**
     * Globals before the test.
     *
     * @var array<string, mixed>
     */
    private array $saved = array();

    /**
     * Set up Brain Monkey and remember the globals.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        foreach ( array( 'wp_query', 'wp_the_query', 'post' ) as $name ) {
            $this->saved[ $name ] = $GLOBALS[ $name ] ?? null;
            $GLOBALS[ $name ]     = 'before'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Marks the globals the preview must put back.
        }
    }

    /**
     * Restore the globals and tear down Brain Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        foreach ( $this->saved as $name => $value ) {
            $GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global.
        }
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A post.
     *
     * @param string $type Post type.
     *
     * @return WP_Post Post.
     */
    private function post( string $type ): WP_Post {
        $post            = new WP_Post();
        $post->ID        = 5;
        $post->post_type = $type;

        return $post;
    }

    /**
     * The graph is built against the post's own query and wrapped as printed.
     *
     * @return void
     */
    public function test_builds_the_graph_for_the_post(): void {
        $post   = $this->post( 'page' );
        $output = Mockery::mock( SchemaOutput::class );
        $output->shouldReceive( 'build_graph' )->once()->andReturnUsing(
            function () use ( $post ): array {
                $this->assertSame( $post, $GLOBALS['wp_query']->queried_object );
                $this->assertSame( $GLOBALS['wp_query'], $GLOBALS['wp_the_query'] );
                $this->assertSame( array( 'page_id' => 5 ), $GLOBALS['wp_query']->query_vars );
                $this->assertSame( $post, $GLOBALS['post'] );

                return array( 3 => array( '@type' => 'WebPage' ) );
            }
        );

        $json_ld = ( new SchemaPreview( $output ) )->of( $post );

        $this->assertSame(
            array(
                '@context' => 'https://schema.org',
                '@graph'   => array( array( '@type' => 'WebPage' ) ),
            ),
            $json_ld
        );
        $this->assertSame( 'before', $GLOBALS['wp_query'] );
        $this->assertSame( 'before', $GLOBALS['post'] );
    }

    /**
     * A post of another type is queried by ID and type, and the globals come back when building throws.
     *
     * @return void
     */
    public function test_restores_the_query_when_building_fails(): void {
        $output = Mockery::mock( SchemaOutput::class );
        $output->shouldReceive( 'build_graph' )->once()->andReturnUsing(
            function (): array {
                $this->assertSame(
                    array(
                        'p'         => 5,
                        'post_type' => 'product',
                    ),
                    $GLOBALS['wp_query']->query_vars
                );
                throw new RuntimeException( 'broken' );
            }
        );

        try {
            ( new SchemaPreview( $output ) )->of( $this->post( 'product' ) );
            $this->fail( 'The exception should reach the caller.' );
        } catch ( RuntimeException $exception ) {
            $this->assertSame( 'broken', $exception->getMessage() );
        }
        $this->assertSame( 'before', $GLOBALS['wp_the_query'] );
    }
}
