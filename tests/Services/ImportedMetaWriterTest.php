<?php
/**
 * Tests for ImportedMetaWriter.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\ImportedMetaWriter;

/**
 * Checks that imported meta fills only values the user has not set.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\ImportedMetaWriter
 */
class ImportedMetaWriterTest extends TestCase {

    /**
     * In-memory meta rows keyed by "type.id.key".
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Stub the WordPress meta functions with an in-memory store.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();

        Functions\when( 'wp_slash' )->returnArg();
        Functions\when( 'metadata_exists' )->alias(
            function ( $type, $id, $key ) {
                return array_key_exists( $type . '.' . $id . '.' . $key, $this->meta );
            }
        );
        foreach ( array( 'post', 'term', 'user' ) as $type ) {
            Functions\when( 'get_' . $type . '_meta' )->alias(
                function ( $id, $key ) use ( $type ) {
                    return $this->meta[ $type . '.' . $id . '.' . $key ] ?? '';
                }
            );
            Functions\when( 'update_' . $type . '_meta' )->alias(
                function ( $id, $key, $value ) use ( $type ) {
                    $this->meta[ $type . '.' . $id . '.' . $key ] = $value;
                    return true;
                }
            );
        }
    }

    /**
     * Tear down Brain\Monkey.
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
     * A flag the user switched off is stored as an empty string, and an
     * import never turns it back on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_flag_switched_off_is_not_overwritten(): void {
        $this->meta['post.7._statute_seo_pillar_content']  = '';
        $this->meta['term.3._statute_seo_exclude_sitemap'] = '';

        $this->assertFalse( ImportedMetaWriter::fill( 'post', 7, '_statute_seo_pillar_content', true ) );
        $this->assertFalse( ImportedMetaWriter::fill( 'term', 3, '_statute_seo_exclude_sitemap', true ) );
        $this->assertSame( '', $this->meta['post.7._statute_seo_pillar_content'] );
        $this->assertSame( '', $this->meta['term.3._statute_seo_exclude_sitemap'] );
    }

    /**
     * A flag with no meta row is imported.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_flag_without_a_stored_value_is_imported(): void {
        $this->assertTrue( ImportedMetaWriter::fill( 'post', 7, '_statute_seo_pillar_content', true ) );
        $this->assertTrue( $this->meta['post.7._statute_seo_pillar_content'] );
    }

    /**
     * Text meta stored as an empty string is still filled, and a set value is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_text_meta_fills_only_empty_values(): void {
        $this->meta['post.7._statute_seo_title']            = '';
        $this->meta['post.7._statute_seo_meta_description'] = 'Mine';

        $this->assertTrue( ImportedMetaWriter::fill( 'post', 7, '_statute_seo_title', 'Imported' ) );
        $this->assertFalse( ImportedMetaWriter::fill( 'post', 7, '_statute_seo_meta_description', 'Imported' ) );
        $this->assertSame( 'Imported', $this->meta['post.7._statute_seo_title'] );
        $this->assertSame( 'Mine', $this->meta['post.7._statute_seo_meta_description'] );
    }
}
