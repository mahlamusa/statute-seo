<?php
/**
 * Base test case for the abilities tests.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\CredentialStore;
use WP_Error;

/**
 * Sets up Brain\Monkey with the WordPress functions the abilities use.
 *
 * Options live in `$options` and transients in `$transients`, so a test
 * reads back what a class saved. The current user is `$user_id` with the
 * capabilities in `$caps`. The AI agent log table is a {@see FakeAbilityLogDb}
 * in `$db`, which also lists the options by prefix.
 *
 * @since 1.0.0
 */
abstract class AbilitiesTestCase extends TestCase {

    /**
     * Stored options, by name.
     *
     * @var array<string, mixed>
     */
    protected array $options = array();

    /**
     * Stored transients, by name.
     *
     * @var array<string, mixed>
     */
    protected array $transients = array();

    /**
     * Current user ID.
     *
     * @var int
     */
    protected int $user_id = 3;

    /**
     * Capabilities the current user holds.
     *
     * @var string[]
     */
    protected array $caps = array( 'read' );

    /**
     * Database stand-in.
     *
     * @var FakeAbilityLogDb
     */
    protected FakeAbilityLogDb $db;

    /**
     * Set up Brain\Monkey and the WordPress function stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options    = array();
        $this->transients = array();
        $this->user_id    = 3;
        $this->caps       = array( 'read' );
        $this->db         = new FakeAbilityLogDb(
            function (): array {
                return array_keys( $this->options );
            }
        );
        $GLOBALS['wpdb']  = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the tests.

        Functions\stubs(
            array(
                '__'             => null,
                'esc_html'       => null,
                'esc_url_raw'    => null,
                'wp_json_encode' => 'json_encode',
            )
        );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ): bool {
                return $thing instanceof WP_Error;
            }
        );
        // The two REST helpers below copy WordPress core, so input is read as core validates it.
        Functions\when( 'rest_sanitize_boolean' )->alias(
            static function ( $value ): bool {
                if ( is_string( $value ) && in_array( strtolower( $value ), array( 'false', '0' ), true ) ) {
                    return false;
                }

                return (bool) $value;
            }
        );
        Functions\when( 'rest_is_integer' )->alias(
            static function ( $value ): bool {
                if ( is_int( $value ) ) {
                    return true;
                }
                if ( is_string( $value ) && preg_match( '/^\s*[+-]?[0-9]+\s*$/', $value ) ) {
                    return true;
                }
                if ( ! is_numeric( $value ) ) {
                    return false;
                }

                return floor( (float) $value ) === (float) $value;
            }
        );
        Functions\when( 'rest_sanitize_value_from_schema' )->alias(
            static function ( $value, $schema ) {
                return self::sanitize_from_schema( $value, $schema );
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'add_option' )->alias(
            function ( $name, $value = '' ) {
                if ( array_key_exists( $name, $this->options ) ) {
                    return false;
                }
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_option' )->alias(
            function ( $name ) {
                if ( ! array_key_exists( $name, $this->options ) ) {
                    return false;
                }
                unset( $this->options[ $name ] );
                return true;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $name ) {
                return $this->transients[ $name ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $name, $value ) {
                $this->transients[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $name ) {
                unset( $this->transients[ $name ] );
                return true;
            }
        );
        Functions\when( 'get_current_user_id' )->alias(
            function (): int {
                return $this->user_id;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ): bool {
                return in_array( $cap, $this->caps, true );
            }
        );
        Functions\when( 'admin_url' )->alias(
            static function ( $path = '' ): string {
                return 'https://example.test/wp-admin/' . $path;
            }
        );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'wp_generate_uuid4' )->alias(
            static function (): string {
                $bytes    = random_bytes( 16 );
                $bytes[6] = chr( ord( $bytes[6] ) & 0x0f | 0x40 );
                $bytes[8] = chr( ord( $bytes[8] ) & 0x3f | 0x80 );

                return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
            }
        );
        Functions\when( 'wp_is_uuid' )->alias(
            static function ( $uuid, $version = null ): bool {
                return 4 === $version && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $uuid );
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

    /**
     * Copy of the WordPress core schema sanitizer for the keywords the ability
     * input schemas use: `type` (one or a list, picked in schema order as core
     * does), `items`, `properties` and `additionalProperties: false`.
     *
     * @param mixed                $value  Value.
     * @param array<string, mixed> $schema Schema.
     *
     * @return mixed Value cast to the schema.
     */
    protected static function sanitize_from_schema( $value, array $schema ) {
        $type = $schema['type'] ?? null;
        if ( is_array( $type ) ) {
            $type = '' === $value && in_array( 'string', $type, true ) ? 'string' : null;
            foreach ( $schema['type'] as $candidate ) {
                $checks = array(
                    'array'   => is_array( $value ) || is_string( $value ),
                    'object'  => is_array( $value ) || is_object( $value ) || '' === $value,
                    'integer' => rest_is_integer( $value ),
                    'number'  => is_numeric( $value ),
                    'boolean' => is_bool( $value ) || in_array( is_string( $value ) ? strtolower( $value ) : $value, array( 'true', 'false', '1', '0', 1, 0 ), true ),
                    'string'  => is_string( $value ),
                    'null'    => null === $value,
                );
                if ( null === $type && ! empty( $checks[ $candidate ] ) ) {
                    $type = $candidate;
                }
            }
        }

        switch ( $type ) {
            case 'array':
                $value = is_scalar( $value ) ? preg_split( '/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY ) : array_values( (array) $value );
                foreach ( $value as $index => $item ) {
                    $value[ $index ] = isset( $schema['items'] ) ? self::sanitize_from_schema( $item, $schema['items'] ) : $item;
                }
                return $value;
            case 'object':
                $value = is_object( $value ) ? (array) $value : ( is_array( $value ) ? $value : array() );
                foreach ( $value as $property => $item ) {
                    if ( isset( $schema['properties'][ $property ] ) ) {
                        $value[ $property ] = self::sanitize_from_schema( $item, $schema['properties'][ $property ] );
                    } elseif ( false === ( $schema['additionalProperties'] ?? null ) ) {
                        unset( $value[ $property ] );
                    }
                }
                return $value;
            case 'null':
                return null;
            case 'integer':
                return (int) $value;
            case 'number':
                return (float) $value;
            case 'boolean':
                return rest_sanitize_boolean( $value );
            case 'string':
                return (string) $value;
        }

        return $value;
    }

    /**
     * Turn modules on, replacing the saved list.
     *
     * @param string[] $slugs Module slugs.
     *
     * @return void
     */
    protected function enable_modules( array $slugs ): void {
        $this->options['statute_seo_settings']['modules']['enabled'] = $slugs;
    }

    /**
     * A Statute Cloud context over a mocked credential store and API client.
     *
     * @param array<string, mixed>|null $account Account response the mocked cloud answers, or null when the site is not connected.
     * @param bool                      $reached Whether the cloud can be reached.
     *
     * @return CloudContext Context.
     */
    protected function cloud( ?array $account, bool $reached = true ): CloudContext {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( null === $account ? null : new Account( 'acc_1', 'a@b.test', 'starter', 'token', 'refresh', 'secret', 4102444800 ) );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( ! $reached );
        $api->shouldReceive( 'get_account' )->andReturn( $account ?? array() );

        return new CloudContext( $store, $api );
    }

    /**
     * An account response with a plan, a balance and prices.
     *
     * @param int $balance Credit balance.
     *
     * @return array<string, mixed> Account response.
     */
    protected function account( int $balance = 500 ): array {
        return array(
            'billing' => array(
                'plan'           => 'starter',
                'credit_balance' => $balance,
            ),
            'pricing' => array(
                'actions'        => array( 'optimize' => 10 ),
                'required_plans' => array( 'cloud_audit' => 'business' ),
                'plan_order'     => array( 'free', 'starter', 'business' ),
            ),
        );
    }
}
