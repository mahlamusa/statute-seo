<?php
namespace StatuteSeo\Tests\Meta;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Meta\MetaFields;

/**
 * @covers \StatuteSeo\Meta\MetaFields
 */
class MetaFieldsTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_calls_register_post_meta(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'get_taxonomies' )->justReturn( array( 'category', 'post_tag' ) );

        $post_meta_calls = 0;
        Functions\expect( 'register_post_meta' )->andReturnUsing(
            function () use ( &$post_meta_calls ) {
                $post_meta_calls++;
            }
        );
        Functions\when( 'register_term_meta' )->justReturn( true );
        Functions\when( 'register_meta' )->justReturn( true );

        MetaFields::register();

        // Should register multiple post meta keys.
        $this->assertGreaterThan( 10, $post_meta_calls );
    }

    public function test_register_calls_register_term_meta_for_each_taxonomy(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'get_taxonomies' )->justReturn( array( 'category', 'post_tag' ) );
        Functions\when( 'register_post_meta' )->justReturn( true );
        Functions\when( 'register_meta' )->justReturn( true );

        $term_meta_calls = 0;
        Functions\expect( 'register_term_meta' )->andReturnUsing(
            function () use ( &$term_meta_calls ) {
                $term_meta_calls++;
            }
        );

        MetaFields::register();

        // 13 term keys * 2 taxonomies = 26 calls.
        $this->assertGreaterThanOrEqual( 20, $term_meta_calls );
    }

    public function test_register_calls_register_user_meta(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'get_taxonomies' )->justReturn( array() );
        Functions\when( 'register_post_meta' )->justReturn( true );
        Functions\when( 'register_term_meta' )->justReturn( true );

        $user_meta_calls = 0;
        Functions\expect( 'register_meta' )->andReturnUsing(
            function () use ( &$user_meta_calls ) {
                $user_meta_calls++;
            }
        );

        MetaFields::register();

        // 3 user meta keys.
        $this->assertSame( 3, $user_meta_calls );
    }

    public function test_sanitize_keywords_from_array(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $result = MetaFields::sanitize_keywords( array( 'seo', 'wordpress', 'plugin', '', 'test' ) );
        $this->assertCount( 4, $result ); // Empty string filtered out.
        $this->assertSame( 'seo', $result[0] );
    }

    public function test_sanitize_keywords_limits_to_5(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $keywords = array( 'a', 'b', 'c', 'd', 'e', 'f', 'g' );
        $result   = MetaFields::sanitize_keywords( $keywords );
        $this->assertCount( 5, $result );
    }

    public function test_sanitize_keywords_from_comma_string(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $result = MetaFields::sanitize_keywords( 'seo, optimization, wordpress' );
        $this->assertCount( 3, $result );
        $this->assertSame( 'seo', $result[0] );
    }

    public function test_sanitize_keywords_handles_non_string_non_array(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $result = MetaFields::sanitize_keywords( 123 );
        $this->assertIsArray( $result );
        $this->assertEmpty( $result );
    }

    public function test_sanitize_links_returns_max_10(): void {
        Functions\when( 'esc_url_raw' )->returnArg();

        $urls = array_fill( 0, 15, 'https://example.com/page' );
        $result = MetaFields::sanitize_links( $urls );
        $this->assertCount( 10, $result );
    }

    public function test_sanitize_links_returns_empty_for_non_array(): void {
        $result = MetaFields::sanitize_links( 'not-an-array' );
        $this->assertIsArray( $result );
        $this->assertEmpty( $result );
    }
}
