<?php
/**
 * Tests for PostSettingsController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\REST\PostSettingsController;
use StatuteSeo\Services\PostSeoFields;
use StatuteSeo\Tests\Support\MetaSlashing;
use WP_REST_Request;

/**
 * Covers how the drawer's fields are cleaned and saved for a post.
 *
 * @covers \StatuteSeo\REST\PostSettingsController
 * @covers \StatuteSeo\Services\PostSeoFields
 */
class PostSettingsControllerTest extends TestCase {

    use MetaSlashing;

    /**
     * Set up Brain\Monkey and stub sanitizing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'sanitize_text_field' )->returnArg();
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
     * Run the field sanitizer the controller saves with.
     *
     * @since 1.0.0
     *
     * @param string $key   Meta key.
     * @param mixed  $value Request value.
     *
     * @return mixed The sanitized value.
     */
    private function sanitize( string $key, $value ) {
        $method = new ReflectionMethod( PostSeoFields::class, 'sanitize_field' );
        $method->setAccessible( true );
        return $method->invoke( new PostSeoFields(), $key, $value );
    }

    /**
     * The robots list is saved as a clean list of directives.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_list_is_saved_as_clean_list(): void {
        $this->assertSame(
            array( 'noarchive', 'noindex' ),
            $this->sanitize( '_statute_seo_robots', array( 'noarchive', '', 4, 'noindex', 'noarchive' ) )
        );
    }

    /**
     * A robots value that is not a list is saved as an empty list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_non_list_is_saved_as_empty_list(): void {
        $this->assertSame( array(), $this->sanitize( '_statute_seo_robots', 'noindex' ) );
    }

    /**
     * Text with quotes, backslashes and non-ASCII characters is stored exactly as sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_keeps_backslashes_quotes_and_unicode(): void {
        $meta = array();
        $this->stub_wp_slash();
        Functions\when( 'get_post' )->justReturn( (object) array( 'ID' => 7 ) );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $id, $key, $value ) use ( &$meta ) {
                $meta[ $key ] = self::meta_unslash( $value );
                return true;
            }
        );

        $title   = 'Say \\"hi\\" in C:\\Temp \\u00e9 é';
        $request = new WP_REST_Request();
        $request->set_param( 'id', 7 );
        $request->set_param( 'fields', array( '_statute_seo_title' => $title ) );

        ( new PostSettingsController() )->save_settings( $request );

        $this->assertSame( $title, $meta['_statute_seo_title'] );
    }

    /**
     * The X card type is saved only as one of the card types the drawer offers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_twitter_card_type_is_limited_to_known_types(): void {
        $this->assertSame( 'summary', $this->sanitize( '_statute_seo_twitter_card_type', 'summary' ) );
        $this->assertSame( 'summary_large_image', $this->sanitize( '_statute_seo_twitter_card_type', 'summary_large_image' ) );
        $this->assertSame( '', $this->sanitize( '_statute_seo_twitter_card_type', '<b>app</b>' ) );
    }

    /**
     * The primary category is saved as a term ID.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_primary_category_is_saved_as_term_id(): void {
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );

        $this->assertSame( 12, $this->sanitize( '_statute_seo_primary_term_category', '12' ) );
        $this->assertSame( 0, $this->sanitize( '_statute_seo_primary_term_category', 'news' ) );
    }

    /**
     * The X card type chosen in the drawer is saved to post meta.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_persists_twitter_card_type(): void {
        $meta = array();
        $this->stub_wp_slash();
        Functions\when( 'get_post' )->justReturn( (object) array( 'ID' => 7 ) );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $id, $key, $value ) use ( &$meta ) {
                $meta[ $key ] = self::meta_unslash( $value );
                return true;
            }
        );

        $request = new WP_REST_Request();
        $request->set_param( 'id', 7 );
        $request->set_param( 'fields', array( '_statute_seo_twitter_card_type' => 'summary' ) );

        ( new PostSettingsController() )->save_settings( $request );

        $this->assertSame( 'summary', $meta['_statute_seo_twitter_card_type'] );
    }
}
