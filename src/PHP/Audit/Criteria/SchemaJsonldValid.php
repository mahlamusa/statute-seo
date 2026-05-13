<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Validates that the post has valid JSON-LD schema markup.
 *
 * Fetches the rendered post URL (using ?statute_seo_audit=1 to bypass caches)
 * and parses all <script type="application/ld+json"> blocks.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class SchemaJsonldValid extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'schema_jsonld_valid';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'technical';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 7;
    }

    /**
     * Evaluate JSON-LD schema validity by fetching the rendered page.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $permalink = get_permalink( $post->ID );
        if ( ! $permalink ) {
            return $this->info( __( 'Could not determine post URL.', 'statute-seo' ) );
        }

        $url    = add_query_arg( 'statute_seo_audit', '1', $permalink );
        $result = $ctx->get( $url );

        if ( -1 === $result['code'] ) {
            /* translators: %s is the URL */
            return $this->info( sprintf( __( 'Could not reach %s to check', 'statute-seo' ), $permalink ) );
        }

        $body = $result['body'];

        if ( ! preg_match_all( '/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $body, $matches ) ) {
            return $this->fail( __( 'No JSON-LD schema blocks found on this page.', 'statute-seo' ) );
        }

        $has_invalid = false;
        foreach ( $matches[1] as $json_block ) {
            $decoded = json_decode( trim( $json_block ), true );
            if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
                $has_invalid = true;
                break;
            }
        }

        if ( $has_invalid ) {
            return $this->warning( __( 'One or more JSON-LD schema blocks are malformed.', 'statute-seo' ) );
        }

        return $this->pass( __( 'JSON-LD schema is present and valid.', 'statute-seo' ) );
    }
}
