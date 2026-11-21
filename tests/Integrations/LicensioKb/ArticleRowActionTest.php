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
use StatuteSeo\RoleManager\AiActionsCapability;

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
     * The action is added to the Articles app for users who may use the drawer.
     *
     * The drawer's routes need the Content Optimizer capability or
     * manage_options, so KB is given that rule's meta capability; the per-row
     * edit rule is left to the script.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_edit_seo_to_the_articles_app(): void {
        $registry = Mockery::mock( 'Licensio_KB_Extensions' );
        $registry->shouldReceive( 'add_row_action' )
            ->once()
            ->with(
                'articles',
                'statute-seo/edit',
                array(
                    'label'      => 'Edit SEO',
                    'capability' => AiActionsCapability::NAME,
                )
            )
            ->andReturn( true );
        $registry->shouldNotReceive( 'add_column', 'add_filter', 'add_bulk_action' );

        ( new ArticleRowAction() )->register( $registry );
    }
}
