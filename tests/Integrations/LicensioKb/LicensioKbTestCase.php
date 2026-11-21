<?php
/**
 * Shared setup for the Licensio Knowledge Base integration tests.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Integrations\LicensioKb\LicensioKbIntegration;
use StatuteSeo\Settings;

/**
 * Stubs the settings option and the registered post types, so a test can
 * choose whether KB articles are tracked and whether KB ships its extension API.
 *
 * @since 1.0.0
 */
abstract class LicensioKbTestCase extends TestCase {

    /**
     * In-memory options table.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    protected array $options = array();

    /**
     * Set up Brain Monkey and the option, post type and taxonomy stubs.
     *
     * No taxonomy is public unless a test says so.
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
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_kses_post' )->returnArg();
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
            }
        );
        Functions\when( 'get_taxonomies' )->justReturn( array() );
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page', LicensioKbIntegration::POST_TYPE ), true );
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
        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Store the tracked post type list as the owner would.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $types Post type slugs.
     *
     * @return void
     */
    protected function track( array $types ): void {
        $this->options[ Settings::OPTION_KEY ] = array( 'optimization' => array( 'post_types' => $types ) );
    }

    /**
     * Define the KB extension API constant, as KB 1.1.0 does.
     *
     * Call it only from a test that runs in a separate process.
     *
     * @since 1.0.0
     *
     * @param int $version API version.
     *
     * @return void
     */
    protected function define_api( int $version = 1 ): void {
        define( LicensioKbIntegration::API_CONSTANT, $version );
    }
}
