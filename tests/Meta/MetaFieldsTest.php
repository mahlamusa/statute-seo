<?php
namespace StatuteSeo\Tests\Meta;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use ReflectionClassConstant;
use StatuteSeo\Meta\MetaFields;
use StatuteSeo\REST\TermSettingsController;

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

        $post_meta_calls = 0;
        Functions\expect( 'register_post_meta' )->andReturnUsing(
            function () use ( &$post_meta_calls ) {
                $post_meta_calls++;
            }
        );
        Functions\when( 'register_meta' )->justReturn( true );

        MetaFields::register();

        // Should register multiple post meta keys.
        $this->assertGreaterThan( 10, $post_meta_calls );
    }

    /**
     * Term meta waits for the end of init, so the taxonomies other plugins
     * register on init get it too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_defers_term_meta_to_the_end_of_init(): void {
        Functions\when( 'register_post_meta' )->justReturn( true );
        Functions\when( 'register_meta' )->justReturn( true );
        Functions\expect( 'register_term_meta' )->never();
        Functions\expect( 'get_taxonomies' )->never();

        MetaFields::register();

        $this->assertSame( PHP_INT_MAX, has_action( 'init', array( MetaFields::class, 'register_term_meta' ) ) );
    }

    /**
     * Term meta keys are registered for every public taxonomy.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_term_meta_for_each_taxonomy(): void {
        Functions\expect( 'get_taxonomies' )->once()->with( array( 'public' => true ), 'names' )->andReturn( array( 'category', 'post_tag' ) );

        $term_meta_calls = 0;
        Functions\expect( 'register_term_meta' )->andReturnUsing(
            function () use ( &$term_meta_calls ) {
                $term_meta_calls++;
            }
        );

        MetaFields::register_term_meta();

        // 14 term keys * 2 taxonomies.
        $this->assertSame( 28, $term_meta_calls );
    }

    /**
     * A taxonomy another plugin registers on init gets a sanitizer for every
     * key the term drawer saves.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_term_meta_gives_plugin_taxonomies_the_drawer_sanitizers(): void {
        Functions\when( 'get_taxonomies' )->justReturn( array( 'licensio_category' => 'licensio_category' ) );

        $registered = array();
        Functions\when( 'register_term_meta' )->alias(
            function ( $taxonomy, $key, $args ) use ( &$registered ) {
                $registered[ $taxonomy ][ $key ] = $args;
                return true;
            }
        );

        MetaFields::register_term_meta();

        $editable = ( new ReflectionClassConstant( TermSettingsController::class, 'EDITABLE_KEYS' ) )->getValue();
        foreach ( $editable as $key ) {
            $this->assertArrayHasKey( $key, $registered['licensio_category'] );
            $this->assertIsCallable( $registered['licensio_category'][ $key ]['sanitize_callback'] );
        }

        Functions\expect( 'sanitize_text_field' )->once()->with( '<script>x</script>Title' )->andReturn( 'Title' );
        $this->assertSame( 'Title', $registered['licensio_category']['_statute_seo_title']['sanitize_callback']( '<script>x</script>Title' ) );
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
        Functions\when( 'register_post_meta' )->justReturn( true );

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
