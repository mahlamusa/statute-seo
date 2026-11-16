<?php
/**
 * ImportedRedirectWriter — saves redirects imported from another SEO plugin.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Save imported redirect rules to the Statute SEO Redirections table.
 *
 * Importers read redirect rules in their source plugin's format and pass them
 * here as plain source, target and status code triples. Every rule goes
 * through RedirectionService, so it gets the same validation as a redirect
 * added by hand, and a source URL that already has a Statute SEO redirect is
 * left as it is.
 *
 * @since 1.0.0
 */
class ImportedRedirectWriter {

    /**
     * Service that validates and stores redirect rules.
     *
     * @since 1.0.0
     *
     * @var RedirectionService
     */
    private RedirectionService $redirections;

    /**
     * Set up the writer.
     *
     * @since 1.0.0
     *
     * @param RedirectionService $redirections Service that validates and stores redirect rules.
     */
    public function __construct( RedirectionService $redirections ) {
        $this->redirections = $redirections;
    }

    /**
     * Save a list of imported redirect rules.
     *
     * The source is reduced to a root-relative path (with query string) without
     * a trailing slash, as the Redirections table expects. Redirections match
     * sources with or without a trailing slash, so a rule whose source already
     * has a redirect in either form is skipped. The rest are saved through
     * {@see RedirectionService::import()}, which also skips duplicates and
     * rules that fail validation. Skipped rules are counted in the total only.
     *
     * @since 1.0.0
     *
     * @param array<int, array{source: string, target: string, code: int}> $rules Imported rules.
     *
     * @return array{migrated: int, total: int} Saved rules and rules seen.
     */
    public function import( array $rules ): array {
        $rows = array();
        foreach ( $rules as $rule ) {
            $source = self::to_source_path( $rule['source'] );
            if ( '' === $source || $this->redirections->exists( $source . '/' ) ) {
                continue;
            }
            $rows[] = array(
                'source_url'  => $source,
                'target_url'  => $rule['target'],
                'header_code' => $rule['code'],
                'status'      => 'active',
            );
        }
        $result = $this->redirections->import( $rows );

        return array(
            'migrated' => $result['created'],
            'total'    => count( $rules ),
        );
    }

    /**
     * Turn an imported source URL or path into a root-relative path.
     *
     * @since 1.0.0
     *
     * @param string $source Source URL, absolute or relative, with or without a leading slash.
     *
     * @return string Path starting with a slash and without a trailing slash, or an
     *                empty string when no path is left (the site root is not redirected).
     */
    private static function to_source_path( string $source ): string {
        $source = trim( $source );
        if ( false !== strpos( $source, '://' ) ) {
            $path   = (string) wp_parse_url( $source, PHP_URL_PATH );
            $query  = (string) wp_parse_url( $source, PHP_URL_QUERY );
            $source = '' === $query ? $path : $path . '?' . $query;
        }
        $parts = explode( '?', $source, 2 );
        $path  = trim( $parts[0], '/' );
        if ( '' === $path ) {
            return '';
        }

        return '/' . $path . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
    }
}
