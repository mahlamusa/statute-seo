<?php
/**
 * Tests for the Settings > Social values in TwitterCardOutput.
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
use StatuteSeo\Frontend\TwitterCardOutput;

/**
 * TwitterCardOutput social settings test suite.
 *
 * @covers \StatuteSeo\Frontend\TwitterCardOutput
 */
class TwitterCardOutputTest extends TestCase {

    /**
     * Set up Brain\Monkey and a request that is no particular archive.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        foreach ( array( 'is_singular', 'is_front_page', 'is_category', 'is_tag', 'is_tax', 'is_author' ) as $tag ) {
            Functions\when( $tag )->justReturn( false );
        }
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
     * Build the Twitter Card tags with the given X username setting.
     *
     * @param string $username Twitter (X) username setting.
     *
     * @return array<string, string>
     */
    private function build_tags( string $username ): array {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) use ( $username ) {
                return 'twitter_username' === $key ? $username : $default_value;
            }
        );

        $method = new ReflectionMethod( TwitterCardOutput::class, 'build_twitter_tags' );
        $method->setAccessible( true );

        return $method->invoke( new TwitterCardOutput() );
    }

    /**
     * The X username is output as twitter:site with one leading @.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_username_is_output_as_twitter_site(): void {
        $this->assertSame( '@nimbly', $this->build_tags( 'nimbly' )['twitter:site'] );
    }

    /**
     * A username saved with its @ does not get a second one.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_username_with_at_sign_is_not_doubled(): void {
        $this->assertSame( '@nimbly', $this->build_tags( '@nimbly' )['twitter:site'] );
    }

    /**
     * No twitter:site tag is built without a username.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_no_username_no_twitter_site(): void {
        $this->assertArrayNotHasKey( 'twitter:site', $this->build_tags( '' ) );
    }

    /**
     * A profile URL saved as the username is reduced to its handle.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_profile_url_is_reduced_to_handle(): void {
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

        $this->assertSame( '@nimbly', $this->build_tags( 'https://x.com/nimbly' )['twitter:site'] );
    }

    /**
     * A value that is not a valid X handle is not output.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_invalid_username_no_twitter_site(): void {
        $this->assertArrayNotHasKey( 'twitter:site', $this->build_tags( 'nimbly mail' ) );
    }
}
