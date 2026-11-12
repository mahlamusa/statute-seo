<?php
/**
 * Tests for the Statute Cloud connect return URL validator.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ConnectReturnUrl;

/**
 * Covers which screens the OAuth callback may send the user back to.
 *
 * @covers \StatuteSeo\Cloud\ConnectReturnUrl
 */
class ConnectReturnUrlTest extends TestCase {

    /**
     * Post IDs the current user can edit.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private array $editable = array( 5 );

    /**
     * Set up Brain\Monkey and the WordPress URL helpers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        ConnectReturnUrlStubs::register();
        Functions\when( 'current_user_can' )->alias(
            function ( $capability, $post_id ) {
                return 'edit_post' === $capability && in_array( $post_id, $this->editable, true );
            }
        );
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
     * Validate a URL.
     *
     * @since 1.0.0
     *
     * @param string $url URL to validate.
     *
     * @return string The validated URL.
     */
    private function validate( string $url ): string {
        return ( new ConnectReturnUrl() )->validate( $url );
    }

    /**
     * Admin screens on this site are accepted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_accepts_admin_screens(): void {
        $this->assertSame( 'https://example.test/wp-admin/post.php?post=5&action=edit', $this->validate( 'https://example.test/wp-admin/post.php?post=5&action=edit' ) );
        $this->assertSame( 'https://example.test/wp-admin/upload.php?mode=list', $this->validate( 'https://example.test/wp-admin/upload.php?mode=list' ) );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai', $this->validate( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai' ) );
    }

    /**
     * Arguments left by an earlier connect attempt are dropped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_drops_stale_connect_arguments(): void {
        $this->assertSame(
            'https://example.test/wp-admin/upload.php?mode=grid',
            $this->validate( 'https://example.test/wp-admin/upload.php?mode=grid&cloud_connected=1&cloud_error=boom' )
        );
    }

    /**
     * URLs outside the admin of this site are rejected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rejects_urls_outside_admin(): void {
        $this->assertSame( '', $this->validate( 'https://evil.test/wp-admin/post.php?post=5&action=edit' ) );
        $this->assertSame( '', $this->validate( 'https://example.test/?p=5' ) );
        $this->assertSame( '', $this->validate( 'https://example.test/wp-admin/../wp-login.php' ) );
        $this->assertSame( '', $this->validate( '/wp-admin/upload.php' ) );
        $this->assertSame( '', $this->validate( 'javascript:alert(1)' ) );
        $this->assertSame( '', $this->validate( '' ) );
    }

    /**
     * A post edit screen needs the edit_post capability for that post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rejects_post_the_user_cannot_edit(): void {
        $this->assertSame( '', $this->validate( 'https://example.test/wp-admin/post.php?post=9&action=edit' ) );
        $this->assertSame( '', $this->validate( 'https://example.test/wp-admin/post.php?action=edit' ) );
    }
}
