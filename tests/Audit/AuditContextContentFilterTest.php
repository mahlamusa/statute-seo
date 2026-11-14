<?php
/**
 * Tests that the audit context lets integrations add to the post content.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Frontend\AcfIntegration;
use WP_Post;

/**
 * The audit reads the post content through the `statute_seo_post_content`
 * filter so text stored outside the post body, such as ACF field values,
 * counts in the on-page checks.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\AuditContext
 * @covers \StatuteSeo\Frontend\AcfIntegration
 */
class AuditContextContentFilterTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'get_post_meta' )->justReturn( '' );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Run the audit context content extraction for a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post to read.
     *
     * @return string Extracted content.
     */
    private function extract( WP_Post $post ): string {
        $ctx    = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();
        $method = new ReflectionMethod( AuditContext::class, 'extract_content' );
        $method->setAccessible( true );

        return (string) $method->invoke( $ctx, $post );
    }

    /**
     * The extracted content passes through the post content filter with the post ID.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_content_passes_through_the_post_content_filter(): void {
        $post               = new WP_Post();
        $post->ID           = 12;
        $post->post_content = '<p>Body text</p>';

        Filters\expectApplied( 'statute_seo_post_content' )
            ->once()
            ->with( '<p>Body text</p>', 12 )
            ->andReturn( '<p>Body text</p><p>Field text</p>' );

        $this->assertSame( '<p>Body text</p><p>Field text</p>', $this->extract( $post ) );
    }

    /**
     * The ACF integration adds field text as its own paragraph with no label.
     *
     * Runs in its own process because the ACF function stub would otherwise
     * stay defined and make later module checks see ACF as active.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_acf_integration_appends_field_text_without_label(): void {
        Functions\when( 'esc_html' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_field_objects' )->justReturn(
            array(
                'tagline' => array(
                    'name'  => 'tagline',
                    'type'  => 'text',
                    'value' => 'Hand made in Durban',
                ),
            )
        );

        $content = ( new AcfIntegration() )->filter_content( '<p>Body text</p>', 12 );

        $this->assertSame( "<p>Body text</p>\n<p>Hand made in Durban</p>", $content );
    }
}
