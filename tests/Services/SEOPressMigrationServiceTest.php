<?php
/**
 * SEOPressMigrationServiceTest — guard the SEOPress-specific value transformations.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Services\SEOPressMigrationService;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * SEOPressMigrationService test suite.
 *
 * @covers \StatuteSeo\Services\SEOPressMigrationService
 */
class SEOPressMigrationServiceTest extends TestCase {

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
     * Captures values handed to update_post_meta.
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
        $wpdb->shouldReceive( 'get_col' )->andReturn( array( 7 ) );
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
     * Robots index yes adds noindex to robots.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_index_yes_adds_noindex_to_robots(): void {
        $this->post_meta['7._seopress_robots_index'] = 'yes';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertSame( array( 'noindex' ), $this->written_meta['7._statute_seo_robots'] ?? null );
    }

    /**
     * Robots index not yes is ignored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_index_not_yes_is_ignored(): void {
        $this->post_meta['7._seopress_robots_index'] = '1';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '7._statute_seo_robots', $this->written_meta );
    }

    /**
     * Robots follow yes adds nofollow to robots.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_follow_yes_adds_nofollow_to_robots(): void {
        $this->post_meta['7._seopress_robots_follow'] = 'yes';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertSame( array( 'nofollow' ), $this->written_meta['7._statute_seo_robots'] ?? null );
    }

    /**
     * Analysis target kw splits comma separated into array.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_analysis_target_kw_splits_comma_separated_into_array(): void {
        $this->post_meta['7._seopress_analysis_target_kw'] = 'foo, bar, baz';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertSame(
            array( 'foo', 'bar', 'baz' ),
            $this->written_meta['7._statute_seo_focus_keywords'] ?? null
        );
    }

    /**
     * Primary cat writes primary term category with int.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_primary_cat_writes_primary_term_category_with_int(): void {
        $this->post_meta['7._seopress_robots_primary_cat'] = '99';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertSame( 99, $this->written_meta['7._statute_seo_primary_term_category'] ?? null );
    }

    /**
     * Title is migrated when target empty.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_title_is_migrated_when_target_empty(): void {
        $this->post_meta['7._seopress_titles_title'] = 'My SEO title';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertSame( 'My SEO title', $this->written_meta['7._statute_seo_title'] ?? null );
    }

    /**
     * Title is skipped when statute already has value.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_title_is_skipped_when_statute_already_has_value(): void {
        $this->post_meta['7._seopress_titles_title'] = 'My SEO title';
        $this->post_meta['7._statute_seo_title']     = 'Existing';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertSame( 'Existing', $this->post_meta['7._statute_seo_title'] );
    }

    /**
     * A title with quotes, backslashes and non-ASCII characters is copied exactly.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_title_keeps_backslashes_quotes_and_unicode(): void {
        $title                                       = 'Say \\"hi\\" in C:\\Temp \\u00e9 é';
        $this->post_meta['7._seopress_titles_title'] = $title;

        SEOPressMigrationService::migrate_content_meta();

        $this->assertSame( $title, $this->written_meta['7._statute_seo_title'] ?? null );
    }

    /**
     * Statute SEO values that are already set are kept; empty ones are filled.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_existing_statute_values_are_not_overwritten(): void {
        $this->post_meta['7._statute_seo_title']     = 'My own title';
        $this->post_meta['7._statute_seo_robots']    = array( 'nofollow' );
        $this->post_meta['7._seopress_titles_title'] = 'Imported title';
        $this->post_meta['7._seopress_titles_desc']  = 'Imported description';
        $this->post_meta['7._seopress_robots_index'] = 'yes';

        SEOPressMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '7._statute_seo_title', $this->written_meta );
        $this->assertArrayNotHasKey( '7._statute_seo_robots', $this->written_meta );
        $this->assertSame( 'My own title', $this->post_meta['7._statute_seo_title'] );
        $this->assertSame( 'Imported description', $this->written_meta['7._statute_seo_meta_description'] ?? null );
    }

    /**
     * The settings import writes no sitemap setting, since SEOPress has none Statute SEO stores.
     *
     * The XML sitemap on/off switch has no Statute SEO setting to land in, so
     * importing it only produced an entry that was silently dropped.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_settings_import_writes_no_sitemap_setting(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $name, $default_value = false ) {
                return 'seopress_xml_sitemap_option_name' === $name
                    ? array( 'seopress_xml_sitemap_general_enable' => '1' )
                    : $default_value;
            }
        );
        $groups   = array();
        $migrator = Mockery::mock( 'alias:\StatuteSeo\Services\SettingsMigrator' );
        $migrator->shouldReceive( 'entry' )->andReturnUsing(
            static function ( $group, $key ) {
                return array(
                    'target_group' => $group,
                    'target_key'   => $key,
                );
            }
        );
        $migrator->shouldReceive( 'strip_twitter_handle' )->andReturn( '' );
        $migrator->shouldReceive( 'apply' )->andReturnUsing(
            static function ( $plugin_key, $entries ) use ( &$groups ) {
                $groups = array_unique( array_column( $entries, 'target_group' ) );
                return count( $entries );
            }
        );

        SEOPressMigrationService::migrate_settings();

        $this->assertNotEmpty( $groups );
        $this->assertNotContains( 'sitemap', $groups );
    }
}
