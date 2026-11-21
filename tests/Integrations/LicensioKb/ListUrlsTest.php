<?php
/**
 * Tests for ListUrls.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Functions;
use StatuteSeo\Integrations\LicensioKb\ListUrls;
use StatuteSeo\Services\SeoFilterQuery;

/**
 * Every post type, KB articles included, links to its core list with the
 * SEO filter, whatever the KB version.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\ListUrls
 */
class ListUrlsTest extends LicensioKbTestCase {

    /**
     * Stub the admin URL and query arg builders.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();

        Functions\when( 'admin_url' )->alias(
            static function ( $path = '' ): string {
                return 'https://example.test/wp-admin/' . $path;
            }
        );
        Functions\when( 'add_query_arg' )->alias(
            static function ( array $args, string $url ): string {
                $pairs = array();
                foreach ( $args as $key => $value ) {
                    $pairs[] = $key . '=' . $value;
                }

                return $url . '?' . implode( '&', $pairs );
            }
        );
    }

    /**
     * Other post types link to their core list with the filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_types_link_to_their_core_list(): void {
        $this->assertSame(
            'https://example.test/wp-admin/edit.php?post_type=page&post_status=publish&seo_filter=missing_meta',
            ListUrls::url( 'page', 'missing_meta' )
        );
    }

    /**
     * KB articles link to their core list, which KB maps into its Articles app.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_kb_articles_link_to_their_core_list(): void {
        $this->assertSame(
            'https://example.test/wp-admin/edit.php?post_type=licensio_article&post_status=publish&seo_filter=low_score',
            ListUrls::url( 'licensio_article', 'low_score' )
        );
    }

    /**
     * Every post type gets a URL for every filter key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_for_types_covers_every_type_and_filter(): void {
        $urls = ListUrls::for_types( array( 'post', 'licensio_article' ) );

        $this->assertSame( array( 'post', 'licensio_article' ), array_keys( $urls ) );
        $this->assertSame( SeoFilterQuery::KEYS, array_keys( $urls['post'] ) );
        $this->assertSame( SeoFilterQuery::KEYS, array_keys( $urls['licensio_article'] ) );
        $this->assertSame(
            'https://example.test/wp-admin/edit.php?post_type=licensio_article&post_status=publish&seo_filter=not_optimised',
            $urls['licensio_article']['not_optimised']
        );
    }
}
