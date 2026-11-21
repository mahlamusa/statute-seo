<?php
/**
 * Tests for LicensioKbIntegration.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Actions;
use Mockery;
use StatuteSeo\Integrations\LicensioKb\ArticleColumns;
use StatuteSeo\Integrations\LicensioKb\LicensioKbIntegration;

/**
 * The integration is active only with the KB extension API and tracked KB
 * articles, and then declares the SEO columns of the Articles app.
 *
 * The tests that define the API constant run in a separate process, so the
 * constant does not leak into other tests.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\LicensioKbIntegration
 */
class LicensioKbIntegrationTest extends LicensioKbTestCase {

    /**
     * The registry hook is always added.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_hook(): void {
        $integration = new LicensioKbIntegration();
        Actions\expectAdded( 'licensio_kb_register_extensions' )->once()->with( array( $integration, 'register_extensions' ) );

        $integration->register_hooks();
    }

    /**
     * Without the KB extension API the integration is off, even with KB articles tracked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_inactive_without_extension_api(): void {
        $this->track( array( 'post', LicensioKbIntegration::POST_TYPE ) );

        $this->assertFalse( LicensioKbIntegration::is_active() );
    }

    /**
     * With the API and KB articles tracked the integration is on.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_active_with_api_and_tracked_articles(): void {
        $this->define_api();
        $this->track( array( 'post', 'page', LicensioKbIntegration::POST_TYPE ) );

        $this->assertTrue( LicensioKbIntegration::is_active() );
    }

    /**
     * With the API but KB articles left out of the saved list the integration is off.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_inactive_when_articles_are_not_tracked(): void {
        $this->define_api();
        $this->track( array( 'post', 'page' ) );

        $this->assertFalse( LicensioKbIntegration::is_active() );
    }

    /**
     * An API version under 1 does not count.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_inactive_with_api_version_zero(): void {
        $this->define_api( 0 );
        $this->track( array( LicensioKbIntegration::POST_TYPE ) );

        $this->assertFalse( LicensioKbIntegration::is_active() );
    }

    /**
     * When active, the SEO columns and bulk actions are declared on the Articles screen.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_declares_the_article_columns_and_bulk_actions_when_active(): void {
        $this->define_api();
        $this->track( array( LicensioKbIntegration::POST_TYPE ) );
        $registry = Mockery::mock( 'Licensio_KB_Extensions' );
        $registry->shouldReceive( 'add_column' )->times( count( ArticleColumns::KEYS ) )->with( 'articles', Mockery::type( 'string' ), Mockery::type( 'array' ) )->andReturn( true );
        $registry->shouldReceive( 'add_bulk_action' )->times( 3 )->with( 'articles', Mockery::type( 'string' ), Mockery::type( 'array' ) )->andReturn( true );

        ( new LicensioKbIntegration() )->register_extensions( $registry );
    }

    /**
     * When inactive, nothing is declared.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_declares_nothing_when_inactive(): void {
        $this->track( array( LicensioKbIntegration::POST_TYPE ) );
        $registry = Mockery::mock( 'Licensio_KB_Extensions' );
        $registry->shouldNotReceive( 'add_column' );
        $registry->shouldNotReceive( 'add_bulk_action' );

        ( new LicensioKbIntegration() )->register_extensions( $registry );
    }
}
