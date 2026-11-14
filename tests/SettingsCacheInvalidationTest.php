<?php
/**
 * Tests for the cache invalidation done when settings are saved.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Settings;
use StatuteSeo\Sitemap\SitemapCache;

/**
 * Checks which settings groups clear the sitemap and llms.txt caches.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Settings
 */
class SettingsCacheInvalidationTest extends TestCase {

    /**
     * Option names written by update_option.
     *
     * @var array<int, string>
     */
    private array $written = array();

    /**
     * Transient names deleted.
     *
     * @var array<int, string>
     */
    private array $deleted = array();

    /**
     * Stub the WordPress functions and reset both request guards.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->written = array();
        $this->deleted = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->alias(
            function ( $key ) {
                $this->written[] = $key;
                return true;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                $this->deleted[] = $key;
                return true;
            }
        );

        foreach ( array( SitemapCache::class, LlmsTxtOutput::class ) as $class ) {
            $flag = new ReflectionProperty( $class, 'invalidated' );
            $flag->setAccessible( true );
            $flag->setValue( null, false );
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
     * Settings groups the sitemap reads, plus the module list that turns it on.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, string>> Group IDs.
     */
    public static function sitemap_groups(): array {
        return array(
            'sitemap'      => array( 'sitemap' ),
            'optimization' => array( 'optimization' ),
            'titles'       => array( 'titles' ),
            'modules'      => array( 'modules' ),
        );
    }

    /**
     * Saving a group the sitemap reads bumps the sitemap cache generation.
     *
     * @since 1.0.0
     *
     * @dataProvider sitemap_groups
     *
     * @param string $group Settings group ID.
     *
     * @return void
     */
    public function test_sitemap_groups_invalidate_sitemap_cache( string $group ): void {
        Settings::update_from_nested( array( $group => array() ) );

        $this->assertContains( SitemapCache::GENERATION_OPTION, $this->written );
        $this->assertSame( array(), $this->deleted );
    }

    /**
     * Saving the llms.txt group clears the llms.txt caches only.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_llms_txt_group_invalidates_llms_cache(): void {
        Settings::update_from_nested( array( 'llms_txt' => array() ) );

        $this->assertSame( array( LlmsTxtOutput::CACHE_KEY, LlmsTxtOutput::CACHE_KEY_FULL ), $this->deleted );
        $this->assertNotContains( SitemapCache::GENERATION_OPTION, $this->written );
    }

    /**
     * Saving an unrelated group clears neither cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_groups_leave_caches_alone(): void {
        Settings::update_from_nested( array( 'general' => array() ) );

        $this->assertNotContains( SitemapCache::GENERATION_OPTION, $this->written );
        $this->assertSame( array(), $this->deleted );
    }

    /**
     * Turning strip category base on flags a rewrite rules flush.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_toggling_strip_category_base_flags_rewrite_flush(): void {
        Settings::update_from_nested( array( 'general' => array( 'strip_category_base' => true ) ) );

        $this->assertContains( 'statute_seo_flush_rewrite_rules', $this->written );
    }

    /**
     * Saving General settings without changing strip category base does not flag a flush.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unchanged_strip_category_base_does_not_flag_rewrite_flush(): void {
        Settings::update_from_nested( array( 'general' => array( 'strip_category_base' => false ) ) );

        $this->assertNotContains( 'statute_seo_flush_rewrite_rules', $this->written );
    }

    /**
     * Turning strip category base off removes the stored value, because off
     * is the default, and still flags a rewrite rules flush.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_switching_strip_category_base_off_flags_rewrite_flush(): void {
        $stored = array();
        Functions\when( 'get_option' )->justReturn( array( 'general' => array( 'strip_category_base' => true ) ) );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) use ( &$stored ) {
                $this->written[] = $key;
                $stored[ $key ]  = $value;
                return true;
            }
        );

        Settings::update_from_nested( array( 'general' => array( 'strip_category_base' => false ) ) );

        $this->assertArrayNotHasKey( 'strip_category_base', $stored[ Settings::OPTION_KEY ]['general'] );
        $this->assertContains( 'statute_seo_flush_rewrite_rules', $this->written );
    }
}
