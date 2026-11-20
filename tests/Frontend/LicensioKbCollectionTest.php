<?php
/**
 * Tests for the Licensio KB collection page structured data.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\LicensioKbCollection;
use StatuteSeo\Frontend\SchemaOutput;
use WP_Post;
use WP_Query;

require_once dirname( __DIR__ ) . '/Multilingual/stubs/WP_Term.php';
require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';
require_once __DIR__ . '/stubs/LicensioKb_Test_Term.php';

/**
 * Knowledge base category, tag and archive pages print a CollectionPage whose
 * URL is the canonical of the current page, and nothing while the module is
 * off or Licensio KB is inactive.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LicensioKbCollection
 * @covers \StatuteSeo\Frontend\SchemaOutput
 * @covers \StatuteSeo\Utils\ArchiveCanonical
 */
class LicensioKbCollectionTest extends TestCase {

    /**
     * Statute SEO settings keyed by group then key.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>
     */
    private $settings = array();

    /**
     * Term meta keyed by meta key.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private $term_meta = array();

    /**
     * Current page number, 0 on page 1.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private $paged = 0;

    /**
     * Post meta keyed by post ID then meta key.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, string>>
     */
    private $post_meta = array();

    /**
     * Whether the Rich Snippet module is on.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private $rich_snippet = false;

    /**
     * Set up Brain Monkey, the settings store and a knowledge base request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->settings  = array();
        $this->term_meta = array();
        $this->paged     = 0;
        $this->post_meta = array();

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                return $this->settings[ $group ][ $key ] ?? $default_value;
            }
        );

        $this->rich_snippet = false;

        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturnUsing(
            function ( $module ) {
                return 'rich-snippet' === $module && $this->rich_snippet;
            }
        );

        $breadcrumbs = Mockery::mock( 'alias:\StatuteSeo\Frontend\Breadcrumbs' );
        $breadcrumbs->shouldReceive( 'build_items' )->andReturn( array() );

        $this->enable_module( true );

        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\when( 'get_bloginfo' )->justReturn( 'Example' );
        Functions\when( 'wp_json_encode' )->alias(
            static function ( $data, $flags = 0 ) {
                return json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Stands in for wp_json_encode() itself.
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'is_tax' )->justReturn( false );
        Functions\when( 'is_post_type_archive' )->justReturn( false );
        Functions\when( 'is_paged' )->alias(
            function () {
                return $this->paged > 1;
            }
        );
        Functions\when( 'get_query_var' )->alias(
            function ( $name ) {
                return 'paged' === $name ? $this->paged : '';
            }
        );
        Functions\when( 'get_term_meta' )->alias(
            function ( $term_id, $key ) {
                return $this->term_meta[ $key ] ?? '';
            }
        );
        Functions\when( 'trailingslashit' )->alias(
            static function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            static function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'get_term_link' )->alias(
            static function ( $term ) {
                return 'https://example.test/kb/category/' . $term->slug . '/';
            }
        );
        Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://example.test/kb/' );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->post_meta[ $post_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'wp_get_canonical_url' )->justReturn( false );
        Functions\when( 'get_permalink' )->alias(
            static function ( $post_id ) {
                foreach ( $GLOBALS['wp_query']->posts as $post ) {
                    if ( $post->ID === $post_id ) {
                        return 'https://example.test/kb/' . $post->post_name . '/';
                    }
                }

                return false;
            }
        );
        Functions\when( 'get_post_type' )->justReturn( LicensioKb::POST_TYPE );
        Functions\when( 'get_the_title' )->alias(
            static function ( $post ) {
                return $post->post_title;
            }
        );

        $rewrite                  = Mockery::mock();
        $rewrite->pagination_base = 'page';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the rewrite object.

        $GLOBALS['wp_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the main query.
    }

    /**
     * Tear down Brain Monkey and Mockery.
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
     * Set the cached module state, standing in for the module toggle and Licensio KB being active.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether the module is on and Licensio KB is active.
     *
     * @return void
     */
    private function enable_module( bool $enabled ): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, $enabled );
    }

    /**
     * Make a knowledge base term the queried object of a taxonomy archive.
     *
     * @since 1.0.0
     *
     * @param string $taxonomy    Taxonomy slug.
     * @param string $slug        Term slug.
     * @param string $name        Term name.
     * @param string $description Term description.
     *
     * @return LicensioKb_Test_Term The queried term.
     */
    private function query_term( string $taxonomy, string $slug, string $name, string $description = '' ): LicensioKb_Test_Term {
        $term              = new LicensioKb_Test_Term();
        $term->term_id     = 7;
        $term->taxonomy    = $taxonomy;
        $term->slug        = $slug;
        $term->name        = $name;
        $term->description = $description;

        Functions\when( 'is_tax' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $term );

        return $term;
    }

    /**
     * Load knowledge base articles into the main query.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $articles Article titles keyed by slug.
     *
     * @return void
     */
    private function query_articles( array $articles ): void {
        $posts = array();
        foreach ( $articles as $slug => $title ) {
            $post             = new WP_Post();
            $post->ID         = count( $posts ) + 100;
            $post->post_type  = LicensioKb::POST_TYPE;
            $post->post_name  = $slug;
            $post->post_title = $title;
            $posts[]          = $post;
        }

        $GLOBALS['wp_query']->posts = $posts;
    }

    /**
     * A category archive takes its name and description from the term SEO meta
     * and lists the articles of the current page as parts.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_category_collection_page_uses_term_meta_and_lists_articles(): void {
        $term                                  = $this->query_term( LicensioKb::TAXONOMY_CATEGORY, 'billing', 'Billing', 'All about billing.' );
        $this->term_meta['_statute_seo_title'] = 'Billing help';
        $this->term_meta['_statute_seo_meta_description']       = 'Invoices &amp; refunds.';
        $this->term_meta[ LicensioKb::CATEGORY_IMAGE_META_KEY ] = '';

        $template = Mockery::mock( 'alias:\StatuteSeo\Utils\TitleTemplate' );
        $template->shouldReceive( 'resolve_title_template' )->with( 'Billing help', $term )->andReturn( 'Billing help' );
        $template->shouldReceive( 'resolve_description_template' )->with( 'Invoices &amp; refunds.', $term )->andReturn( 'Invoices &amp; refunds.' );

        Functions\when( 'absint' )->justReturn( 0 );
        $this->query_articles(
            array(
                'refunds'  => 'Refunds &#8217;explained',
                'invoices' => 'Invoices',
            )
        );

        $this->assertSame(
            array(
                '@type'       => 'CollectionPage',
                '@id'         => 'https://example.test/kb/category/billing/#webpage',
                'url'         => 'https://example.test/kb/category/billing/',
                'name'        => 'Billing help',
                'isPartOf'    => array( '@id' => 'https://example.test/#website' ),
                'description' => 'Invoices & refunds.',
                'hasPart'     => array(
                    array(
                        '@type'    => 'TechArticle',
                        '@id'      => 'https://example.test/kb/refunds/#article',
                        'headline' => "Refunds \u{2019}explained",
                        'url'      => 'https://example.test/kb/refunds/',
                    ),
                    array(
                        '@type'    => 'TechArticle',
                        '@id'      => 'https://example.test/kb/invoices/#article',
                        'headline' => 'Invoices',
                        'url'      => 'https://example.test/kb/invoices/',
                    ),
                ),
            ),
            LicensioKbCollection::get_schema()
        );
    }

    /**
     * A tag archive without SEO meta falls back to the term name and
     * description, and article parts use the default article type setting.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_tag_collection_page_falls_back_to_term_fields(): void {
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API', '<p>API guides.</p>' );
        $this->settings['licensio_kb']['default_article_type'] = 'Article';
        $this->query_articles( array( 'keys' => 'API keys' ) );

        $schema = LicensioKbCollection::get_schema();

        $this->assertSame( 'API', $schema['name'] );
        $this->assertSame( 'API guides.', $schema['description'] );
        $this->assertSame( 'Article', $schema['hasPart'][0]['@type'] );
        $this->assertArrayNotHasKey( 'image', $schema );
    }

    /**
     * A category with an image carries it as an ImageObject.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_category_collection_page_carries_category_image(): void {
        $this->query_term( LicensioKb::TAXONOMY_CATEGORY, 'billing', 'Billing' );
        $this->term_meta[ LicensioKb::CATEGORY_IMAGE_META_KEY ] = '12';
        Functions\when( 'absint' )->alias( 'intval' );
        Functions\when( 'wp_get_attachment_url' )->justReturn( 'https://example.test/billing.png' );

        $schema = LicensioKbCollection::get_schema();

        $this->assertSame(
            array(
                '@type' => 'ImageObject',
                'url'   => 'https://example.test/billing.png',
            ),
            $schema['image']
        );
        $this->assertArrayNotHasKey( 'hasPart', $schema );
    }

    /**
     * Page 2 of a category archive names its own URL, matching its canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_category_collection_page_uses_paged_url(): void {
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API' );
        $this->paged = 2;

        $schema = LicensioKbCollection::get_schema();

        $this->assertSame( 'https://example.test/kb/category/api/page/2/', $schema['url'] );
        $this->assertSame( 'https://example.test/kb/category/api/page/2/#webpage', $schema['@id'] );
    }

    /**
     * A custom canonical stored on the term is the collection page URL.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_custom_term_canonical_is_collection_page_url(): void {
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API' );
        $this->term_meta['_statute_seo_canonical_url'] = 'https://example.test/api-hub/';
        $this->paged                                   = 3;

        $this->assertSame( 'https://example.test/api-hub/', LicensioKbCollection::get_schema()['url'] );
    }

    /**
     * The archive lists its top-level categories as parts, and every page of
     * it names page 1.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_archive_collection_page_lists_top_level_categories(): void {
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'post_type_archive_title' )->justReturn( 'Knowledge Base' );
        Functions\when( 'get_the_post_type_description' )->justReturn( '' );
        $this->paged = 2;

        $billing       = new LicensioKb_Test_Term();
        $billing->slug = 'billing';
        $billing->name = 'Billing &amp; plans';
        Functions\expect( 'get_terms' )
            ->once()
            ->with(
                array(
                    'taxonomy'   => LicensioKb::TAXONOMY_CATEGORY,
                    'parent'     => 0,
                    'hide_empty' => true,
                )
            )
            ->andReturn( array( $billing ) );

        $this->assertSame(
            array(
                '@type'    => 'CollectionPage',
                '@id'      => 'https://example.test/kb/#webpage',
                'url'      => 'https://example.test/kb/',
                'name'     => 'Knowledge Base',
                'isPartOf' => array( '@id' => 'https://example.test/#website' ),
                'hasPart'  => array(
                    array(
                        '@type' => 'CollectionPage',
                        '@id'   => 'https://example.test/kb/category/billing/#webpage',
                        'name'  => 'Billing & plans',
                        'url'   => 'https://example.test/kb/category/billing/',
                    ),
                ),
            ),
            LicensioKbCollection::get_schema()
        );
    }

    /**
     * An article with a custom canonical is referenced by that canonical, the
     * way its own Article entity names itself.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_article_part_uses_custom_canonical(): void {
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API' );
        $this->query_articles( array( 'keys' => 'API keys' ) );
        $this->post_meta[100]['_statute_seo_canonical_url'] = 'https://example.test/guides/keys/';

        $part = LicensioKbCollection::get_schema()['hasPart'][0];

        $this->assertSame( 'https://example.test/guides/keys/#article', $part['@id'] );
        $this->assertSame( 'https://example.test/guides/keys/', $part['url'] );
    }

    /**
     * A schema type picked on the article through the Rich Snippet module is
     * the type of its reference, and an article whose type has no article
     * entity is left out.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_article_parts_follow_the_article_schema_type(): void {
        $this->rich_snippet = true;
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API' );
        $this->query_articles(
            array(
                'keys'   => 'API keys',
                'faq'    => 'API FAQ',
                'limits' => 'Rate limits',
            )
        );
        $this->post_meta[100]['_statute_seo_schema_type'] = 'NewsArticle';
        $this->post_meta[101]['_statute_seo_schema_type'] = 'none';

        $parts = LicensioKbCollection::get_schema()['hasPart'];

        $this->assertSame( array( 'NewsArticle', 'TechArticle' ), array_column( $parts, '@type' ) );
        $this->assertSame(
            array( 'https://example.test/kb/keys/#article', 'https://example.test/kb/limits/#article' ),
            array_column( $parts, '@id' )
        );
    }

    /**
     * Render the schema block and return the @type of each graph entity.
     *
     * @since 1.0.0
     *
     * @return string[] Entity types.
     */
    private function graph_types(): array {
        ob_start();
        ( new SchemaOutput() )->render_schema();
        $html = (string) ob_get_clean();

        $this->assertSame( 1, preg_match( '#<script type="application/ld\+json">(.*)</script>#s', $html, $match ) );

        return array_column( json_decode( $match[1], true )['@graph'], '@type' );
    }

    /**
     * The JSON-LD graph of a knowledge base tag archive carries the CollectionPage.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_schema_graph_includes_collection_page(): void {
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API' );

        $this->assertSame( array( 'WebSite', 'CollectionPage' ), $this->graph_types() );
    }

    /**
     * The knowledge base schema setting turns the CollectionPage off.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_schema_setting_off_drops_collection_page(): void {
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API' );
        $this->settings['licensio_kb']['enable_schema'] = false;

        $this->assertSame( array( 'WebSite' ), $this->graph_types() );
    }

    /**
     * With the module off or Licensio KB inactive, knowledge base pages get no CollectionPage.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_module_disabled_prints_no_collection_page(): void {
        $this->enable_module( false );
        $this->query_term( LicensioKb::TAXONOMY_TAG, 'api', 'API' );
        Functions\when( 'is_post_type_archive' )->justReturn( true );

        $this->assertSame( array(), LicensioKbCollection::get_schema() );
        $this->assertSame( array( 'WebSite' ), $this->graph_types() );
    }
}
