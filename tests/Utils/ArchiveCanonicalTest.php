<?php
/**
 * Tests for the archive canonical URL builder.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\ArchiveCanonical;
use WP_Error;
use WP_Term;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';

/**
 * Covers the cases the term and author canonical tests do not: plain
 * permalinks, a term without a link and page 1 of a term from another page.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Utils\ArchiveCanonical
 */
class ArchiveCanonicalTest extends TestCase {

    /**
     * Set up Brain Monkey and a request for page 2.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'is_paged' )->justReturn( true );
        Functions\when( 'get_query_var' )->justReturn( 2 );
        Functions\when( 'get_term_meta' )->justReturn( '' );
    }

    /**
     * Tear down Brain Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wp_rewrite'] );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Page 2 under plain permalinks adds the paged query argument.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_paged_url_uses_query_argument_without_pretty_permalinks(): void {
        $rewrite = Mockery::mock();
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( false );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Stands in for the rewrite object.

        Functions\expect( 'add_query_arg' )->once()->with( 'paged', 2, 'https://example.test/?cat=3' )->andReturn( 'https://example.test/?cat=3&paged=2' );

        $this->assertSame( 'https://example.test/?cat=3&paged=2', ArchiveCanonical::paged( 'https://example.test/?cat=3' ) );
    }

    /**
     * A term whose link cannot be built has no canonical.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_term_without_link_has_no_canonical(): void {
        Functions\when( 'get_term_link' )->justReturn( new WP_Error( 'invalid_term', 'Empty Term.' ) );

        $this->assertSame( '', ArchiveCanonical::term( new WP_Term() ) );
    }

    /**
     * Page 1 of a term archive ignores the page of the current request, and a
     * custom canonical on the term still wins.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_term_first_page_ignores_current_page(): void {
        Functions\when( 'get_term_link' )->justReturn( 'https://example.test/kb/category/billing/' );

        $this->assertSame( 'https://example.test/kb/category/billing/', ArchiveCanonical::term_first_page( new WP_Term() ) );

        Functions\when( 'get_term_meta' )->justReturn( 'https://example.test/billing-hub/' );

        $this->assertSame( 'https://example.test/billing-hub/', ArchiveCanonical::term_first_page( new WP_Term() ) );
    }
}
