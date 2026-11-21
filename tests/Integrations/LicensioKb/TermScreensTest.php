<?php
/**
 * Tests for TermColumns, TermRowAction and TermScreens.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Integrations\LicensioKb\LicensioKbIntegration;
use StatuteSeo\Integrations\LicensioKb\TermColumns;
use StatuteSeo\Integrations\LicensioKb\TermRowAction;
use StatuteSeo\Integrations\LicensioKb\TermScreens;

/**
 * The SEO column and the Edit SEO row action are declared on the KB
 * Categories and Tags screens whose taxonomy is public, the column visible
 * by default.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\TermColumns
 * @covers \StatuteSeo\Integrations\LicensioKb\TermRowAction
 * @covers \StatuteSeo\Integrations\LicensioKb\TermScreens
 */
class TermScreensTest extends LicensioKbTestCase {

    /**
     * Make some taxonomies public.
     *
     * @since 1.0.0
     *
     * @param string[] $taxonomies Taxonomy names.
     *
     * @return void
     */
    private function public_taxonomies( array $taxonomies ): void {
        Functions\when( 'get_taxonomies' )->justReturn( array_combine( $taxonomies, $taxonomies ) );
    }

    /**
     * A registry spy that records each declaration.
     *
     * @since 1.0.0
     *
     * @param array<int, array<int, mixed>> $calls Receives method, screen, key and args of each call.
     *
     * @return Mockery\MockInterface The registry.
     */
    private function registry( array &$calls ) {
        $registry = Mockery::mock( 'Licensio_KB_Extensions' );
        foreach ( array( 'add_column', 'add_filter', 'add_bulk_action', 'add_row_action' ) as $method ) {
            $registry->shouldReceive( $method )->andReturnUsing(
                static function ( $screen, $key, $args ) use ( &$calls, $method ) {
                    $calls[] = array( $method, $screen, $key, $args );

                    return true;
                }
            );
        }

        return $registry;
    }

    /**
     * Both KB term screens have SEO when their taxonomies are public.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_both_screens_with_public_taxonomies(): void {
        $this->public_taxonomies( array( 'category', 'licensio_category', 'licensio_tag' ) );

        $this->assertSame( array( 'categories', 'tags' ), TermScreens::with_seo() );
    }

    /**
     * A KB taxonomy that is not public, or not registered, has no SEO.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_taxonomies_that_are_not_public(): void {
        $this->public_taxonomies( array( 'category', 'licensio_tag' ) );

        $this->assertSame( array( 'tags' ), TermScreens::with_seo() );
    }

    /**
     * The column is declared visible by default on each screen, with only a label and that flag.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_declares_the_column_visible_by_default(): void {
        $this->public_taxonomies( array( 'licensio_category', 'licensio_tag' ) );
        $calls = array();

        ( new TermColumns() )->register( $this->registry( $calls ) );

        $args = array(
            'label'           => 'SEO',
            'default_visible' => true,
        );
        $this->assertSame(
            array(
                array( 'add_column', 'categories', 'statute-seo/seo', $args ),
                array( 'add_column', 'tags', 'statute-seo/seo', $args ),
            ),
            $calls
        );
    }

    /**
     * The row action is declared on each screen with KB's default capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_declares_the_row_action(): void {
        $this->public_taxonomies( array( 'licensio_category', 'licensio_tag' ) );
        $calls = array();

        ( new TermRowAction() )->register( $this->registry( $calls ) );

        $this->assertSame(
            array(
                array( 'add_row_action', 'categories', 'statute-seo/edit', array( 'label' => 'Edit SEO' ) ),
                array( 'add_row_action', 'tags', 'statute-seo/edit', array( 'label' => 'Edit SEO' ) ),
            ),
            $calls
        );
    }

    /**
     * Nothing is declared on a screen whose taxonomy has no SEO.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_declares_nothing_without_public_taxonomies(): void {
        $calls    = array();
        $registry = $this->registry( $calls );

        ( new TermColumns() )->register( $registry );
        ( new TermRowAction() )->register( $registry );

        $this->assertSame( array(), $calls );
    }

    /**
     * The active integration declares the term column and row action next to the article columns.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_integration_declares_the_term_extensions_when_active(): void {
        $this->define_api();
        $this->track( array( LicensioKbIntegration::POST_TYPE ) );
        Functions\when( 'get_taxonomies' )->justReturn( array( 'licensio_category' => 'licensio_category' ) );
        $calls = array();

        ( new LicensioKbIntegration() )->register_extensions( $this->registry( $calls ) );

        $terms = array_values(
            array_filter(
                $calls,
                static function ( array $call ): bool {
                    return 'articles' !== $call[1];
                }
            )
        );
        $this->assertSame(
            array(
                array( 'add_column', 'categories', TermColumns::KEY ),
                array( 'add_row_action', 'categories', TermRowAction::KEY ),
            ),
            array_map(
                static function ( array $call ): array {
                    return array_slice( $call, 0, 3 );
                },
                $terms
            )
        );
    }
}
