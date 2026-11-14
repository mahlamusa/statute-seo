<?php
/**
 * Tests for RankMathMigrationService.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RankMathMigrationService;
use StatuteSeo\Settings;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * Pins how the Rank Math import writes the module lists and the pillar flag.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\RankMathMigrationService
 */
class RankMathMigrationServiceTest extends TestCase {

    use MetaSlashing;

    /**
     * Options keyed by name, read by the get_option stub and written by update_option.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Post meta keyed by `post_id.meta_key`, read by get_post_meta and written by update_post_meta.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $post_meta = array();

    /**
     * Set up Brain Monkey, in-memory option and post meta stubs and a wpdb double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options   = array();
        $this->post_meta = array();
        $this->stub_wp_slash();
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_post_types' )->justReturn( array( 'post', 'page' ) );
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) {
                return array_key_exists( $key, $this->options ) ? $this->options[ $key ] : $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
                $this->options[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key, $single = false ) {
                $stored = $this->post_meta[ $post_id . '.' . $key ] ?? '';
                return $single ? $stored : array( $stored );
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->post_meta[ $post_id . '.' . $key ] = self::meta_unslash( $value );
                return true;
            }
        );

        $wpdb           = Mockery::mock();
        $wpdb->postmeta = 'wp_postmeta';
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
     * Tear down Brain Monkey.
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
     * Importing Rank Math replaces the enabled module list but keeps the
     * modules the user switched off, so an integration stays off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_keeps_switched_off_modules(): void {
        $this->options['rank_math_modules']    = array( 'sitemap', 'redirections' );
        $this->options[ Settings::OPTION_KEY ] = array(
            'modules' => array(
                'enabled'  => array( 'sitemap' ),
                'disabled' => array( 'woocommerce' ),
            ),
        );

        RankMathMigrationService::migrate_settings();

        $modules = $this->options[ Settings::OPTION_KEY ]['modules'];
        $this->assertSame( array( 'sitemap', 'redirections' ), $modules['enabled'] );
        $this->assertSame( array( 'woocommerce' ), $modules['disabled'] );
    }

    /**
     * A Rank Math pillar toggle saved as on imports as pillar content.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pillar_content_on_imports_as_pillar(): void {
        $this->post_meta['42.rank_math_pillar_content'] = 'on';

        RankMathMigrationService::migrate_content_meta();

        $this->assertTrue( $this->post_meta['42._statute_seo_pillar_content'] ?? null );
    }

    /**
     * A Rank Math pillar toggle switched off is saved as off and must not import as pillar content.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pillar_content_off_is_not_imported(): void {
        $this->post_meta['42.rank_math_pillar_content'] = 'off';

        RankMathMigrationService::migrate_content_meta();

        $this->assertArrayNotHasKey( '42._statute_seo_pillar_content', $this->post_meta );
    }
}
