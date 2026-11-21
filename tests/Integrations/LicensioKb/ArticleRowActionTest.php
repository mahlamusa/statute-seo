<?php
/**
 * Tests for ArticleRowAction.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Mockery;
use StatuteSeo\Integrations\LicensioKb\ArticleRowAction;

/**
 * The Edit SEO row action is declared on the Articles app with KB's default
 * capability.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\ArticleRowAction
 */
class ArticleRowActionTest extends LicensioKbTestCase {

    /**
     * The action is added to the Articles app with its label only.
     *
     * No capability is passed, so KB applies its Articles app capability;
     * the per-row edit rule is left to the script.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_edit_seo_to_the_articles_app(): void {
        $registry = Mockery::mock( 'Licensio_KB_Extensions' );
        $registry->shouldReceive( 'add_row_action' )
            ->once()
            ->with( 'articles', 'statute-seo/edit', array( 'label' => 'Edit SEO' ) )
            ->andReturn( true );
        $registry->shouldNotReceive( 'add_column', 'add_filter', 'add_bulk_action' );

        ( new ArticleRowAction() )->register( $registry );
    }
}
