<?php
namespace SeoMaestro\Services\Audit;

/**
 * Normalize external audit API responses into the internal audit result format.
 */
class ResultNormalizer {

    /**
     * Normalize Ahrefs API response.
     *
     * @param array $response Ahrefs API response body.
     * @return array{score: int, criteria: array, date: string, findings: array, source: string}
     */
    public static function normalize_ahrefs( array $response ): array {
        $criteria = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
        );
        $findings = array();

        $domain_rating = isset( $response['domain_rating'] ) ? (int) $response['domain_rating'] : 0;
        $backlinks     = isset( $response['backlinks'] ) ? (int) $response['backlinks'] : 0;
        $ref_domains   = isset( $response['referring_domains'] ) ? (int) $response['referring_domains'] : 0;

        $criteria['additional'][] = self::criterion(
            'ahrefs_domain_rating',
            $domain_rating >= 30 ? 'pass' : ( $domain_rating >= 10 ? 'warning' : 'fail' ),
            sprintf( 'Domain Rating: %d', $domain_rating )
        );
        $criteria['additional'][] = self::criterion(
            'ahrefs_backlinks',
            $backlinks > 0 ? 'pass' : 'fail',
            sprintf( 'Backlinks: %d', $backlinks )
        );
        $criteria['additional'][] = self::criterion(
            'ahrefs_referring_domains',
            $ref_domains > 0 ? 'pass' : 'fail',
            sprintf( 'Referring Domains: %d', $ref_domains )
        );

        if ( ! empty( $response['issues'] ) && is_array( $response['issues'] ) ) {
            foreach ( $response['issues'] as $issue ) {
                $findings[] = array(
                    'type'    => 'additional',
                    'message' => is_string( $issue ) ? $issue : ( isset( $issue['message'] ) ? $issue['message'] : '' ),
                );
            }
        }

        $score = self::compute_score( $criteria );

        return array(
            'score'    => $score,
            'criteria' => $criteria,
            'date'     => current_time( 'mysql' ),
            'findings' => $findings,
            'source'   => 'ahrefs',
        );
    }

    /**
     * Normalize SEMrush API response.
     *
     * @param array $response SEMrush API response body.
     * @return array{score: int, criteria: array, date: string, findings: array, source: string}
     */
    public static function normalize_semrush( array $response ): array {
        $criteria = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
        );
        $findings = array();

        $health_score  = isset( $response['site_health_score'] ) ? (int) $response['site_health_score'] : 0;
        $total_issues  = isset( $response['total_issues'] ) ? (int) $response['total_issues'] : 0;
        $pages_crawled = isset( $response['pages_crawled'] ) ? (int) $response['pages_crawled'] : 0;

        $criteria['basic_seo'][]  = self::criterion(
            'semrush_health_score',
            $health_score >= 80 ? 'pass' : ( $health_score >= 50 ? 'warning' : 'fail' ),
            sprintf( 'Site Health Score: %d%%', $health_score )
        );
        $criteria['basic_seo'][]  = self::criterion(
            'semrush_issues',
            0 === $total_issues ? 'pass' : ( $total_issues <= 10 ? 'warning' : 'fail' ),
            sprintf( 'Total Issues: %d', $total_issues )
        );
        $criteria['additional'][] = self::criterion(
            'semrush_pages_crawled',
            $pages_crawled > 0 ? 'pass' : 'warning',
            sprintf( 'Pages Crawled: %d', $pages_crawled )
        );

        if ( ! empty( $response['issues'] ) && is_array( $response['issues'] ) ) {
            foreach ( $response['issues'] as $issue ) {
                $findings[] = array(
                    'type'    => 'basic_seo',
                    'message' => is_string( $issue ) ? $issue : ( isset( $issue['message'] ) ? $issue['message'] : '' ),
                );
            }
        }

        $score = $health_score > 0 ? max( 0, min( 100, $health_score ) ) : self::compute_score( $criteria );

        return array(
            'score'    => $score,
            'criteria' => $criteria,
            'date'     => current_time( 'mysql' ),
            'findings' => $findings,
            'source'   => 'semrush',
        );
    }

    /**
     * Normalize Moz API response.
     *
     * @param array $response Moz API response body.
     * @return array{score: int, criteria: array, date: string, findings: array, source: string}
     */
    public static function normalize_moz( array $response ): array {
        $criteria = array(
            'basic_seo'           => array(),
            'additional'          => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
        );
        $findings = array();

        $domain_authority = isset( $response['domain_authority'] ) ? (int) $response['domain_authority'] : 0;
        $page_authority   = isset( $response['page_authority'] ) ? (int) $response['page_authority'] : 0;
        $spam_score       = isset( $response['spam_score'] ) ? (float) $response['spam_score'] : 0;

        $criteria['additional'][] = self::criterion(
            'moz_domain_authority',
            $domain_authority >= 30 ? 'pass' : ( $domain_authority >= 10 ? 'warning' : 'fail' ),
            sprintf( 'Domain Authority: %d', $domain_authority )
        );
        $criteria['additional'][] = self::criterion(
            'moz_page_authority',
            $page_authority >= 30 ? 'pass' : ( $page_authority >= 10 ? 'warning' : 'fail' ),
            sprintf( 'Page Authority: %d', $page_authority )
        );
        $criteria['additional'][] = self::criterion(
            'moz_spam_score',
            $spam_score <= 30 ? 'pass' : ( $spam_score <= 60 ? 'warning' : 'fail' ),
            sprintf( 'Spam Score: %.0f%%', $spam_score )
        );

        if ( ! empty( $response['issues'] ) && is_array( $response['issues'] ) ) {
            foreach ( $response['issues'] as $issue ) {
                $findings[] = array(
                    'type'    => 'additional',
                    'message' => is_string( $issue ) ? $issue : ( isset( $issue['message'] ) ? $issue['message'] : '' ),
                );
            }
        }

        $score = $domain_authority > 0 ? max( 0, min( 100, $domain_authority ) ) : self::compute_score( $criteria );

        return array(
            'score'    => $score,
            'criteria' => $criteria,
            'date'     => current_time( 'mysql' ),
            'findings' => $findings,
            'source'   => 'moz',
        );
    }

    /**
     * Build a single criterion array.
     *
     * @param string $id      Criterion identifier.
     * @param string $status  pass, warning, fail, or info.
     * @param string $message Human-readable message.
     * @return array{id: string, label: string, status: string, message: string}
     */
    private static function criterion( string $id, string $status, string $message ): array {
        return array(
            'id'      => $id,
            'label'   => $message,
            'status'  => $status,
            'message' => $message,
        );
    }

    /**
     * Compute score from criteria (pass/total percentage).
     *
     * @param array<string, array> $criteria Criteria by section.
     * @return int Score 0-100.
     */
    private static function compute_score( array $criteria ): int {
        $total  = 0;
        $passed = 0;
        foreach ( $criteria as $items ) {
            foreach ( $items as $c ) {
                if ( isset( $c['status'] ) && 'info' === $c['status'] ) {
                    continue;
                }
                ++$total;
                if ( isset( $c['status'] ) && 'pass' === $c['status'] ) {
                    ++$passed;
                }
            }
        }
        $score = $total > 0 ? (int) round( ( $passed / $total ) * 100 ) : 0;
        return max( 0, min( 100, $score ) );
    }
}
