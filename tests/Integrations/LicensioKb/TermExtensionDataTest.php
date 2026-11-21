<?php
/**
 * Tests for TermExtensionData.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use StatuteSeo\Integrations\LicensioKb\TermColumns;
use StatuteSeo\Integrations\LicensioKb\TermExtensionData;

/**
 * The SEO cell of every term of a page says whether the user may edit the
 * term, and is added only while the SEO column is shown.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\TermExtensionData
 */
class TermExtensionDataTest extends LicensioKbTestCase {

    /**
     * Let the user edit term 3 only, with the Content Optimizer capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->stub_capabilities( true );
    }

    /**
     * Let the user edit term 3 only.
     *
     * @since 1.0.0
     *
     * @param bool $optimizer Whether the user has the Content Optimizer capability.
     *
     * @return void
     */
    private function stub_capabilities( bool $optimizer ): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = null ) use ( $optimizer ): bool {
                if ( 'statute_seo_optimizer' === $cap ) {
                    return $optimizer;
                }

                return 'edit_term' === $cap && 3 === $id;
            }
        );
    }

    /**
     * Without the Content Optimizer capability or manage_options, no term
     * gets the Edit SEO button, because the drawer would refuse the user.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_term_opens_the_drawer_without_the_optimizer_capability(): void {
        $this->stub_capabilities( false );
        $terms = array( 3 => (object) array( 'term_id' => 3 ) );

        $this->assertSame(
            array( 3 => array( TermColumns::KEY => array( 'can_edit' => false ) ) ),
            ( new TermExtensionData() )->fill( array(), $terms, array( TermColumns::KEY ) )
        );
    }

    /**
     * The batch filter is hooked with three arguments.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_the_batch_filter(): void {
        $data = new TermExtensionData();
        Filters\expectAdded( 'licensio_kb_term_extension_data_batch' )->once()->with( array( $data, 'fill' ), 10, 3 );

        $data->register_hooks();
    }

    /**
     * Each term of the page gets its cell, keeping other extensions' data.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fills_every_term_of_the_page(): void {
        $terms = array(
            3 => (object) array( 'term_id' => 3 ),
            5 => (object) array( 'term_id' => 5 ),
        );
        $data  = array( 3 => array( 'other/col' => array( 'text' => 'x' ) ) );

        $this->assertSame(
            array(
                3 => array(
                    'other/col'      => array( 'text' => 'x' ),
                    TermColumns::KEY => array( 'can_edit' => true ),
                ),
                5 => array( TermColumns::KEY => array( 'can_edit' => false ) ),
            ),
            ( new TermExtensionData() )->fill( $data, $terms, array( 'other/col', TermColumns::KEY ) )
        );
    }

    /**
     * Without the SEO column shown, the data is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_data_alone_without_the_column(): void {
        $data = array( 3 => array( 'other/col' => array( 'text' => 'x' ) ) );

        $this->assertSame( $data, ( new TermExtensionData() )->fill( $data, array( 3 => (object) array() ), array( 'other/col' ) ) );
    }

    /**
     * Data another filter broke is passed on untouched.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_passes_on_data_that_is_not_an_array(): void {
        $this->assertNull( ( new TermExtensionData() )->fill( null, array( 3 => (object) array() ), array( TermColumns::KEY ) ) );
    }
}
