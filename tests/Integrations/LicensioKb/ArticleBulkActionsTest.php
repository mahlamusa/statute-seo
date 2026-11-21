<?php
/**
 * Tests for ArticleBulkActions.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use StatuteSeo\Integrations\LicensioKb\ArticleBulkActions;
use StatuteSeo\RoleManager\AiActionsCapability;

/**
 * The KB Articles app gets the three Posts list SEO bulk actions, with the
 * Posts list capability rules.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\ArticleBulkActions
 */
class ArticleBulkActionsTest extends LicensioKbTestCase {

    /**
     * The AI actions need the AI actions capability; the audit keeps KB's default.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_declares_the_bulk_actions_with_their_capabilities(): void {
        $registry = new class() {

            /**
             * Declared bulk actions.
             *
             * @since 1.0.0
             *
             * @var array<int, array<int, mixed>>
             */
            public array $declared = array();

            /**
             * Record a bulk action.
             *
             * @since 1.0.0
             *
             * @param string               $screen The screen.
             * @param string               $key    The key.
             * @param array<string, mixed> $args   The args.
             *
             * @return bool Always true.
             */
            public function add_bulk_action( $screen, $key, array $args ): bool {
                $this->declared[] = array( $screen, $key, $args );
                return true;
            }
        };

        ( new ArticleBulkActions() )->register( $registry );

        $this->assertSame(
            array(
                array(
                    'articles',
                    'statute-seo/optimize',
                    array(
                        'label'      => 'Optimize SEO',
                        'capability' => AiActionsCapability::NAME,
                    ),
                ),
                array(
                    'articles',
                    'statute-seo/meta',
                    array(
                        'label'      => 'Generate SEO titles and descriptions',
                        'capability' => AiActionsCapability::NAME,
                    ),
                ),
                array( 'articles', 'statute-seo/audit', array( 'label' => 'Run SEO Audit' ) ),
            ),
            $registry->declared
        );
    }
}
