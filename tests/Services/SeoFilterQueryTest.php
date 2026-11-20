<?php
/**
 * Tests for SeoFilterQuery.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\SeoFilterQuery;

/**
 * Each SEO filter key maps to the same meta query the posts list has always used.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\SeoFilterQuery
 */
class SeoFilterQueryTest extends TestCase {

    /**
     * The four filter keys are known, in display order.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keys(): void {
        $this->assertSame( array( 'missing_focus_keyword', 'missing_meta', 'low_score', 'not_optimised' ), SeoFilterQuery::KEYS );

        foreach ( SeoFilterQuery::KEYS as $key ) {
            $this->assertTrue( SeoFilterQuery::is_valid( $key ), $key );
        }
        $this->assertFalse( SeoFilterQuery::is_valid( 'unknown' ) );
        $this->assertFalse( SeoFilterQuery::is_valid( '' ) );
    }

    /**
     * Missing focus keyword matches no meta, an empty value or an empty serialized list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_focus_keyword(): void {
        $this->assertSame(
            array(
                'relation' => 'OR',
                array(
                    'key'     => '_statute_seo_focus_keywords',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key'     => '_statute_seo_focus_keywords',
                    'value'   => '',
                    'compare' => '=',
                ),
                array(
                    'key'     => '_statute_seo_focus_keywords',
                    'value'   => 'a:0:{}',
                    'compare' => '=',
                ),
            ),
            SeoFilterQuery::clause( 'missing_focus_keyword' )
        );
    }

    /**
     * Missing meta matches no meta description or an empty one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_meta(): void {
        $this->assertSame(
            array(
                'relation' => 'OR',
                array(
                    'key'     => '_statute_seo_meta_description',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key'     => '_statute_seo_meta_description',
                    'value'   => '',
                    'compare' => '=',
                ),
            ),
            SeoFilterQuery::clause( 'missing_meta' )
        );
    }

    /**
     * Low score matches a numeric score under 40.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_low_score(): void {
        $this->assertSame(
            array(
                'key'     => '_statute_seo_score',
                'value'   => 40,
                'type'    => 'NUMERIC',
                'compare' => '<',
            ),
            SeoFilterQuery::clause( 'low_score' )
        );
    }

    /**
     * Not optimised matches no SEO title or an empty one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_not_optimised(): void {
        $this->assertSame(
            array(
                'relation' => 'OR',
                array(
                    'key'     => '_statute_seo_title',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key'     => '_statute_seo_title',
                    'value'   => '',
                    'compare' => '=',
                ),
            ),
            SeoFilterQuery::clause( 'not_optimised' )
        );
    }

    /**
     * An unknown key gives no clause.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unknown_key_gives_no_clause(): void {
        $this->assertSame( array(), SeoFilterQuery::clause( 'unknown' ) );
        $this->assertSame( array(), SeoFilterQuery::clause( '' ) );
    }
}
