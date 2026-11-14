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
    private function directives( array $titles ): array {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) use ( $titles ) {
                return 'titles' === $group && isset( $titles[ $key ] ) ? $titles[ $key ] : $default_value;
            }
        );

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
}
