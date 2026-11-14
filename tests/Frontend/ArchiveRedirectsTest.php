<?php
/**
 * Tests for ArchiveRedirects.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\ArchiveRedirects;

/**
 * ArchiveRedirects test suite.
 *
 * @covers \StatuteSeo\Frontend\ArchiveRedirects
 */
class ArchiveRedirectsTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'home_url' )->justReturn( 'https://example.com/' );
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
     * Stub the request type and the archive settings.
     *
     * @param bool $is_author       Whether the request is an author archive.
     * @param bool $is_date         Whether the request is a date archive.
     * @param bool $author_disabled Whether author archives are disabled.
     * @param bool $date_disabled   Whether date archives are disabled.
     *
     * @return void
     */
    private function stub_request( bool $is_author, bool $is_date, bool $author_disabled, bool $date_disabled ): void {
        Functions\when( 'is_author' )->justReturn( $is_author );
        Functions\when( 'is_date' )->justReturn( $is_date );

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key ) use ( $author_disabled, $date_disabled ) {
                if ( 'disable_author_archives' === $key ) {
                    return $author_disabled;
                }
                return 'disable_date_archives' === $key ? $date_disabled : false;
            }
        );
    }

    /**
     * A disabled author archive redirects to the homepage.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_disabled_author_archive_redirects_home(): void {
        $this->stub_request( true, false, true, false );

        $this->assertSame( 'https://example.com/', ( new ArchiveRedirects() )->get_redirect_target() );
    }

    /**
     * A disabled date archive redirects to the homepage.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_disabled_date_archive_redirects_home(): void {
        $this->stub_request( false, true, false, true );

        $this->assertSame( 'https://example.com/', ( new ArchiveRedirects() )->get_redirect_target() );
    }

    /**
     * Enabled archives and other requests are left alone.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_enabled_archives_do_not_redirect(): void {
        $this->stub_request( true, true, false, false );

        $this->assertSame( '', ( new ArchiveRedirects() )->get_redirect_target() );
    }

    /**
     * Disabling one archive type does not redirect the other.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_disabled_date_archives_leave_author_archives(): void {
        $this->stub_request( true, false, false, true );

        $this->assertSame( '', ( new ArchiveRedirects() )->get_redirect_target() );
    }
}
