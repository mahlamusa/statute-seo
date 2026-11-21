<?php
/**
 * SEO columns of the Licensio Knowledge Base Articles app.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the SEO Score, SEO Title, SEO Desc, SEO Details and Links columns
 * of the KB Articles app, the same columns the Posts list has.
 *
 * Every column shows by default, in a "Statute SEO" group of the column
 * picker, to everyone who may open the Articles app. Users who may not open
 * the SEO drawer for an article still see its cells, read-only. Links is declared only while
 * the Link Counter module is on, as on the Posts list.
 *
 * @since 1.0.0
 */
final class ArticleColumns {

    /**
     * The KB screen the columns are added to.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SCREEN = 'articles';

    /**
     * SEO Score column key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SCORE = 'statute-seo/score';

    /**
     * SEO Title column key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TITLE = 'statute-seo/title';

    /**
     * SEO Desc column key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DESC = 'statute-seo/desc';

    /**
     * SEO Details column key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DETAILS = 'statute-seo/details';

    /**
     * Links column key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LINKS = 'statute-seo/links';

    /**
     * Every column key, in column order.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const KEYS = array( self::SCORE, self::TITLE, self::DESC, self::DETAILS, self::LINKS );

    /**
     * Declare the columns on the KB registry.
     *
     * @since 1.0.0
     *
     * @param object $registry The Licensio_KB_Extensions registry.
     *
     * @return void
     */
    public function register( $registry ): void {
        foreach ( $this->labels() as $key => $label ) {
            $registry->add_column(
                self::SCREEN,
                $key,
                array(
                    'label'           => $label,
                    'group'           => 'Statute SEO',
                    'default_visible' => true,
                    'sortable'        => self::SCORE === $key,
                )
            );
        }
    }

    /**
     * The heading of each column to declare, keyed by column key.
     *
     * @since 1.0.0
     *
     * @return array<string, string> Column key to heading.
     */
    private function labels(): array {
        $labels = array(
            self::SCORE   => __( 'SEO Score', 'statute-seo' ),
            self::TITLE   => __( 'SEO Title', 'statute-seo' ),
            self::DESC    => __( 'SEO Desc', 'statute-seo' ),
            self::DETAILS => __( 'SEO Details', 'statute-seo' ),
        );

        if ( ModuleRegistry::is_enabled( 'link-counter' ) ) {
            $labels[ self::LINKS ] = __( 'Links', 'statute-seo' );
        }

        return $labels;
    }
}
