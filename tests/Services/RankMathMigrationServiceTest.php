<?php
/**
 * RankMathMigrationServiceTest — Rank Math import keeps existing values and sends redirects to Redirections.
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
use StatuteSeo\Services\RankMathMigrationService;
use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Settings;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * RankMathMigrationService test suite.
 *
 * @covers \StatuteSeo\Services\RankMathMigrationService
 */
class RankMathMigrationServiceTest extends TestCase {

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
        Functions\when( 'post_type_exists' )->justReturn( true );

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
        $this->options[ Settings::OPTION_KEY ]      = array(
            'titles'  => array( 'title_separator' => '|' ),
            'modules' => array(
                'enabled'  => array( 'redirections' ),
                'disabled' => array( 'woocommerce' ),
            ),
        );
        $this->options['rank-math-options-titles']  = array(
            'title_separator'         => '-',
            'homepage_title'          => 'Home of Rank Math',
            'disable_author_archives' => 'off',
            'disable_date_archives'   => 'on',
        );
        $this->options['rank-math-options-general'] = array( 'strip_category_base' => 'on' );
        $this->options['rank_math_modules']         = array( 'sitemap', 'link-counter' );

        $written = RankMathMigrationService::migrate_settings();

        $stored = $this->options[ Settings::OPTION_KEY ];
        $this->assertGreaterThan( 0, $written );
        $this->assertSame( '|', $stored['titles']['title_separator'] );
        $this->assertSame( 'Home of Rank Math', $stored['titles']['homepage_title'] );
        $this->assertArrayNotHasKey( 'disable_author_archives', $stored['titles'], 'An imported value equal to the default is not stored.' );
        $this->assertFalse( Settings::get( 'titles', 'disable_author_archives' ) );
        $this->assertTrue( $stored['titles']['disable_date_archives'] );
        $this->assertTrue( $stored['general']['strip_category_base'] );
        $this->assertSame( array( 'redirections' ), $stored['modules']['enabled'] );
        $this->assertSame( array( 'woocommerce' ), $stored['modules']['disabled'] );
    }

    /**
     * Settings that share a key with Rank Math but differ in meaning or format
     * are converted or skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_settings_with_a_different_format_are_converted(): void {
        $this->options['rank-math-options-titles']  = array(
            'knowledgegraph_type'    => 'company',
            'twitter_card_type'      => 'summary_card',
            'homepage_custom_robots' => 'off',
            'robots_global'          => array( 'index' ),
            'advanced_robots_global' => array(
                'max-snippet'       => '-1',
                'max-video-preview' => '',
                'max-image-preview' => 'large',
            ),
        );
        $this->options['rank-math-options-general'] = array(
            'breadcrumbs_home' => 'on',
            'breadcrumbs'      => 'off',
        );

        RankMathMigrationService::migrate_settings();

        $all = Settings::get_all();
        $this->assertSame( 'Organization', $all['titles']['knowledgegraph_type'] );
        $this->assertSame( 'summary', $all['titles']['twitter_card_type'] );
        $this->assertSame( array( 'max-snippet:-1', 'max-image-preview:large' ), $all['titles']['advanced_robots_global'] );
        $this->assertArrayNotHasKey( 'homepage_custom_robots', $all['titles'] );
        $this->assertSame( '', $all['titles']['robots_global'] );
        $this->assertSame( '', $all['general']['breadcrumbs_home'] );
        $this->assertFalse( $all['general']['breadcrumbs'] );
    }

    /**
     * Rank Math toggles saved as on import as true, and toggles saved as off are not imported.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_on_off_post_meta_imports_only_when_on(): void {
        $this->mock_wpdb_with_post( 42 );
        $this->post_meta['42.rank_math_pillar_content']       = 'on';
        $this->post_meta['42.rank_math_twitter_use_facebook'] = 'off';
        $this->post_meta['42.rank_math_exclude_sitemap']      = '1';
        $this->post_meta['42.rank_math_lock_modified_date']   = 'off';

        RankMathMigrationService::migrate_content_meta();

        $this->assertTrue( $this->written_meta['42._statute_seo_pillar_content'] ?? null );
        $this->assertTrue( $this->written_meta['42._statute_seo_exclude_sitemap'] ?? null );
        $this->assertArrayNotHasKey( '42._statute_seo_twitter_use_facebook', $this->written_meta );
        $this->assertArrayNotHasKey( '42._statute_seo_lock_modified_date', $this->written_meta );
    }

    /**
     * A Rank Math pillar toggle switched off does not import as pillar content.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pillar_content_off_is_not_imported(): void {
        $this->mock_wpdb_with_post( 42 );
        $this->post_meta['42.rank_math_pillar_content'] = 'off';

        RankMathMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '42._statute_seo_pillar_content', $this->written_meta );
    }

    /**
     * Rank Math advanced robots pairs import as name:value directives.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_advanced_robots_pairs_import_as_directives(): void {
        $this->mock_wpdb_with_post( 42 );
        $this->post_meta['42.rank_math_advanced_robots'] = array(
            'max-snippet'       => '-1',
            'max-image-preview' => 'large',
        );

        RankMathMigrationService::migrate_content_meta();

        $this->assertSame( array( 'max-snippet:-1', 'max-image-preview:large' ), $this->written_meta['42._statute_seo_advanced_robots'] ?? null );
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
        $this->post_meta['5._statute_seo_title']    = 'My own title';
        $this->post_meta['5._statute_seo_robots']   = array( 'nofollow' );
        $this->post_meta['5.rank_math_title']       = 'Rank Math title';
        $this->post_meta['5.rank_math_description'] = 'Rank Math description';
        $this->post_meta['5.rank_math_robots']      = array( 'noindex' );

        $result = RankMathMigrationService::migrate_content_meta();

        $this->assertSame( 1, $result['migrated'] );
        $this->assertSame( 'My own title', $this->post_meta['5._statute_seo_title'] );
        $this->assertArrayNotHasKey( '5._statute_seo_title', $this->written_meta );
        $this->assertSame( array( 'nofollow' ), $this->post_meta['5._statute_seo_robots'] );
        $this->assertSame( 'Rank Math description', $this->written_meta['5._statute_seo_meta_description'] ?? null );
    }

    /**
     * Redirects go to the Redirections service with their redirect type, not to the 404 table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_redirects_go_to_redirections_with_their_type(): void {
        $wpdb         = Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $sql, $name ) {
                return $name;
            }
        );
        $wpdb->shouldReceive( 'get_var' )->andReturn( 'wp_rank_math_redirections' );
        $wpdb->shouldReceive( 'get_results' )->andReturn(
            array(
                array(
                    'sources'     => array(
                        array(
                            'pattern'    => 'old-page',
                            'comparison' => 'exact',
                        ),
                        array(
                            'pattern'    => '^blog/(.*)',
                            'comparison' => 'regex',
                        ),
                    ),
                    'url_to'      => 'https://example.com/new-page/',
                    'header_code' => '302',
                ),
                array(
                    'sources'     => array(
                        array(
                            'pattern'    => 'gone',
                            'comparison' => 'exact',
                        ),
                    ),
                    'url_to'      => '',
                    'header_code' => '410',
                ),
            )
        );
        $wpdb->shouldNotReceive( 'insert' );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $service = Mockery::mock( RedirectionService::class )->makePartial();
        $service->shouldReceive( 'exists' )->andReturn( false );
        $service->shouldReceive( 'create' )->once()->with(
            array(
                'source_url'  => '/old-page',
                'target_url'  => 'https://example.com/new-page/',
                'header_code' => 302,
                'status'      => 'active',
            )
        )->andReturn( 1 );
        $service->shouldReceive( 'create' )->once()->with(
            array(
                'source_url'  => '/gone',
                'target_url'  => '',
                'header_code' => 410,
                'status'      => 'active',
            )
        )->andReturn( 2 );

        $result = RankMathMigrationService::migrate_redirections( new ImportedRedirectWriter( $service ) );

        $this->assertSame(
            array(
                'migrated' => 2,
                'total'    => 2,
            ),
            $result
        );
    }

    /**
     * Install a wpdb double whose meta scan finds one post and no schema or primary term rows.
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
        $wpdb->shouldReceive( 'get_results' )->andReturn( array() );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }
}
