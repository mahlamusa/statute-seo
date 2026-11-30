<?php
/**
 * Tests for BrokenLinkRechecker and SiteHealthAccess.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\BrokenLinkRechecker;
use StatuteSeo\Services\BrokenLinkService;
use StatuteSeo\Services\SiteHealthAccess;

/**
 * Rechecking several links skips the ones the user may not recheck, and the
 * site health access rules match the REST routes.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\BrokenLinkRechecker
 * @covers \StatuteSeo\Services\SiteHealthAccess
 */
class BrokenLinkRecheckerTest extends TestCase {

    /**
     * The database before the test.
     *
     * @var mixed
     */
    private $previous_wpdb;

    /**
     * Capabilities the current user holds.
     *
     * @var string[]
     */
    private array $caps = array();

    /**
     * Posts the current user may edit.
     *
     * @var int[]
     */
    private array $editable = array();

    /**
     * Set up Brain Monkey, the capabilities and a database where link N belongs to post N * 10, for links below 100.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->caps          = array();
        $this->editable      = array();
        $this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb']     = new class() { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in.
            /**
             * Table prefix.
             *
             * @var string
             */
            public $prefix = 'wp_';

            /**
             * Fill in the query.
             *
             * @param string $query Query.
             * @param mixed  ...$args Arguments.
             *
             * @return string Query with the last argument.
             */
            public function prepare( $query, ...$args ) {
                return $query . '|' . end( $args );
            }

            /**
             * Answer the table check and the post of a link.
             *
             * @param string $query Query.
             *
             * @return string|int Answer.
             */
            public function get_var( $query ) {
                if ( 0 === strpos( $query, 'SHOW TABLES' ) ) {
                    return 'wp_statute_seo_broken_links';
                }
                $link_id = (int) substr( $query, strrpos( $query, '|' ) + 1 );
                return $link_id < 100 ? $link_id * 10 : 0;
            }
        };
        Functions\when( 'current_user_can' )->alias(
            function ( $cap, $object_id = null ): bool {
                return 'edit_post' === $cap ? in_array( (int) $object_id, $this->editable, true ) : in_array( $cap, $this->caps, true );
            }
        );
    }

    /**
     * Restore the database and tear down Brain Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        $GLOBALS['wpdb'] = $this->previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Links of editable posts are rechecked; others, missing ones and vanished rows are skipped as not_found.
     *
     * @return void
     */
    public function test_recheck_skips_what_the_user_may_not_recheck(): void {
        $this->editable = array( 10, 30 );
        $service        = Mockery::mock( BrokenLinkService::class );
        $service->shouldReceive( 'recheck_link' )->with( 1 )->once()->andReturn(
            array(
                'ok'            => false,
                'link_id'       => 1,
                'post_id'       => 10,
                'url'           => 'https://gone.test/',
                'status_code'   => '404',
                'error_message' => null,
                'last_checked'  => '2026-11-30 00:00:00',
                'resolved'      => false,
            )
        );
        $service->shouldReceive( 'recheck_link' )->with( 3 )->once()->andReturn( null );

        $result = ( new BrokenLinkRechecker( $service ) )->recheck( array( 1, 2, 3, 500, 1 ) );

        $this->assertSame(
            array(
                array(
                    'link_id'       => 1,
                    'post_id'       => 10,
                    'url'           => 'https://gone.test/',
                    'status_code'   => 404,
                    'error_message' => null,
                    'resolved'      => false,
                ),
            ),
            $result['rechecked']
        );
        $this->assertSame( array( 2, 3, 500 ), array_column( $result['skipped'], 'link_id' ) );
        $this->assertSame( array( 'not_found' ), array_values( array_unique( array_column( $result['skipped'], 'reason' ) ) ) );
    }

    /**
     * A link can be rechecked by whoever may edit its post; a missing link by nobody.
     *
     * @return void
     */
    public function test_can_recheck_link(): void {
        $this->editable = array( 20 );

        $this->assertTrue( SiteHealthAccess::can_recheck_link( 2 ) );
        $this->assertFalse( SiteHealthAccess::can_recheck_link( 3 ) );
        $this->assertFalse( SiteHealthAccess::can_recheck_link( 200 ) );
    }

    /**
     * The site audit needs the Site Auditor capability or manage_options; broken links also allow the settings capability.
     *
     * @return void
     */
    public function test_site_health_capabilities(): void {
        $this->assertFalse( SiteHealthAccess::can_audit_site() );
        $this->assertFalse( SiteHealthAccess::can_view_broken_links() );

        $this->caps = array( 'statute_seo_settings' );
        $this->assertFalse( SiteHealthAccess::can_audit_site() );
        $this->assertTrue( SiteHealthAccess::can_view_broken_links() );

        $this->caps = array( 'statute_seo_site_auditor' );
        $this->assertTrue( SiteHealthAccess::can_audit_site() );
        $this->assertTrue( SiteHealthAccess::can_view_broken_links() );

        $this->caps = array( 'manage_options' );
        $this->assertTrue( SiteHealthAccess::can_audit_site() );
    }
}
