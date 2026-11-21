<?php
/**
 * Tests for ArticleColumns.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Mockery;
use StatuteSeo\Integrations\LicensioKb\ArticleColumns;
use StatuteSeo\Settings;

/**
 * The SEO columns are declared on the Articles screen, shown by default in a
 * Statute SEO group, with only the score sortable; Links follows the Link
 * Counter module.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\ArticleColumns
 */
class ArticleColumnsTest extends LicensioKbTestCase {

    /**
     * Declare the columns on a registry spy.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> Column key to the arguments it was declared with.
     */
    private function declared(): array {
        $columns  = array();
        $registry = Mockery::mock( 'Licensio_KB_Extensions' );
        $registry->shouldReceive( 'add_column' )->andReturnUsing(
            static function ( $screen, $key, $args ) use ( &$columns ) {
                $columns[ $key ] = array( 'screen' => $screen ) + $args;

                return true;
            }
        );

        ( new ArticleColumns() )->register( $registry );

        return $columns;
    }

    /**
     * All five columns are declared, in order, with the Link Counter module on by default.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_declares_every_column_by_default(): void {
        $columns = $this->declared();

        $this->assertSame( ArticleColumns::KEYS, array_keys( $columns ) );
        $this->assertSame(
            array(
                'screen'          => 'articles',
                'label'           => 'SEO Score',
                'group'           => 'Statute SEO',
                'default_visible' => true,
                'sortable'        => true,
            ),
            $columns[ ArticleColumns::SCORE ]
        );
        $this->assertSame( 'Links', $columns[ ArticleColumns::LINKS ]['label'] );

        foreach ( $columns as $key => $args ) {
            $this->assertSame( 'articles', $args['screen'], $key );
            $this->assertSame( 'Statute SEO', $args['group'], $key );
            $this->assertTrue( $args['default_visible'], $key );
            $this->assertSame( ArticleColumns::SCORE === $key, $args['sortable'], $key );
            $this->assertArrayNotHasKey( 'capability', $args, $key );
        }
    }

    /**
     * Without the Link Counter module there is no Links column, as on the Posts list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_out_links_without_the_link_counter(): void {
        $this->options[ Settings::OPTION_KEY ] = array( 'modules' => array( 'enabled' => array( 'sitemap' ) ) );

        $this->assertSame(
            array( ArticleColumns::SCORE, ArticleColumns::TITLE, ArticleColumns::DESC, ArticleColumns::DETAILS ),
            array_keys( $this->declared() )
        );
    }
}
