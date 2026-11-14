<?php
/**
 * Tests for the Links column in the post list tables.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\LinkCountColumn;
use StatuteSeo\Frontend\LinkCounter;

/**
 * The Link Counter module stores link counts on save; the Links column is
 * where they are shown.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\LinkCountColumn
 */
class LinkCountColumnTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_html__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Stub the stored link counts.
     *
     * @since 1.0.0
     *
     * @param mixed $internal Stored internal link count.
     * @param mixed $external Stored external link count.
     *
     * @return void
     */
    private function stub_counts( $internal, $external ): void {
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) use ( $internal, $external ) {
                return LinkCounter::META_INTERNAL_LINKS === $key ? $internal : $external;
            }
        );
    }

    /**
     * The column is added to the list table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_the_links_column(): void {
        $columns = ( new LinkCountColumn() )->add_column( array( 'title' => 'Title' ) );

        $this->assertSame( 'Links', $columns[ LinkCountColumn::COLUMN ] );
    }

    /**
     * Stored counts are printed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_prints_the_stored_counts(): void {
        $this->stub_counts( '3', '1' );

        ob_start();
        ( new LinkCountColumn() )->render_column( LinkCountColumn::COLUMN, 7 );

        $this->assertSame( '3 internal, 1 external', ob_get_clean() );
    }

    /**
     * A post not saved since the module was turned on shows a dash.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_prints_a_dash_when_no_counts_are_stored(): void {
        $this->stub_counts( '', '' );

        ob_start();
        ( new LinkCountColumn() )->render_column( LinkCountColumn::COLUMN, 7 );

        $this->assertSame( '&mdash;', ob_get_clean() );
    }

    /**
     * Other columns are left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_other_columns(): void {
        ob_start();
        ( new LinkCountColumn() )->render_column( 'title', 7 );

        $this->assertSame( '', ob_get_clean() );
    }
}
