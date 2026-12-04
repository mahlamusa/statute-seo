<?php
/**
 * Unit tests for the RedirectionService extension filters and columns.
 *
 * Covers the statute_seo_redirect_match / statute_seo_redirect_pre_process
 * extension points consumed by Statute SEO Pro, plus persistence of the
 * is_regex / conditions / group_id columns.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RedirectionService;
use WP_Error;

/**
 * Unit tests for the RedirectionService extension surface.
 *
 * @covers \StatuteSeo\Services\RedirectionService
 *
 * @since 1.0.0
 */
class RedirectionServiceExtensionTest extends TestCase {

    /**
     * Set up Brain Monkey before each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'wp_validate_boolean' )->alias(
            static function ( $value ): bool {
                return is_string( $value ) && 'false' === strtolower( $value ) ? false : (bool) $value;
            }
        );
        Functions\when( '__' )->returnArg( 1 );
        Functions\when( 'esc_url_raw' )->returnArg( 1 );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

        $wpdb             = Mockery::mock();
        $wpdb->prefix     = 'wp_';
        $wpdb->last_error = '';
        $wpdb->insert_id  = 0;
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $query ) {
                return $query;
            }
        );
        // The table exists and has no rule with the source URL being created.
        $wpdb->shouldReceive( 'get_var' )->andReturnUsing(
            static function ( $query ) {
                return 0 === strpos( (string) $query, 'SELECT 1 ' ) ? null : 'wp_statute_seo_redirections';
            }
        );

        $GLOBALS['wpdb'] = $wpdb;
    }

    /**
     * Tear down Brain Monkey after each test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * Prime the $wpdb mock with the active redirect list and build a service.
     *
     * @since 1.0.0
     *
     * @param array $rows Active redirect rows.
     *
     * @return RedirectionService Service ready for find_match() calls.
     */
    private function service_with_redirects( array $rows ): RedirectionService {
        $GLOBALS['wpdb']->shouldReceive( 'get_results' )->andReturn( $rows );

        return new RedirectionService();
    }

