<?php
/**
 * AioseoMigrationServiceTest — guards the dual postmeta + table data path.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Services\AioseoMigrationService;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * AioseoMigrationService test suite.
 *
 * @covers \StatuteSeo\Services\AioseoMigrationService
 */
class AioseoMigrationServiceTest extends TestCase {

    use MetaSlashing;

    /**
     * In-memory postmeta store keyed by `post_id.meta_key`.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $post_meta = array();

    /**
     * Captures the third arg passed to update_post_meta.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $written_meta = array();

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
        $this->post_meta    = array();
        $this->written_meta = array();
        $this->stub_wp_slash();

        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key, $single = false ) {
                $stored = $this->post_meta[ $post_id . '.' . $key ] ?? '';
                return $single ? $stored : array( $stored );
            }
        );
        Functions\when( 'metadata_exists' )->alias(
            function ( $meta_type, $object_id, $key ) {
                return 'post' === $meta_type && array_key_exists( $object_id . '.' . $key, $this->post_meta );
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $value                                       = self::meta_unslash( $value );
                $this->written_meta[ $post_id . '.' . $key ] = $value;
                $this->post_meta[ $post_id . '.' . $key ]    = $value;
                return true;
            }
        );
        Functions\when( 'get_term_meta' )->justReturn( '' );
        Functions\when( 'update_term_meta' )->justReturn( true );
    }

    /**
     * Tear down Brain\Monkey and the wpdb double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        \Mockery::close();
        unset( $GLOBALS['wpdb'] );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Install a wpdb double for a site without the AIOSEO posts table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function mock_wpdb_no_table(): void {
        $wpdb           = \Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
        $wpdb->termmeta = 'wp_termmeta';
        $wpdb->prefix   = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $sql ) {
                return $sql;
            }
        );
        $wpdb->shouldReceive( 'get_var' )->andReturn( null );
        $wpdb->shouldReceive( 'get_col' )->andReturn( array( 11 ) );
        $wpdb->shouldReceive( 'get_results' )->andReturn( array() );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Install a wpdb double whose AIOSEO posts table returns one row.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row AIOSEO posts table row.
     *
     * @return void
     */
    private function mock_wpdb_with_table_row( array $row ): void {
        $wpdb           = \Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
        $wpdb->termmeta = 'wp_termmeta';
        $wpdb->prefix   = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $sql, ...$args ) {
                $args = is_array( $args[0] ?? null ) ? $args[0] : $args;

                return false === strpos( $sql, '%i' ) ? $sql : str_replace( '%i', '`' . reset( $args ) . '`', $sql );
            }
        );
        // Three get_var calls used: in collect_post_ids_from_table (SHOW TABLES)
        // and fetch_table_rows (SHOW TABLES) and again for AIOSEO Lite branches.
        $wpdb->shouldReceive( 'get_var' )->andReturn( 'wp_aioseo_posts' );
        $wpdb->shouldReceive( 'get_col' )->andReturnUsing(
            static function ( $sql ) {
                if ( false !== strpos( (string) $sql, 'aioseo_posts' ) ) {
                    return array( 11 );
                }
                return array();
            }
        );
        $wpdb->shouldReceive( 'get_results' )->andReturn( array( $row ) );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Postmeta path migrates aioseo title when target empty.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_postmeta_path_migrates_aioseo_title_when_target_empty(): void {
        $this->mock_wpdb_no_table();
        $this->post_meta['11._aioseo_title'] = 'AIO Title';

        AioseoMigrationService::migrate_content_meta();

        $this->assertSame( 'AIO Title', $this->written_meta['11._statute_seo_title'] ?? null );
    }

    /**
     * Table path writes title when postmeta missing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_table_path_writes_title_when_postmeta_missing(): void {
        $this->mock_wpdb_with_table_row(
            array(
                'post_id'     => 11,
                'title'       => 'Table Title',
                'description' => 'Table Desc',
            )
        );

        AioseoMigrationService::migrate_content_meta();

        $this->assertSame( 'Table Title', $this->written_meta['11._statute_seo_title'] ?? null );
        $this->assertSame( 'Table Desc', $this->written_meta['11._statute_seo_meta_description'] ?? null );
    }

    /**
     * Table path keyphrases json is extracted into array.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_table_path_keyphrases_json_is_extracted_into_array(): void {
        $payload = wp_json_encode_or_serialize(
            array(
                'focus'      => array( 'keyphrase' => 'primary' ),
                'additional' => array(
                    array( 'keyphrase' => 'secondary' ),
                    array( 'keyphrase' => 'tertiary' ),
                ),
            )
        );
        $this->mock_wpdb_with_table_row(
            array(
                'post_id'    => 11,
                'keyphrases' => $payload,
            )
        );

        AioseoMigrationService::migrate_content_meta();

        $written = $this->written_meta['11._statute_seo_focus_keywords'] ?? null;
        $this->assertSame( array( 'primary', 'secondary', 'tertiary' ), $written );
    }

    /**
     * Robots noindex in table adds noindex to robots.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_noindex_in_table_adds_noindex_to_robots(): void {
        $this->mock_wpdb_with_table_row(
            array(
                'post_id'        => 11,
                'robots_noindex' => 1,
            )
        );

        AioseoMigrationService::migrate_content_meta();

        $this->assertSame( array( 'noindex' ), $this->written_meta['11._statute_seo_robots'] ?? null );
    }

    /**
     * Missing table yields no table path writes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_table_yields_no_table_path_writes(): void {
        $this->mock_wpdb_no_table();
        $this->post_meta['11._aioseo_title'] = 'Has Postmeta';

        AioseoMigrationService::migrate_content_meta();

        // Postmeta-side title was written, but no table fields appeared.
        $this->assertSame( 'Has Postmeta', $this->written_meta['11._statute_seo_title'] ?? null );
        $this->assertArrayNotHasKey( '11._statute_seo_robots', $this->written_meta );
    }

    /**
     * Keywords postmeta comma separated string is parsed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keywords_postmeta_comma_separated_string_is_parsed(): void {
        $this->mock_wpdb_no_table();
        $this->post_meta['11._aioseo_keywords'] = 'alpha, beta, gamma';

        AioseoMigrationService::migrate_content_meta();

        $this->assertSame(
            array( 'alpha', 'beta', 'gamma' ),
            $this->written_meta['11._statute_seo_focus_keywords'] ?? null
        );
    }

    /**
     * A title with quotes, backslashes and non-ASCII characters is copied exactly.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_title_keeps_backslashes_quotes_and_unicode(): void {
        $this->mock_wpdb_no_table();
        $title                               = 'Say \\"hi\\" in C:\\Temp \\u00e9 é';
        $this->post_meta['11._aioseo_title'] = $title;

        AioseoMigrationService::migrate_content_meta();

        $this->assertSame( $title, $this->written_meta['11._statute_seo_title'] ?? null );
    }
    /**
     * Statute SEO values that are already set are kept; empty ones are filled.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_existing_statute_values_are_not_overwritten(): void {
        $this->mock_wpdb_no_table();
        $this->post_meta['11._statute_seo_title']  = 'My own title';
        $this->post_meta['11._statute_seo_robots'] = array( 'nofollow' );
        $this->post_meta['11._aioseo_title']       = 'Imported title';
        $this->post_meta['11._aioseo_description'] = 'Imported description';
        $this->post_meta['11._aioseo_unused']      = '';

        AioseoMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '11._statute_seo_title', $this->written_meta );
        $this->assertArrayNotHasKey( '11._statute_seo_robots', $this->written_meta );
        $this->assertSame( 'My own title', $this->post_meta['11._statute_seo_title'] );
        $this->assertSame( 'Imported description', $this->written_meta['11._statute_seo_meta_description'] ?? null );
    }
}

if ( ! function_exists( __NAMESPACE__ . '\\wp_json_encode_or_serialize' ) ) {
    /**
     * Local helper to keep tests independent of the WordPress json_encode wrapper.
     *
     * @since 1.0.0
     *
     * @param mixed $value Value to encode.
     *
     * @return string JSON string.
     */
    function wp_json_encode_or_serialize( $value ): string { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
        return (string) json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
    }

}
