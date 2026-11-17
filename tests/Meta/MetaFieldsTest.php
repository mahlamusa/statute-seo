<?php
namespace StatuteSeo\Tests\Meta;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Meta\MetaFields;

/**
 * Covers the SEO meta key registration and the keyword sanitizer.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Meta\MetaFields
 */
class MetaFieldsTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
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
     * Post meta keys are registered.
     *
     * @since 1.0.0
     *
     * @return void
     */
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

    /**
     * Term meta keys are registered for every taxonomy.
     *
     * @since 1.0.0
     *
     * @return void
     */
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

    /**
     * The user meta keys are registered.
     *
     * @since 1.0.0
     *
     * @return void
     */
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

        // 4 user meta keys: title, description, canonical URL and robots.
        $this->assertSame( 4, $user_meta_calls );
    }

    /**
     * Meta registration runs on plugins_loaded, before translations may
     * load, so it reads no settings and translates nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_translates_nothing(): void {
        Functions\expect( 'get_option' )->never();
        Functions\expect( '__' )->never();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'get_taxonomies' )->justReturn( array() );
        Functions\when( 'register_term_meta' )->justReturn( true );
        Functions\when( 'register_meta' )->justReturn( true );
        Functions\when( 'register_post_meta' )->justReturn( true );

        MetaFields::register();

        $this->addToAssertionCount( 1 );
    }

    /**
     * Empty keywords are dropped from an array.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sanitize_keywords_from_array(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $result = MetaFields::sanitize_keywords( array( 'seo', 'wordpress', 'plugin', '', 'test' ) );
        $this->assertCount( 4, $result ); // Empty string filtered out.
        $this->assertSame( 'seo', $result[0] );
    }

    /**
     * At most five keywords are kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sanitize_keywords_limits_to_5(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $keywords = array( 'a', 'b', 'c', 'd', 'e', 'f', 'g' );
        $result   = MetaFields::sanitize_keywords( $keywords );
        $this->assertCount( 5, $result );
    }

    /**
     * A comma-separated string is split into keywords.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sanitize_keywords_from_comma_string(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $result = MetaFields::sanitize_keywords( 'seo, optimization, WordPress' );
        $this->assertCount( 3, $result );
        $this->assertSame( 'seo', $result[0] );
    }

    /**
     * A value that is neither a string nor an array gives no keywords.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sanitize_keywords_handles_non_string_non_array(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();

        $result = MetaFields::sanitize_keywords( 123 );
        $this->assertIsArray( $result );
        $this->assertEmpty( $result );
    }
}
