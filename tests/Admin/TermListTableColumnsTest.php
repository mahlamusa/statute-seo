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
}