    /**
     * The match filter receives null, the URI and the full list when no exact rule matched.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_match_filter_declares_match_when_no_exact_rule_applies(): void {
        $regex_row = array(
            'id'          => 5,
            'source_url'  => '/old-blog/(.*)',
            'target_url'  => '/blog/$1',
            'header_code' => 301,
            'status'      => 'active',
            'position'    => 0,
            'is_regex'    => 1,
            'conditions'  => null,
            'group_id'    => null,
        );

        $service = $this->service_with_redirects( array( $regex_row ) );

        Filters\expectApplied( 'statute_seo_redirect_match' )
            ->once()
            ->with( null, '/old-blog/hello', array( $regex_row ) )
            ->andReturn( $regex_row );

        $this->assertSame( $regex_row, $service->find_match( '/old-blog/hello' ) );
    }

    /**
     * A non-array match-filter result keeps the "no match" verdict.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_match_filter_non_array_result_becomes_null(): void {
        $service = $this->service_with_redirects(
            array(
                array(
                    'id'          => 1,
                    'source_url'  => '/exact',
                    'target_url'  => '/target',
                    'header_code' => 301,
                    'status'      => 'active',
                    'position'    => 0,
                    'is_regex'    => 0,
                    'conditions'  => null,
                    'group_id'    => null,
                ),
            )
        );

        Filters\expectApplied( 'statute_seo_redirect_match' )
            ->once()
            ->andReturn( 'garbage' );

        $this->assertNull( $service->find_match( '/nothing-here' ) );
    }

    /**
     * The pre-process filter vetoes an exact match and matching continues.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pre_process_filter_vetoes_exact_match_and_falls_through(): void {
        $vetoed = array(
            'id'          => 1,
            'source_url'  => '/blocked',
            'target_url'  => '/a',
            'header_code' => 301,
            'status'      => 'active',
            'position'    => 0,
            'is_regex'    => 0,
            'conditions'  => '{"device":"mobile"}',
            'group_id'    => null,
        );
        $winner = array(
            'id'          => 2,
            'source_url'  => '/blocked',
            'target_url'  => '/b',
            'header_code' => 302,
            'status'      => 'active',
            'position'    => 1,
            'is_regex'    => 0,
            'conditions'  => null,
            'group_id'    => null,
        );

        $service = $this->service_with_redirects( array( $vetoed, $winner ) );

        Filters\expectApplied( 'statute_seo_redirect_pre_process' )
            ->once()
            ->with( $vetoed, '/blocked' )
            ->andReturn( null );

        Filters\expectApplied( 'statute_seo_redirect_pre_process' )
            ->once()
            ->with( $winner, '/blocked' )
            ->andReturn( $winner );

        // No exact match survives on the first candidate, so the match
        // filter fires with the surviving pre-processed row.
        Filters\expectApplied( 'statute_seo_redirect_match' )
            ->once()
            ->with( $winner, '/blocked', array( $vetoed, $winner ) )
            ->andReturn( $winner );

        $this->assertSame( $winner, $service->find_match( '/blocked' ) );
    }

    /**
     * When every exact candidate is vetoed the final result is null.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_all_exact_matches_vetoed_yields_null(): void {
        $row = array(
            'id'          => 1,
            'source_url'  => '/mobile-only',
            'target_url'  => '/a',
            'header_code' => 301,
            'status'      => 'active',
            'position'    => 0,
            'is_regex'    => 0,
            'conditions'  => '{"device":"mobile"}',
            'group_id'    => null,
        );

        $service = $this->service_with_redirects( array( $row ) );

        Filters\expectApplied( 'statute_seo_redirect_pre_process' )
            ->once()
            ->with( $row, '/mobile-only' )
            ->andReturn( null );

        Filters\expectApplied( 'statute_seo_redirect_match' )
            ->once()
            ->with( null, '/mobile-only', array( $row ) )
            ->andReturn( null );

        $this->assertNull( $service->find_match( '/mobile-only' ) );
    }

    /**
     * The create() method persists is_regex, conditions and group_id.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_persists_extension_columns(): void {
        $wpdb = $GLOBALS['wpdb'];

        $wpdb->insert_id = 123;

        $wpdb->shouldReceive( 'insert' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return 1 === $data['is_regex']
                            && '{"device":"mobile"}' === $data['conditions']
                            && 42 === $data['group_id']
                            && '/old-blog/(.*)' === $data['source_url'];
                    }
                ),
                array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%d' )
            )
            ->andReturn( 1 );

        $service = new RedirectionService();

        $result = $service->create(
            array(
                'source_url'  => '/old-blog/(.*)',
                'target_url'  => '/blog',
                'header_code' => 301,
                'is_regex'    => true,
                'conditions'  => array( 'device' => 'mobile' ),
                'group_id'    => 42,
            )
        );

        $this->assertSame( 123, $result );
    }

    /**
     * The create() method defaults the extension columns when they are absent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_defaults_extension_columns(): void {
        $wpdb = $GLOBALS['wpdb'];

        $wpdb->shouldReceive( 'insert' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return 0 === $data['is_regex']
                            && null === $data['conditions']
                            && null === $data['group_id'];
                    }
                ),
                Mockery::any()
            )
            ->andReturn( 1 );

        $service = new RedirectionService();

        $result = $service->create(
            array(
                'source_url'  => '/plain',
                'target_url'  => '/target',
                'header_code' => 301,
            )
        );

        $this->assertNotInstanceOf( WP_Error::class, $result );
    }

    /**
     * The update() method writes extension columns and clears the group with 0.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_persists_extension_columns(): void {
        $wpdb = $GLOBALS['wpdb'];

        Functions\when( 'current_time' )->justReturn( '2026-11-10 00:00:00' );

        $wpdb->shouldReceive( 'update' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return 1 === $data['is_regex']
                            && '{"logged_in":true}' === $data['conditions']
                            && null === $data['group_id']
                            && isset( $data['updated_at'] );
                    }
                ),
                array( 'id' => 7 ),
                Mockery::any(),
                array( '%d' )
            )
            ->andReturn( 1 );

        $service = new RedirectionService();

        $result = $service->update(
            7,
            array(
                'is_regex'   => 1,
                'conditions' => array( 'logged_in' => true ),
                'group_id'   => 0,
            )
        );

        $this->assertTrue( $result );
    }

    /**
     * The update() method clears stored conditions and the group when they are sent as null.
     *
     * The edit form sends null for "no conditions" and "no group", so a null
     * value must write NULL instead of being skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_clears_conditions_and_group_sent_as_null(): void {
        $wpdb = $GLOBALS['wpdb'];

        Functions\when( 'current_time' )->justReturn( '2026-11-10 00:00:00' );

        $wpdb->shouldReceive( 'update' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return array_key_exists( 'conditions', $data )
                            && null === $data['conditions']
                            && array_key_exists( 'group_id', $data )
                            && null === $data['group_id'];
                    }
                ),
                array( 'id' => 7 ),
                Mockery::any(),
                array( '%d' )
            )
            ->andReturn( 1 );

        $service = new RedirectionService();

        $result = $service->update(
            7,
            array(
                'conditions' => null,
                'group_id'   => null,
            )
        );

        $this->assertTrue( $result );
    }

    /**
     * The update() method rejects a conditions payload that is not a JSON object or array.
     *
     * Storing nothing instead would turn a conditional redirect into an
     * unconditional one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_rejects_invalid_conditions(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'update' );

        $service = new RedirectionService();

        $result = $service->update( 7, array( 'conditions' => '{not json' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'invalid_conditions', $result->get_error_code() );
    }

    /**
     * The create() method rejects an oversized conditions payload instead of truncating it.
     *
     * A truncated JSON string would no longer decode.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_rejects_oversized_conditions(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'insert' );

        $service = new RedirectionService();

        $result = $service->create(
            array(
                'source_url'  => '/plain',
                'target_url'  => '/target',
                'header_code' => 301,
                'conditions'  => array( 'referrer' => str_repeat( 'a', 10001 ) ),
            )
        );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'invalid_conditions', $result->get_error_code() );
    }

    /**
     * The create() method stores no conditions for an empty object, reads a
     * string false as not regex, and drops a negative group.
     *
     * Statute SEO Pro blocks a redirect whose conditions are not a non-empty
     * key/value object, so an empty object must not be stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_create_normalizes_empty_conditions_string_boolean_and_negative_group(): void {
        $GLOBALS['wpdb']->shouldReceive( 'insert' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return 0 === $data['is_regex']
                            && null === $data['conditions']
                            && null === $data['group_id'];
                    }
                ),
                Mockery::any()
            )
            ->andReturn( 1 );

        $service = new RedirectionService();

        $result = $service->create(
            array(
                'source_url'  => '/plain',
                'target_url'  => '/target',
                'header_code' => 301,
                'is_regex'    => 'false',
                'conditions'  => '{}',
                'group_id'    => -5,
            )
        );

        $this->assertNotInstanceOf( WP_Error::class, $result );
    }

    /**
     * The update() method rejects conditions given as a JSON list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_rejects_list_conditions(): void {
        $GLOBALS['wpdb']->shouldNotReceive( 'update' );

        $service = new RedirectionService();

        $result = $service->update( 7, array( 'conditions' => '["mobile"]' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'invalid_conditions', $result->get_error_code() );
        $this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
    }

    /**
     * A failed redirect query is not cached.
     *
     * Caching the empty result of a failed query would disable every
     * redirect until the cache expires.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_redirect_query_is_not_cached(): void {
        $wpdb             = $GLOBALS['wpdb'];
        $wpdb->last_error = "Unknown column 'is_regex' in 'field list'";
        $wpdb->shouldReceive( 'get_results' )->andReturn( null );

        $cached = false;
        Functions\when( 'set_transient' )->alias(
            static function () use ( &$cached ): bool {
                $cached = true;
                return true;
            }
        );

        $this->assertSame( array(), ( new RedirectionService() )->get_cached_redirects() );
        $this->assertFalse( $cached );
    }

    /**
     * The update() method clears stored conditions sent as an empty string.
     *
     * Statute SEO Pro sends an empty string for every "no conditions" form.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_clears_conditions_sent_as_empty_string(): void {
        Functions\when( 'current_time' )->justReturn( '2026-11-10 00:00:00' );

        $GLOBALS['wpdb']->shouldReceive( 'update' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return array_key_exists( 'conditions', $data ) && null === $data['conditions'];
                    }
                ),
                array( 'id' => 7 ),
                Mockery::any(),
                array( '%d' )
            )
            ->andReturn( 1 );

        $this->assertTrue( ( new RedirectionService() )->update( 7, array( 'conditions' => '' ) ) );
    }

    /**
     * The import() method drops the extension fields from imported rows.
     *
     * The JSON import route skips the regex and conditions checks Statute
     * SEO Pro runs on save, so imported rows stay plain redirects.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_drops_extension_fields(): void {
        $GLOBALS['wpdb']->shouldReceive( 'insert' )
            ->once()
            ->with(
                'wp_statute_seo_redirections',
                Mockery::on(
                    static function ( array $data ): bool {
                        return 0 === $data['is_regex']
                            && null === $data['conditions']
                            && null === $data['group_id'];
                    }
                ),
                Mockery::any()
            )
            ->andReturn( 1 );

        $result = ( new RedirectionService() )->import(
            array(
                array(
                    'source_url'  => '/old-(.*)',
                    'target_url'  => '/new',
                    'header_code' => 301,
                    'is_regex'    => 1,
                    'conditions'  => array( 'device' => 'mobile' ),
                    'group_id'    => 3,
                ),
            )
        );

        $this->assertSame( 1, $result['created'] );
    }

    /**
     * Plain redirects keep working while the extension columns are missing.
     *
     * When the schema upgrade cannot add the columns, the lookup falls back
     * to the base columns instead of returning no redirects.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_lookup_falls_back_to_base_columns_when_extension_columns_are_missing(): void {
        $plain = array(
            'id'          => 1,
            'source_url'  => '/legacy',
            'target_url'  => '/new',
            'header_code' => 301,
            'status'      => 'active',
            'position'    => 0,
        );

        $wpdb = $GLOBALS['wpdb'];
        $wpdb->shouldReceive( 'get_results' )
            ->twice()
            ->andReturnUsing(
                static function ( $query ) use ( $wpdb, $plain ) {
                    if ( false !== strpos( $query, 'is_regex' ) ) {
                        $wpdb->last_error = "Unknown column 'is_regex' in 'field list'";
                        return null;
                    }

                    $wpdb->last_error = '';
                    return array( $plain );
                }
            );

        $cached = false;
        Functions\when( 'set_transient' )->alias(
            static function () use ( &$cached ): bool {
                $cached = true;
                return true;
            }
        );

        $this->assertSame( array( $plain ), ( new RedirectionService() )->get_cached_redirects() );
        $this->assertFalse( $cached );
    }

    /**
     * The extension-support marker constant is exposed for Statute SEO Pro.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_extension_filter_marker_constant_is_set(): void {
        $this->assertTrue( RedirectionService::HAS_REDIRECT_EXTENSION_FILTERS );
    }
}
