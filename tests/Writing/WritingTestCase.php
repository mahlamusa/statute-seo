<?php
/**
 * Base test case for the Content AI writing tests.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * Sets up Brain\Monkey with the WordPress functions the writing classes use.
 *
 * Options live in `$options` and user meta in `$user_meta`, so a test reads
 * back what a class saved.
 *
 * @since 1.0.0
 */
abstract class WritingTestCase extends TestCase {

    /**
     * Stored options, by name.
     *
     * @var array<string, mixed>
     */
    protected array $options = array();

    /**
     * Autoload flag each option was last saved with.
     *
     * @var array<string, mixed>
     */
    protected array $autoload = array();

    /**
     * Stored user meta, by user ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $user_meta = array();

    /**
     * Capabilities the current user holds.
     *
     * @var string[]
     */
    protected array $caps = array();

    /**
     * Set up Brain\Monkey and the WordPress function stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options   = array();
        $this->autoload  = array();
        $this->caps      = array();
        $this->user_meta = array();

        Functions\stubs(
            array(
                '__'                      => null,
                '_n'                      => static function ( $single, $plural, $number ) {
                    return 1 === (int) $number ? $single : $plural;
                },
                'sanitize_text_field'     => static function ( $value ) {
                    return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stub.
                },
                'sanitize_textarea_field' => static function ( $value ) {
                    return trim( strip_tags( (string) $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stub.
                },
                'sanitize_key'            => static function ( $value ) {
                    return strtolower( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $value ) );
                },
                'wp_kses_post'            => static function ( $value ) {
                    return (string) preg_replace( '#<script\b.*?</script>#is', '', (string) $value );
                },
                'esc_url_raw'             => static function ( $value ) {
                    return 0 === strpos( (string) $value, 'http' ) ? (string) $value : '';
                },
                'wp_json_encode'          => 'json_encode',
                'wp_parse_url'            => 'parse_url',
            )
        );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ): bool {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value, $autoload = null ) {
                $this->options[ $name ]  = $value;
                $this->autoload[ $name ] = $autoload;
                return true;
            }
        );
        Functions\when( 'get_user_meta' )->alias(
            function ( $user_id, $key = '' ) {
                return $this->user_meta[ $user_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_user_meta' )->alias(
            function ( $user_id, $key, $value ) {
                $this->user_meta[ $user_id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_user_meta' )->alias(
            function ( $user_id, $key ) {
                unset( $this->user_meta[ $user_id ][ $key ] );
                return true;
            }
        );
        Functions\when( 'wp_generate_uuid4' )->alias(
            static function () {
                static $count = 0;
                return 'voice-' . ( ++$count );
            }
        );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ): bool {
                return in_array( $cap, $this->caps, true );
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }
}
