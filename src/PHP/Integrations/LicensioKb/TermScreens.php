<?php
/**
 * The Licensio Knowledge Base term screens that get Statute SEO.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the KB Categories and Tags apps to their taxonomies, and keeps the
 * ones whose terms have Statute SEO.
 *
 * Statute SEO gives SEO to the terms of every public taxonomy, as the term
 * list column and the drawer do. Read it after `init`, when KB has
 * registered its taxonomies.
 *
 * @since 1.0.0
 */
final class TermScreens {

    /**
     * KB term screen to taxonomy.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const TAXONOMIES = array(
        'categories' => 'licensio_category',
        'tags'       => 'licensio_tag',
    );

    /**
     * The KB term screens whose taxonomy has Statute SEO.
     *
     * @since 1.0.0
     *
     * @return string[] The screens.
     */
    public static function with_seo(): array {
        $public = get_taxonomies( array( 'public' => true ), 'names' );

        return array_keys(
            array_filter(
                self::TAXONOMIES,
                static function ( string $taxonomy ) use ( $public ): bool {
                    return in_array( $taxonomy, $public, true );
                }
            )
        );
    }
}
