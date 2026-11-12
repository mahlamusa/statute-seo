<?php
/**
 * Tests that importers store schema JSON intact.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0 Added to cover schema JSON imports.
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Services\RankMathMigrationService;
use StatuteSeo\Services\SureRankMigrationService;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * Covers the Rank Math and SureRank schema imports, which store JSON in meta.
 *
 * @covers \StatuteSeo\Services\RankMathMigrationService
 * @covers \StatuteSeo\Services\SureRankMigrationService
 */
class SchemaMigrationSlashingTest extends TestCase {

    use MetaSlashing;

    /**
     * Stored meta keyed by meta key, as WordPress would keep it.
     *
     * @since 1.0.0 Added to cover schema JSON imports.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Schema with quotes, backslashes and non-ASCII characters.
     *
     * @since 1.0.0 Added to cover schema JSON imports.
     *
     * @var array<string, string>
     */
    private const SCHEMA = array(
        '@type'       => 'Article',
        'headline'    => 'Say "hi" in C:\\Temp',
        'description' => 'Café crème',
    );

    /**
     * Set up Brain\Monkey and meta stubs.
     *
     * @since 1.0.0 Added to cover schema JSON imports.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();
        $this->stub_wp_slash();

        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'maybe_unserialize' )->alias(
            static function ( $value ) {
                return is_string( $value ) ? unserialize( $value ) : $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
            }
        );
        Functions\when( 'get_post_meta' )->justReturn( 'Article' );
        foreach ( array( 'update_post_meta', 'update_term_meta' ) as $function ) {
            Functions\when( $function )->alias(
                function ( $id, $key, $value ) {
                    $this->meta[ $key ] = self::meta_unslash( $value );
                    return true;
                }
            );
        }
    }

    /**
     * Tear down Brain\Monkey and the wpdb double.
     *
     * @since 1.0.0 Added to cover schema JSON imports.
     *
     * @return void
     */
    protected function tearDown(): void {
        Mockery::close();
        unset( $GLOBALS['wpdb'] );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Rank Math per-type schemas are stored as JSON that decodes to the same schemas.
     *
     * @since 1.0.0 Added to cover schema JSON imports.
     *
     * @return void
     */
    public function test_rank_math_schema_json_round_trips(): void {
        $wpdb           = Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
        $wpdb->shouldReceive( 'prepare' )->andReturn( '' );
        $wpdb->shouldReceive( 'get_results' )->andReturn(
            array(
                array(
                    'meta_key'   => 'rank_math_schema_Article', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'meta_value' => serialize( self::SCHEMA ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
                ),
            )
        );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $method = new ReflectionMethod( RankMathMigrationService::class, 'migrate_per_type_schemas' );
        $method->setAccessible( true );
        $method->invoke( null, 3 );

        $this->assertSame( array( self::SCHEMA ), json_decode( $this->meta['_statute_seo_schema_data'], true ) );
    }

    /**
     * SureRank schemas are stored as JSON that decodes to the same schemas.
     *
     * @since 1.0.0 Added to cover schema JSON imports.
     *
     * @return void
     */
    public function test_surerank_schema_json_round_trips(): void {
        $method = new ReflectionMethod( SureRankMigrationService::class, 'map_schemas_object_to_meta' );
        $method->setAccessible( true );
        $method->invoke( null, 3, array( 'a' => self::SCHEMA ), 'post' );

        $this->assertSame( array( self::SCHEMA ), json_decode( $this->meta['_statute_seo_schema_data'], true ) );
        $this->assertSame( 'Article', $this->meta['_statute_seo_schema_type'] );
    }
}
