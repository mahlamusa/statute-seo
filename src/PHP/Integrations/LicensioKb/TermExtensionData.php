<?php
/**
 * SEO cell data of the Licensio Knowledge Base Categories and Tags apps.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Services\DrawerAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Fills the SEO cell of each term row, once per page.
 *
 * KB passes the page's terms keyed by term ID. The cell only says whether
 * the current user may open the SEO drawer for the term
 * ({@see DrawerAccess::can_open_term()}), which is what the Edit SEO button
 * and row action need, so no term meta is read.
 *
 * @since 1.0.0
 */
final class TermExtensionData {

    /**
     * Hook the KB term data batch filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'licensio_kb_term_extension_data_batch', array( $this, 'fill' ), 10, 3 );
    }

    /**
     * Add the SEO cell of every term of a page.
     *
     * Leaves the data alone when the SEO column is not shown.
     *
     * @since 1.0.0
     *
     * @param mixed $data  Term ID to column key to cell data.
     * @param mixed $terms The page's terms, keyed by term ID.
     * @param mixed $keys  The visible extension column keys.
     *
     * @return mixed The data, with each term's SEO cell.
     */
    public function fill( $data, $terms, $keys ) {
        if ( ! is_array( $data ) || ! is_array( $terms ) || ! in_array( TermColumns::KEY, (array) $keys, true ) ) {
            return $data;
        }

        foreach ( array_keys( $terms ) as $id ) {
            $id = (int) $id;

            $data[ $id ][ TermColumns::KEY ] = array( 'can_edit' => DrawerAccess::can_open_term( $id ) );
        }

        return $data;
    }
}
