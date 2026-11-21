<?php
/**
 * Tests for the BreadcrumbList schema and the Breadcrumbs setting.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Frontend\SchemaOutput;

/**
 * The BreadcrumbList schema follows the Breadcrumbs setting, so it is not
 * printed for a trail the site does not show.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\SchemaOutput
 */
class BreadcrumbSchemaTest extends TestCase {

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
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 7 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build the BreadcrumbList with the Breadcrumbs setting on or off.
     *
     * @since 1.0.0
     *
     * @param bool   $enabled    Breadcrumbs setting.
     * @param string $search_url URL of the current search results page.
     * @param string $last_url   URL of the last trail item.
     *
     * @return array<string, mixed> BreadcrumbList entity, or an empty array.
     */
    private function breadcrumb_schema( bool $enabled, string $search_url = '', string $last_url = 'https://example.test/post/' ): array {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) use ( $enabled ) {
                return 'breadcrumbs' === $key ? $enabled : $default_value;
            }
        );

        $breadcrumbs = Mockery::mock( 'alias:\StatuteSeo\Frontend\Breadcrumbs' );
        $breadcrumbs->shouldReceive( 'build_items' )->times( $enabled ? 1 : 0 )->andReturn(
            array(
                array(
                    'name' => 'Home',
                    'url'  => 'https://example.test/',
                ),
                array(
                    'name' => 'Post',
                    'url'  => $last_url,
                ),
            )
        );

        $breadcrumbs->shouldReceive( 'get_search_url' )->andReturn( $search_url );

        $method = new ReflectionMethod( SchemaOutput::class, 'get_breadcrumb_schema' );
        $method->setAccessible( true );

        return $method->invoke( new SchemaOutput() );
    }

    /**
     * With breadcrumbs on, the BreadcrumbList lists the trail.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_breadcrumb_list_is_built_when_breadcrumbs_are_on(): void {
        $schema = $this->breadcrumb_schema( true );

        $this->assertSame( 'BreadcrumbList', $schema['@type'] );
        $this->assertCount( 2, $schema['itemListElement'] );
    }

    /**
     * With breadcrumbs off, there is no BreadcrumbList.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_breadcrumb_list_when_breadcrumbs_are_off(): void {
        $this->assertSame( array(), $this->breadcrumb_schema( false ) );
    }

    /**
     * The BreadcrumbList id names the post on a singular page.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_breadcrumb_list_id_names_the_post(): void {
        $schema = $this->breadcrumb_schema( true );

        $this->assertSame( 'https://example.test/post/#breadcrumb', $schema['@id'] );
    }

    /**
     * The BreadcrumbList id names the search results page, not the home page or the searched archive.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_search_breadcrumb_list_id_names_the_search_page(): void {
        Functions\when( 'is_search' )->justReturn( true );

        $search_url = 'https://example.test/search/term/?post_type=licensio_article';
        $schema     = $this->breadcrumb_schema( true, $search_url, $search_url );

        $this->assertSame( 'https://example.test/search/term/?post_type=licensio_article#breadcrumb', $schema['@id'] );
    }

    /**
     * A search whose trail does not end at the search crumb keeps the page URL in its id.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_search_not_in_the_trail_keeps_the_page_id(): void {
        Functions\when( 'is_search' )->justReturn( true );

        $schema = $this->breadcrumb_schema( true, 'https://example.test/search/term/' );

        $this->assertSame( 'https://example.test/post/#breadcrumb', $schema['@id'] );
    }
}
