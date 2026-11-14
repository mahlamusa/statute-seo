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
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\RankMathMigrationService;
use StatuteSeo\Settings;

/**
 * Pins how the Rank Math settings import writes the module lists.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\RankMathMigrationService
 */
class RankMathMigrationServiceTest extends TestCase {

    /**
     * Options keyed by name, read by the get_option stub and written by update_option.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Set up Brain Monkey and in-memory option stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options = array();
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
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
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
}
