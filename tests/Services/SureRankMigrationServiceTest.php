<?php
/**
 * SureRankMigrationServiceTest — SureRank import keeps existing values and sends redirects to Redirections.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\ImportedRedirectWriter;
use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Services\SureRankMigrationService;
use StatuteSeo\Settings;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * SureRankMigrationService test suite.
 *
 * @covers \StatuteSeo\Services\SureRankMigrationService
 */
class SureRankMigrationServiceTest extends TestCase {

    use MetaSlashing;

    /**
     * Stored options, keyed by option name.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Stored post meta, keyed by `post_id.meta_key`.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $post_meta = array();

    /**
     * Post meta written by the service, keyed by `post_id.meta_key`.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $written_meta = array();

    /**
     * Set up Brain\Monkey with option and meta stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options      = array();
        $this->post_meta    = array();
        $this->written_meta = array();
        $this->stub_wp_slash();

        Functions\when( 'get_option' )->alias(
            function ( $name, $default_value = false ) {
                return $this->options[ $name ] ?? $default_value;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->post_meta[ $post_id . '.' . $key ] ?? '';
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
                $this->post_meta[ $post_id . '.' . $key ]    = $value;
                $this->written_meta[ $post_id . '.' . $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_types' )->justReturn( array( 'post', 'page' ) );
        Functions\when( 'maybe_unserialize' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey and the wpdb double.
     *
     * @since 1.0.0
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
     * Settings import fills empty settings, keeps set ones and never touches the module lists.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_settings_import_keeps_existing_values_and_module_lists(): void {
        $this->options[ Settings::OPTION_KEY ] = array(
            'titles'  => array( 'homepage_title' => 'My home title' ),
            'modules' => array(
                'enabled'  => array( 'redirections' ),
                'disabled' => array( 'woocommerce' ),
            ),
        );
        $this->options['surerank_settings']    = array(
            'home_page_title'    => 'SureRank home',
            'separator'          => '|',
            'author_archive'     => false,
            'date_archive'       => true,
            'auto_set_image_alt' => true,
            'open_graph_tags'    => true,
        );

        $written = SureRankMigrationService::migrate_settings();

        $stored = $this->options[ Settings::OPTION_KEY ];
        $this->assertGreaterThan( 0, $written );
        $this->assertSame( 'My home title', $stored['titles']['homepage_title'] );
        $this->assertSame( '|', $stored['titles']['title_separator'] );
        $this->assertTrue( $stored['titles']['disable_author_archives'] );
        $this->assertArrayNotHasKey( 'disable_date_archives', $stored['titles'], 'An imported value equal to the default is not stored.' );
        $this->assertFalse( Settings::get( 'titles', 'disable_date_archives' ) );
        $this->assertTrue( Settings::get( 'image_seo', 'add_alt' ) );
        $this->assertArrayNotHasKey( 'open_graph_enabled', $stored['general'] ?? array() );
        $this->assertSame( array( 'redirections' ), $stored['modules']['enabled'] );
        $this->assertSame( array( 'woocommerce' ), $stored['modules']['disabled'] );
    }

    /**
     * Post meta import keeps Statute SEO values that are already set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_meta_import_keeps_existing_values(): void {
        $this->mock_wpdb_with_post( 5 );
        $this->post_meta['5._statute_seo_title']              = 'My own title';
        $this->post_meta['5._statute_seo_robots']             = array( 'nofollow' );
        $this->post_meta['5.surerank_settings_general']       = array(
            'page_title'       => 'SureRank title',
            'page_description' => 'SureRank description',
        );
        $this->post_meta['5.surerank_settings_post_no_index'] = 'yes';

        $result = SureRankMigrationService::migrate_content_meta();

        $this->assertSame( 1, $result['migrated'] );
        $this->assertSame( 'My own title', $this->post_meta['5._statute_seo_title'] );
        $this->assertArrayNotHasKey( '5._statute_seo_title', $this->written_meta );
        $this->assertSame( array( 'nofollow' ), $this->post_meta['5._statute_seo_robots'] );
        $this->assertSame( 'SureRank description', $this->written_meta['5._statute_seo_meta_description'] ?? null );
    }

    /**
     * Redirects go to the Redirections service with their redirect type, not to the 404 table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_redirects_go_to_redirections_with_their_type(): void {
        $this->options['surerank_redirections'] = array(
            array(
                'source' => '/old-page',
                'target' => 'https://example.com/new-page/',
                'code'   => 307,
            ),
        );

        $service = Mockery::mock( RedirectionService::class )->makePartial();
        $service->shouldReceive( 'exists' )->andReturn( false );
        $service->shouldReceive( 'create' )->once()->with(
            array(
                'source_url'  => '/old-page',
                'target_url'  => 'https://example.com/new-page/',
                'header_code' => 307,
                'status'      => 'active',
            )
        )->andReturn( 1 );

        $result = SureRankMigrationService::migrate_redirections( new ImportedRedirectWriter( $service ) );

        $this->assertSame(
            array(
                'migrated' => 1,
                'total'    => 1,
            ),
            $result
        );
    }

    /**
     * Install a wpdb double whose meta scan finds one post and no other rows.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID the scan returns.
     *
     * @return void
     */
    private function mock_wpdb_with_post( int $post_id ): void {
        $wpdb           = Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $sql ) {
                return $sql;
            }
        );
        $wpdb->shouldReceive( 'get_col' )->andReturn( array( $post_id ) );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }
}
