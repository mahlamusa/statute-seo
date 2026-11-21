<?php
/**
 * Tests for the schema type RichSnippet resolves for a post.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\RichSnippet;

/**
 * The type picked on a post counts only while the Rich Snippet module is on.
 * Without one, products take none, knowledge base articles take the Licensio
 * KB module's type and every other post takes the Rich Snippet default type.
 * With the module off, posts take the plain Article and other post types none.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\RichSnippet
 */
class RichSnippetSchemaTypeTest extends TestCase {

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
     * Tear down Brain\Monkey and Mockery.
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
     * Stub the post, its saved type and the modules.
     *
     * @since 1.0.0
     *
     * @param string $post_type    Post type of the post.
     * @param string $saved_type   Schema type saved on the post, empty for none.
     * @param bool   $rich_snippet Whether the Rich Snippet module is on.
     *
     * @return void
     */
    private function stub( string $post_type, string $saved_type, bool $rich_snippet = true ): void {
        Functions\when( 'get_post_type' )->justReturn( $post_type );
        Functions\when( 'get_post_meta' )->justReturn( $saved_type );

        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturnUsing(
            static function ( $module ) use ( $rich_snippet ) {
                return 'rich-snippet' === $module ? $rich_snippet : false;
            }
        );

        Mockery::mock( 'alias:\StatuteSeo\Settings' )->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return 'rich_snippet' === $group && 'default_article_type' === $key ? 'BlogPosting' : $default_value;
            }
        );
    }

    /**
     * The type picked on the post wins while the module is on.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_type_wins(): void {
        $this->stub( 'post', 'Recipe' );

        $this->assertSame( 'Recipe', RichSnippet::get_schema_type( 5 ) );
    }

    /**
     * A post without a type of its own takes the default article type.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_takes_default_type(): void {
        $this->stub( 'post', '' );

        $this->assertSame( 'BlogPosting', RichSnippet::get_schema_type( 5 ) );
    }

    /**
     * A product without a type of its own takes none.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_takes_none(): void {
        $this->stub( 'product', '' );

        $this->assertSame( 'none', RichSnippet::get_schema_type( 5 ) );
    }

    /**
     * The saved type is ignored while the module is off.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_type_ignored_with_module_off(): void {
        $this->stub( 'post', 'Recipe', false );

        $this->assertSame( 'Article', RichSnippet::get_schema_type( 5 ) );
    }

    /**
     * A page outputs no schema type while the module is off.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_page_takes_none_with_module_off(): void {
        $this->stub( 'page', '', false );

        $this->assertSame( 'none', RichSnippet::get_default_schema_type( 5 ) );
    }

    /**
     * A page takes the default article type while the module is on.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_page_takes_default_type_with_module_on(): void {
        $this->stub( 'page', '' );

        $this->assertSame( 'BlogPosting', RichSnippet::get_default_schema_type( 5 ) );
    }
}
