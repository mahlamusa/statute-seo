<?php
/**
 * YoastMigrationServiceTest — verify Yoast → Statute SEO transformations.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Services\YoastMigrationService;
use StatuteSeo\Settings;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * YoastMigrationService test suite.
 *
 * @covers \StatuteSeo\Services\YoastMigrationService
 */
class YoastMigrationServiceTest extends TestCase {

    use MetaSlashing;

    /**
     * Map of `post_id.meta_key` => stored value, used by the get_post_meta stub.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $post_meta = array();

    /**
     * Map of `post_id.meta_key` => value seen by the test, captured by the
     * update_post_meta stub. Holds the result of running the service.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $written_meta = array();

    /**
     * Set up Brain\Monkey, meta stubs and a wpdb double.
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

        $wpdb           = \Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
        $wpdb->termmeta = 'wp_termmeta';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $sql ) {
                return $sql;
            }
        );
        $wpdb->shouldReceive( 'get_col' )->andReturn( array( 42 ) );
        $wpdb->shouldReceive( 'get_results' )->andReturn( array() );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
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
     * Noindex value of one adds noindex to robots.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_noindex_value_of_one_adds_noindex_to_robots(): void {
        $this->post_meta['42._yoast_wpseo_meta-robots-noindex'] = '1';

        YoastMigrationService::migrate_content_meta();

        $this->assertSame( array( 'noindex' ), $this->written_meta['42._statute_seo_robots'] ?? null );
    }

    /**
     * Noindex value of two is skipped because it means explicit index.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_noindex_value_of_two_is_skipped_because_it_means_explicit_index(): void {
        $this->post_meta['42._yoast_wpseo_meta-robots-noindex'] = '2';

        YoastMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '42._statute_seo_robots', $this->written_meta );
    }

    /**
     * Meta robots adv is split on comma into array.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_meta_robots_adv_is_split_on_comma_into_array(): void {
        $this->post_meta['42._yoast_wpseo_meta-robots-adv'] = 'noimageindex, noarchive';

        YoastMigrationService::migrate_content_meta();

        $this->assertSame(
            array( 'noimageindex', 'noarchive' ),
            $this->written_meta['42._statute_seo_advanced_robots'] ?? null
        );
    }

    /**
     * Meta robots adv none value writes nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_meta_robots_adv_none_value_writes_nothing(): void {
        $this->post_meta['42._yoast_wpseo_meta-robots-adv'] = 'none';

        YoastMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '42._statute_seo_advanced_robots', $this->written_meta );
    }

    /**
     * Cornerstone value of one writes pillar content true.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cornerstone_value_of_one_writes_pillar_content_true(): void {
        $this->post_meta['42._yoast_wpseo_is_cornerstone'] = '1';

        YoastMigrationService::migrate_content_meta();

        $this->assertTrue( $this->written_meta['42._statute_seo_pillar_content'] ?? null );
    }

    /**
     * Primary category writes primary term category with int value.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_primary_category_writes_primary_term_category_with_int_value(): void {
        $this->post_meta['42._yoast_wpseo_primary_category'] = '17';

        YoastMigrationService::migrate_content_meta();

        $this->assertSame( 17, $this->written_meta['42._statute_seo_primary_term_category'] ?? null );
    }

    /**
     * Existing statute title is not overwritten.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_existing_statute_title_is_not_overwritten(): void {
        $this->post_meta['42._yoast_wpseo_title'] = 'New Title';
        $this->post_meta['42._statute_seo_title'] = 'Pre-existing';

        YoastMigrationService::migrate_content_meta();

        $this->assertSame( 'Pre-existing', $this->post_meta['42._statute_seo_title'] );
    }

    /**
     * Focus keyword string is split and sliced to five.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_focus_keyword_string_is_split_and_sliced_to_five(): void {
        $this->post_meta['42._yoast_wpseo_focuskw'] = 'one, two, three, four, five, six, seven';

        YoastMigrationService::migrate_content_meta();

        $written = $this->written_meta['42._statute_seo_focus_keywords'] ?? null;
        $this->assertIsArray( $written );
        $this->assertCount( 5, $written );
        $this->assertSame( array( 'one', 'two', 'three', 'four', 'five' ), $written );
    }

    /**
     * A title with quotes, backslashes and non-ASCII characters is copied exactly.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_title_keeps_backslashes_quotes_and_unicode(): void {
        $title                                    = 'Say \\"hi\\" in C:\\Temp \\u00e9 é';
        $this->post_meta['42._yoast_wpseo_title'] = $title;

        YoastMigrationService::migrate_content_meta();

        $this->assertSame( $title, $this->written_meta['42._statute_seo_title'] ?? null );
    }

    /**
     * Statute SEO values that are already set are kept; empty ones are filled.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_existing_statute_values_are_not_overwritten(): void {
        $this->post_meta['42._statute_seo_title']               = 'My own title';
        $this->post_meta['42._statute_seo_robots']              = array( 'nofollow' );
        $this->post_meta['42._yoast_wpseo_title']               = 'Imported title';
        $this->post_meta['42._yoast_wpseo_metadesc']            = 'Imported description';
        $this->post_meta['42._yoast_wpseo_meta-robots-noindex'] = '1';

        YoastMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '42._statute_seo_title', $this->written_meta );
        $this->assertArrayNotHasKey( '42._statute_seo_robots', $this->written_meta );
        $this->assertSame( 'My own title', $this->post_meta['42._statute_seo_title'] );
        $this->assertSame( 'Imported description', $this->written_meta['42._statute_seo_meta_description'] ?? null );
    }

    /**
     * Yoast's author noindex setting is not imported as disabling author archives,
     * while its disable-author setting is.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_author_noindex_does_not_disable_author_archives(): void {
        $options = array(
            'wpseo_titles' => array( 'noindex-author-wpseo' => true ),
        );
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_post_types' )->justReturn( array( 'post', 'page' ) );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'get_option' )->alias(
            function ( $name, $default_value = false ) use ( &$options ) {
                return $options[ $name ] ?? $default_value;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) use ( &$options ) {
                $options[ $name ] = $value;
                return true;
            }
        );

        YoastMigrationService::migrate_settings();
        $this->assertFalse( $options[ Settings::OPTION_KEY ]['titles']['disable_author_archives'] ?? false );

        unset( $options[ Settings::OPTION_KEY ] );
        $options['wpseo_titles'] = array( 'disable-author' => true );

        YoastMigrationService::migrate_settings();
        $this->assertTrue( $options[ Settings::OPTION_KEY ]['titles']['disable_author_archives'] ?? null );
    }
}
