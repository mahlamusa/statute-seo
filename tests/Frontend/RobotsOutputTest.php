<?php
/**
 * Tests for the robots directives RobotsOutput builds.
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
use StatuteSeo\Frontend\RobotsOutput;

/**
 * RobotsOutput homepage robots test suite.
 *
 * @covers \StatuteSeo\Frontend\RobotsOutput
 */
class RobotsOutputTest extends TestCase {

    /**
     * Set up Brain\Monkey and a front page request.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'is_front_page' )->justReturn( true );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'is_paged' )->justReturn( false );
        Functions\when( 'is_404' )->justReturn( false );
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
     * Build the front page robots directives with the given Titles & Meta values.
     *
     * @param array<string, mixed> $titles Titles & Meta settings.
     *
     * @return array<int, string> Robots directives.
     */
    /**
     * Mock the Settings class with the given titles options
     *
     * @since 1.0.0
     *
     * @param array $titles Titles settings keyed by option name.
     *
     * @return void
     */
    private function mock_settings( array $titles ): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) use ( $titles ) {
                return 'titles' === $group && isset( $titles[ $key ] ) ? $titles[ $key ] : $default_value;
            }
        );
    }

    /**
     * Run get_robots_directives() with the given titles options
     *
     * @since 1.0.0
     *
     * @param array $titles Titles settings keyed by option name.
     *
     * @return array Robots directive names.
     */
    private function directives( array $titles ): array {
        $this->mock_settings( $titles );

        $method = new ReflectionMethod( RobotsOutput::class, 'get_robots_directives' );
        $method->setAccessible( true );

        return $method->invoke( new RobotsOutput() );
    }

    /**
     * Homepage robots replace the global robots setting on the front page.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_homepage_robots_override_global_robots(): void {
        $directives = $this->directives(
            array(
                'robots_global'            => 'index, follow',
                'homepage_robots'          => array( 'noindex', 'nofollow' ),
                'advanced_robots_global'   => array( 'max-snippet:-1' ),
                'homepage_advanced_robots' => array( 'max-image-preview:large' ),
            )
        );

        $this->assertSame( array( 'max-snippet:-1', 'noindex', 'nofollow', 'max-image-preview:large' ), $directives );
    }

    /**
     * Without homepage robots the front page uses the global robots setting.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_front_page_without_homepage_robots_uses_global_robots(): void {
        $directives = $this->directives( array( 'robots_global' => 'index, follow' ) );

        $this->assertSame( array( 'index', 'follow' ), $directives );
    }

    /**
     * Stub the conditional tags for a non-front, non-singular request
     *
     * @since 1.0.0
     *
     * @param bool $is_404    Whether the request is a not-found page.
     * @param bool $is_search Whether the request is a search results page.
     *
     * @return void
     */
    private function stub_archive_context( bool $is_404, bool $is_search ): void {
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( false );
        Functions\when( 'is_tag' )->justReturn( false );
        Functions\when( 'is_tax' )->justReturn( false );
        Functions\when( 'is_author' )->justReturn( false );
        Functions\when( 'is_404' )->justReturn( $is_404 );
        Functions\when( 'is_search' )->justReturn( $is_search );
    }

    /**
     * A not-found page is noindex and drops the global index
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_not_found_page_is_noindex_without_index(): void {
        $this->stub_archive_context( true, false );

        $directives = $this->directives( array( 'robots_global' => 'index, follow' ) );

        $this->assertSame( array( 'follow', 'noindex' ), $directives );
    }

    /**
     * Search results noindex drops the global index
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_search_noindex_drops_global_index(): void {
        $this->stub_archive_context( false, true );

        $directives = $this->directives( array( 'robots_global' => 'index, follow' ) );

        $this->assertSame( array( 'follow', 'noindex' ), $directives );
    }

    /**
     * A knowledge base article's own robots replace the global index
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_knowledge_base_article_robots_apply(): void {
        $this->stub_archive_context( false, false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_post_type' )->justReturn( 'licensio_article' );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) {
                return '_statute_seo_robots' === $key ? array( 'noindex' ) : '';
            }
        );

        $directives = $this->directives( array( 'robots_global' => 'index, follow' ) );

        $this->assertSame( array( 'follow', 'noindex' ), $directives );
    }

    /**
     * A noindex added by core drops the global index in wp_robots
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_core_noindex_drops_global_index_in_wp_robots(): void {
        $this->stub_archive_context( false, false );
        $this->mock_settings( array( 'robots_global' => 'index, follow' ) );

        $robots = ( new RobotsOutput() )->filter_wp_robots(
            array(
                'noindex'           => true,
                'follow'            => true,
                'max-image-preview' => 'large',
            )
        );

        $this->assertSame(
            array(
                'noindex'           => true,
                'follow'            => true,
                'max-image-preview' => 'large',
            ),
            $robots
        );
    }

    /**
     * A nofollow setting drops the follow added by core
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_nofollow_drops_core_follow_in_wp_robots(): void {
        $this->stub_archive_context( false, false );
        $this->mock_settings( array( 'robots_global' => 'index, nofollow' ) );

        $robots = ( new RobotsOutput() )->filter_wp_robots( array( 'follow' => true ) );

        $this->assertSame(
            array(
                'index'    => true,
                'nofollow' => true,
            ),
            $robots
        );
    }
}
