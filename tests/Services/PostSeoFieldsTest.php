<?php
/**
 * Tests for the SEO fields of a post.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\PostSeoFields;
use StatuteSeo\Tests\Support\MetaSlashing;

/**
 * Covers reading every editable field and saving only the fields given.
 *
 * The cleaning of each field is covered by the post settings route tests.
 *
 * @covers \StatuteSeo\Services\PostSeoFields
 */
class PostSeoFieldsTest extends TestCase {

    use MetaSlashing;

    /**
     * Post meta by key.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and post meta.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();
        $this->stub_wp_slash();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'absint' )->alias(
            static function ( $value ): int {
                return abs( (int) $value );
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->meta[ $key ] = self::meta_unslash( $value );
                return true;
            }
        );
        // The post does not exist for the audit engine, so the save stores no audit.
        Functions\when( 'get_post' )->justReturn( null );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Every editable key is read; robots come back as a list and the primary category as an ID.
     *
     * @return void
     */
    public function test_read(): void {
        $this->meta['_statute_seo_robots']                = array( 'noindex', '', 'noindex' );
        $this->meta['_statute_seo_primary_term_category'] = '12';

        $fields = ( new PostSeoFields() )->read( 7 );

        $this->assertSame( PostSeoFields::EDITABLE_KEYS, array_keys( $fields ) );
        $this->assertSame( array( 'noindex' ), $fields['_statute_seo_robots'] );
        $this->assertSame( 12, $fields['_statute_seo_primary_term_category'] );
        $this->assertSame( '', $fields['_statute_seo_title'] );
    }

    /**
     * Only the editable keys given are saved; the score is null when the audit cannot run.
     *
     * @return void
     */
    public function test_save_only_given_keys(): void {
        $score = ( new PostSeoFields() )->save(
            7,
            array(
                '_statute_seo_title' => 'New title',
                '_not_editable'      => 'x',
            )
        );

        $this->assertSame( array( '_statute_seo_title' => 'New title' ), $this->meta );
        $this->assertNull( $score );
    }
}
