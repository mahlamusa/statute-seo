<?php
namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\TermListTableColumns;

/**
 * Covers when the term list SEO column hooks its taxonomies.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\TermListTableColumns
 */
class TermListTableColumnsTest extends TestCase {

    /**
     * Set up Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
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
     * The taxonomies are read on admin_init, after plugins register theirs on init.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_hooks_waits_for_admin_init(): void {
        $columns = new TermListTableColumns();

        Functions\expect( 'get_taxonomies' )->never();

        $columns->register_hooks();

        $this->assertSame( 10, has_action( 'admin_init', array( $columns, 'register_taxonomy_hooks' ) ) );
    }

    /**
     * Every public taxonomy, including one a plugin registers on init, gets the column.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_taxonomy_hooks_adds_the_column_to_each_public_taxonomy(): void {
        $columns = new TermListTableColumns();

        Functions\expect( 'get_taxonomies' )->once()->with( array( 'public' => true ), 'names' )->andReturn(
            array(
                'category'          => 'category',
                'licensio_category' => 'licensio_category',
            )
        );

        $columns->register_taxonomy_hooks();

        foreach ( array( 'category', 'licensio_category' ) as $taxonomy ) {
            $this->assertNotFalse( has_filter( "manage_edit-{$taxonomy}_columns", array( $columns, 'add_column' ) ) );
            $this->assertNotFalse( has_filter( "manage_{$taxonomy}_custom_column", array( $columns, 'render_column' ) ) );
        }
    }

    /**
     * Stub the capabilities of a user who may edit term 4.
     *
     * @since 1.0.0
     *
     * @param bool $optimizer Whether the user has the Content Optimizer capability.
     *
     * @return void
     */
    private function can_edit_term( bool $optimizer ): void {
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();
        Functions\when( 'get_term_meta' )->justReturn( 'Set' );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = null ) use ( $optimizer ): bool {
                if ( 'statute_seo_optimizer' === $cap ) {
                    return $optimizer;
                }

                return 'edit_term' === $cap && 4 === $id;
            }
        );
    }

    /**
     * With the Content Optimizer capability, the chip opens the drawer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_render_column_opens_the_drawer_for_an_optimizer(): void {
        $this->can_edit_term( true );

        $cell = ( new TermListTableColumns() )->render_column( '', TermListTableColumns::COLUMN, 4 );

        $this->assertStringContainsString( 'class="statute-seo-trigger statute-seo-score-chip" data-id="4" data-type="term"', $cell );
    }

    /**
     * Without the Content Optimizer capability or manage_options, the chip is
     * read-only and still shows the score.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_render_column_is_read_only_without_the_optimizer_capability(): void {
        $this->can_edit_term( false );

        $cell = ( new TermListTableColumns() )->render_column( '', TermListTableColumns::COLUMN, 4 );

        $this->assertStringNotContainsString( 'statute-seo-trigger', $cell );
        $this->assertStringContainsString( '<span class="statute-seo-score-chip__num">100</span>', $cell );
    }

    /**
     * A term the user may not edit gets an empty cell.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_render_column_is_empty_for_a_term_the_user_may_not_edit(): void {
        $this->can_edit_term( true );

        $this->assertSame( '', ( new TermListTableColumns() )->render_column( '', TermListTableColumns::COLUMN, 9 ) );
    }
}
