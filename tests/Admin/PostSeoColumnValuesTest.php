<?php
/**
 * Tests for PostSeoColumnValues.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\PostSeoColumnValues;
use StatuteSeo\Frontend\LinkCounter;

/**
 * The SEO Details lines and the Links counts shared by the Posts list and the
 * KB Articles app.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\PostSeoColumnValues
 */
class PostSeoColumnValuesTest extends TestCase {

    /**
     * Set up Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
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
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Stub the stored post meta.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $meta Meta key to value.
     *
     * @return void
     */
    private function stub_meta( array $meta ): void {
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) use ( $meta ) {
                return $meta[ $key ] ?? '';
            }
        );
    }

    /**
     * Link counts are formatted, and missing counts give null.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_links(): void {
        $this->stub_meta(
            array(
                LinkCounter::META_INTERNAL_LINKS => '3',
                LinkCounter::META_EXTERNAL_LINKS => '1',
            )
        );
        $this->assertSame( '3 internal, 1 external', ( new PostSeoColumnValues() )->links( 7 ) );

        $this->stub_meta( array() );
        $this->assertNull( ( new PostSeoColumnValues() )->links( 7 ) );
    }

    /**
     * Without a score or keyword the details say so.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_details_without_score_or_keyword(): void {
        $this->stub_meta( array( '_statute_seo_focus_keywords' => 'not an array' ) );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'get_option' )->justReturn( array() );

        $lines = ( new PostSeoColumnValues() )->details( 7 );

        $this->assertSame( 'N/A', $lines[0] );
        $this->assertSame( 'Keyword: Not Set', $lines[1] );
        $this->assertStringStartsWith( 'Schema: ', $lines[2] );
    }

    /**
     * The score and the first focus keyword are shown.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_details_with_score_and_keyword(): void {
        $this->stub_meta(
            array(
                '_statute_seo_score'          => '72',
                '_statute_seo_focus_keywords' => array( 'kb', 'help' ),
            )
        );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'get_option' )->justReturn( array() );

        $lines = ( new PostSeoColumnValues() )->details( 7 );

        $this->assertSame( '72', $lines[0] );
        $this->assertSame( 'Keyword: kb', $lines[1] );
    }
}
