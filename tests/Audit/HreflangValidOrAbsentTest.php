<?php

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Audit\Criteria\HreflangValidOrAbsent;
use stdClass;
use WP_Post;

/**
 * Tests for the hreflang audit criterion.
 *
 * @since 1.0.0
 */
class HreflangValidOrAbsentTest extends TestCase {

    /**
     * Stub the WordPress functions the criterion calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_html' )->returnArg();
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/page/' );
        Functions\when( 'add_query_arg' )->justReturn( 'https://example.test/page/?statute_seo_audit=1' );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Evaluate the criterion against a fetched page body.
     *
     * @since 1.0.0
     *
     * @param string $body The page HTML.
     *
     * @return CriterionResult
     */
    private function result_for( string $body ): CriterionResult {
        Functions\when( 'get_site_transient' )->justReturn(
            array(
                'code' => 200,
                'body' => $body,
                'size' => strlen( $body ),
            )
        );

        $post     = new WP_Post( new stdClass() );
        $post->ID = 7;
        $ctx      = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();

        return ( new HreflangValidOrAbsent() )->evaluate( $post, $ctx );
    }

    /**
     * Build hreflang link tags.
     *
     * @since 1.0.0
     *
     * @param string[] $codes The hreflang values.
     *
     * @return string
     */
    private function links( array $codes ): string {
        $html = '';
        foreach ( $codes as $code ) {
            $html .= '<link rel="alternate" hreflang="' . $code . '" href="https://example.test/" />';
        }
        return $html;
    }

    /**
     * A page without hreflang tags passes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_page_without_hreflang_passes(): void {
        $this->assertSame( 'pass', $this->result_for( '<head></head>' )->status );
    }

    /**
     * Valid codes pass whatever their case.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_valid_codes_in_any_case_pass(): void {
        $result = $this->result_for( $this->links( array( 'en-gb', 'EN-GB', 'zh-hant-TW', 'X-Default' ) ) );

        $this->assertSame( 'pass', $result->status );
    }

    /**
     * One invalid code fails the check and is named in the message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_one_invalid_code_fails_and_is_named(): void {
        $result = $this->result_for( $this->links( array( 'en', 'en_GB', 'x-default' ) ) );

        $this->assertSame( 'fail', $result->status );
        $this->assertSame( 'Invalid hreflang language code: en_GB', $result->message );
    }

    /**
     * A numeric region fails with the Google reason.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_numeric_region_fails_with_reason(): void {
        $result = $this->result_for( $this->links( array( 'en', 'es-419' ) ) );

        $this->assertSame( 'fail', $result->status );
        $this->assertStringContainsString( 'es-419', $result->message );
        $this->assertStringContainsString( 'ISO 3166-1 alpha-2', $result->message );
    }

    /**
     * A three-letter language with no two-letter code warns with the Google reason.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_three_letter_only_language_warns_with_reason(): void {
        $result = $this->result_for( $this->links( array( 'en', 'fil', 'x-default' ) ) );

        $this->assertSame( 'warning', $result->status );
        $this->assertStringContainsString( 'fil', $result->message );
        $this->assertStringContainsString( 'Google ignores it', $result->message );
        $this->assertStringContainsString( 'no two-letter ISO 639-1 code', $result->message );
    }

    /**
     * Any ISO 639-2 code with a two-letter code fails and names that code.
     *
     * @since 1.0.0
     *
     * @dataProvider replaceable_codes
     *
     * @param string $code Hreflang code.
     * @param string $two  Expected two-letter code.
     *
     * @return void
     */
    public function test_iso_639_2_code_fails_and_names_two_letter_code( string $code, string $two ): void {
        $result = $this->result_for( $this->links( array( $code ) ) );

        $this->assertSame( 'fail', $result->status );
        $this->assertStringContainsString( 'Use the two-letter code ' . $two . ' instead.', $result->message );
    }

    /**
     * Three-letter codes, terminology and bibliographic, with their two-letter code.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function replaceable_codes(): array {
        return array(
            'terminology code'           => array( 'eng', 'en' ),
            'terminology code, region'   => array( 'fra-CA', 'fr' ),
            'bibliographic code'         => array( 'fre', 'fr' ),
            'bibliographic code, region' => array( 'GER-at', 'de' ),
        );
    }

    /**
     * A three-letter language with a two-letter code fails and names that code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_replaceable_language_fails_and_names_two_letter_code(): void {
        $result = $this->result_for( $this->links( array( 'en', 'bel-BY' ) ) );

        $this->assertSame( 'fail', $result->status );
        $this->assertStringContainsString( 'bel-BY', $result->message );
        $this->assertStringContainsString( 'Use the two-letter code be instead.', $result->message );
    }

    /**
     * A failing code wins over an earlier three-letter warning.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failure_wins_over_earlier_warning(): void {
        $result = $this->result_for( $this->links( array( 'fil', 'en_GB' ) ) );

        $this->assertSame( 'fail', $result->status );
        $this->assertSame( 'Invalid hreflang language code: en_GB', $result->message );
    }
}
