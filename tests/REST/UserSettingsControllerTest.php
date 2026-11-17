<?php
/**
 * Tests for UserSettingsController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\UserSettingsController;
use StatuteSeo\Tests\Support\MetaSlashing;
use WP_REST_Request;

/**
 * Covers how the drawer's robots directives are read and saved for a user.
 *
 * @covers \StatuteSeo\REST\UserSettingsController
 */
class UserSettingsControllerTest extends TestCase {

    use MetaSlashing;

    /**
     * Stored meta keyed by meta key.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and meta stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();
        $this->stub_wp_slash();

        Functions\when( 'get_user_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_user_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $key ] = self::meta_unslash( $value );
                return true;
            }
        );

        Functions\when( 'get_userdata' )->justReturn( (object) array( 'display_name' => 'Ann' ) );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ann/' );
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
     * Build a save request for user 5.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $fields Drawer fields.
     *
     * @return WP_REST_Request The request.
     */
    private function save_request( array $fields ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'id', 5 );
        $request->set_param( 'fields', $fields );
        return $request;
    }

    /**
     * Saving the drawer's robots list stores it as the robots meta.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_stores_robots_list(): void {
        $response = ( new UserSettingsController() )->save_settings(
            $this->save_request( array( '_statute_seo_robots' => array( 'noarchive', 'noindex', '' ) ) )
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'noarchive', 'noindex' ), $this->meta['_statute_seo_robots'] );
    }

    /**
     * Unticking every directive stores an empty list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_with_empty_robots_list_clears_directives(): void {
        $this->meta['_statute_seo_robots'] = array( 'noindex' );

        ( new UserSettingsController() )->save_settings( $this->save_request( array( '_statute_seo_robots' => array() ) ) );

        $this->assertSame( array(), $this->meta['_statute_seo_robots'] );
    }

    /**
     * Saving other fields leaves the robots meta alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_without_robots_leaves_robots_meta_alone(): void {
        ( new UserSettingsController() )->save_settings( $this->save_request( array( '_statute_seo_title' => 'Hello' ) ) );

        $this->assertArrayNotHasKey( '_statute_seo_robots', $this->meta );
    }

    /**
     * The drawer reads the stored robots list, and an empty list when none is stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_returns_robots_list(): void {
        $request = new WP_REST_Request();
        $request->set_param( 'id', 5 );
        $controller = new UserSettingsController();

        $this->assertSame( array(), $controller->get_settings( $request )->get_data()['fields']['_statute_seo_robots'] );

        $this->meta['_statute_seo_robots'] = array( 'nofollow' );
        $this->assertSame( array( 'nofollow' ), $controller->get_settings( $request )->get_data()['fields']['_statute_seo_robots'] );
    }

    /**
     * The author canonical URL set in the drawer is saved and read back.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_canonical_url_round_trips(): void {
        $controller = new UserSettingsController();
        $controller->save_settings( $this->save_request( array( '_statute_seo_canonical_url' => 'https://example.test/about-ann/' ) ) );

        $this->assertSame( 'https://example.test/about-ann/', $this->meta['_statute_seo_canonical_url'] );

        $request = new WP_REST_Request();
        $request->set_param( 'id', 5 );
        $this->assertSame(
            'https://example.test/about-ann/',
            $controller->get_settings( $request )->get_data()['fields']['_statute_seo_canonical_url']
        );
    }

    /**
     * Text with quotes, backslashes and non-ASCII characters is stored exactly as sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_keeps_backslashes_quotes_and_unicode(): void {
        $title = 'Say \\"hi\\" in C:\\Temp \\u00e9 é';

        ( new UserSettingsController() )->save_settings( $this->save_request( array( '_statute_seo_title' => $title ) ) );

        $this->assertSame( $title, $this->meta['_statute_seo_title'] );
    }
}
