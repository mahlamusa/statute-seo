<?php
/**
 * Tests for the FAQPage schema of Licensio KB FAQ blocks.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Licensio_KB_FAQ_Block;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\FaqSchema;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\LicensioKbFaqEntries;
use StatuteSeo\Frontend\LicensioKbFaqSchema;
use StatuteSeo\Integrations\LicensioKb\LicensioKbIntegration;
use WP_Post;

/**
 * A knowledge base article with a FAQ block, at any depth, gets its questions
 * as one FAQPage, read through Licensio KB's `entries()`. Without the module,
 * the schema setting, Licensio KB or its extension API, nothing is added.
 *
 * Every test runs in its own process, since the extension API constant and
 * the stand-in KB class cannot be removed once defined.
 *
 * @since 1.0.0
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @covers \StatuteSeo\Frontend\LicensioKbFaqEntries
 * @covers \StatuteSeo\Frontend\LicensioKbFaqSchema
 * @covers \StatuteSeo\Frontend\FaqSchema
 */
class LicensioKbFaqSchemaTest extends TestCase {

    /**
     * Article permalink.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const URL = 'https://example.test/kb/install/';

    /**
     * Parsed blocks returned for the article content.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    private array $blocks = array();

    /**
     * Stored passwords of the listed articles, by ID.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $passwords = array();

    /**
     * Set up Brain Monkey and a singular knowledge base article request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'has_block' )->alias(
            static function ( $name, $content ) {
                return false !== strpos( (string) $content, '<!-- wp:' . $name );
            }
        );
        Functions\when( 'parse_blocks' )->alias(
            function () {
                return $this->blocks;
            }
        );
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                $post                = new WP_Post();
                $post->ID            = (int) $post_id;
                $post->post_password = $this->passwords[ (int) $post_id ] ?? '';
                return $post;
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Stands in for wp_strip_all_tags() itself.
            }
        );
        Functions\when( 'get_permalink' )->justReturn( self::URL );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_post_type' )->justReturn( LicensioKb::POST_TYPE );
    }

    /**
     * Tear down Brain Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Define the extension API and load the stand-in FAQ block.
     *
     * @since 1.0.0
     *
     * @param array<string, array<int, array<string, mixed>>> $entries Entries by block category.
     *
     * @return void
     */
    private function load_kb( array $entries ): void {
        define( LicensioKbIntegration::API_CONSTANT, 1 );
        require_once __DIR__ . '/stubs/Licensio_KB_FAQ_Block.php';
        Licensio_KB_FAQ_Block::$entries = $entries;
    }

    /**
     * Stub the module state and the schema setting.
     *
     * @since 1.0.0
     *
     * @param bool $module_on Whether the module is on and Licensio KB active, or null to resolve it.
     * @param bool $schema_on Whether the module's schema setting is on.
     *
     * @return void
     */
    private function stub_module( ?bool $module_on = true, bool $schema_on = true ): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, $module_on );

        Mockery::mock( 'alias:\StatuteSeo\Settings' )->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) use ( $schema_on ) {
                return 'licensio_kb' === $group && 'enable_schema' === $key ? $schema_on : $default_value;
            }
        );
    }

    /**
     * A FAQ block as `parse_blocks()` returns it.
     *
     * @since 1.0.0
     *
     * @param string                           $category Category attribute.
     * @param array<int, array<string, mixed>> $inner    Inner blocks.
     *
     * @return array<string, mixed> Parsed block.
     */
    private static function faq_block( string $category, array $inner = array() ): array {
        return array(
            'blockName'   => LicensioKbFaqEntries::BLOCK_NAME,
            'attrs'       => array(
                'category' => $category,
                'count'    => 5,
            ),
            'innerBlocks' => $inner,
        );
    }

    /**
     * A container block as `parse_blocks()` returns it.
     *
     * @since 1.0.0
     *
     * @param string                           $name  Block name.
     * @param array<int, array<string, mixed>> $inner Inner blocks.
     *
     * @return array<string, mixed> Parsed block.
     */
    private static function container( string $name, array $inner ): array {
        return array(
            'blockName'   => $name,
            'attrs'       => array(),
            'innerBlocks' => $inner,
        );
    }

    /**
     * A KB entry as `entries()` returns it.
     *
     * @since 1.0.0
     *
     * @param int    $post_id  Article ID.
     * @param string $question Question.
     * @param string $answer   Answer.
     *
     * @return array<string, mixed> Entry.
     */
    private static function entry( int $post_id, string $question, string $answer ): array {
        return array(
            'question' => $question,
            'answer'   => $answer,
            'url'      => 'https://example.test/kb/' . $post_id . '/',
            'post_id'  => $post_id,
        );
    }

    /**
     * A knowledge base article holding the FAQ block markup.
     *
     * @since 1.0.0
     *
     * @param string $password Article password.
     *
     * @return WP_Post Article.
     */
    private function article( string $password = '' ): WP_Post {
        $post                = new WP_Post();
        $post->ID            = 9;
        $post->post_type     = LicensioKb::POST_TYPE;
        $post->post_password = $password;
        $post->post_content  = '<!-- wp:licensio-kb/faq {"category":"start"} /-->';

        Functions\when( 'get_queried_object' )->justReturn( $post );

        return $post;
    }

    /**
     * Blocks at the top level and nested in containers are read in document order.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reads_nested_blocks_in_document_order(): void {
        $this->load_kb(
            array(
                'start'   => array( self::entry( 1, 'Install?', 'Upload it.' ) ),
                'billing' => array( self::entry( 2, 'Refunds?', 'Within 30 days.' ) ),
                'deep'    => array( self::entry( 3, 'Deep?', 'Yes.' ) ),
            )
        );
        $this->blocks = array(
            self::faq_block( 'start' ),
            self::container( 'core/paragraph', array() ),
            self::container(
                'core/group',
                array(
                    self::container( 'core/columns', array( self::container( 'core/column', array( self::faq_block( 'billing' ) ) ) ) ),
                ),
            ),
            self::container( 'core/group', array( self::faq_block( 'deep' ) ) ),
        );

        $pairs = ( new LicensioKbFaqEntries() )->for_post( $this->article() );

        $this->assertSame(
            array(
                array(
                    'question' => 'Install?',
                    'answer'   => 'Upload it.',
                ),
                array(
                    'question' => 'Refunds?',
                    'answer'   => 'Within 30 days.',
                ),
                array(
                    'question' => 'Deep?',
                    'answer'   => 'Yes.',
                ),
            ),
            $pairs
        );
        $this->assertSame( array( 'start', 'billing', 'deep' ), array_column( Licensio_KB_FAQ_Block::$calls, 'category' ) );
        $this->assertSame( 5, Licensio_KB_FAQ_Block::$calls[0]['count'], 'The stored attributes are passed through as they are.' );
    }

    /**
     * Tags are stripped and entities decoded, so the text is plain.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_strips_tags_and_decodes_entities(): void {
        $this->load_kb(
            array(
                'start' => array( self::entry( 1, 'It&#8217;s &amp; <em>fine</em>&nbsp;', '<p>Use &lt;b&gt; &quot;tags&quot; &#039;here&#039;</p>' ) ),
            )
        );
        $this->blocks = array( self::faq_block( 'start' ) );

        $pairs = ( new LicensioKbFaqEntries() )->for_post( $this->article() );

        $this->assertSame( "It\u{2019}s & fine", $pairs[0]['question'] );
        $this->assertSame( 'Use <b> "tags" \'here\'', $pairs[0]['answer'] );
    }

    /**
     * Empty questions or answers, articles with a password and repeats are left out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_empty_protected_and_repeated_entries(): void {
        $this->passwords = array( 4 => 'secret' );
        $this->load_kb(
            array(
                'start'   => array(
                    self::entry( 1, '', 'Untitled article.' ),
                    self::entry( 2, 'No excerpt?', '' ),
                    self::entry( 3, 'Only markup?', '<p>&nbsp;</p>' ),
                    self::entry( 4, 'Protected?', 'There is no excerpt because this is a protected post.' ),
                    self::entry( 5, 'Kept?', 'Yes.' ),
                ),
                'billing' => array( self::entry( 5, 'Kept?', 'Yes.' ) ),
            )
        );
        $this->blocks = array( self::faq_block( 'start' ), self::faq_block( 'billing' ) );

        $pairs = ( new LicensioKbFaqEntries() )->for_post( $this->article() );

        $this->assertSame(
            array(
                array(
                    'question' => 'Kept?',
                    'answer'   => 'Yes.',
                ),
            ),
            $pairs
        );
    }

    /**
     * An article that has a password itself shows no blocks, so it has no entries.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_article_has_no_entries(): void {
        $this->load_kb( array( 'start' => array( self::entry( 1, 'Install?', 'Upload it.' ) ) ) );
        $this->blocks = array( self::faq_block( 'start' ) );

        $this->assertSame( array(), ( new LicensioKbFaqEntries() )->for_post( $this->article( 'secret' ) ) );
        $this->assertSame( array(), Licensio_KB_FAQ_Block::$calls );
    }

    /**
     * Without the extension API constant, nothing is read.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_nothing_without_the_extension_api(): void {
        $this->blocks = array( self::faq_block( 'start' ) );
        Functions\expect( 'parse_blocks' )->never();

        $this->assertSame( array(), ( new LicensioKbFaqEntries() )->for_post( $this->article() ) );
    }

    /**
     * A KB with the extension API but without FAQ entries reads nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_nothing_when_kb_has_no_faq_entries(): void {
        define( LicensioKbIntegration::API_CONSTANT, 1 );
        $this->blocks = array( self::faq_block( 'start' ) );
        Functions\expect( 'parse_blocks' )->never();

        $this->assertSame( array(), ( new LicensioKbFaqEntries() )->for_post( $this->article() ) );
    }

    /**
     * An article with a FAQ block gets one FAQPage, identified like FaqSchema's.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_one_faq_page(): void {
        $this->stub_module();
        $this->load_kb(
            array(
                'start' => array(
                    self::entry( 1, 'Install?', 'Upload it.' ),
                    self::entry( 2, 'Update?', 'Click update.' ),
                ),
            )
        );
        $this->blocks = array( self::faq_block( 'start' ) );
        $this->article();
        $graph = array( array( '@type' => 'TechArticle' ) );

        $graph = ( new LicensioKbFaqSchema( new LicensioKbFaqEntries() ) )->add_schema_graph( $graph );

        $this->assertCount( 2, $graph );
        $this->assertSame(
            array(
                '@type'      => 'FAQPage',
                '@id'        => self::URL . '#faq',
                'mainEntity' => array(
                    array(
                        '@type'          => 'Question',
                        'name'           => 'Install?',
                        'acceptedAnswer' => array(
                            '@type' => 'Answer',
                            'text'  => 'Upload it.',
                        ),
                    ),
                    array(
                        '@type'          => 'Question',
                        'name'           => 'Update?',
                        'acceptedAnswer' => array(
                            '@type' => 'Answer',
                            'text'  => 'Click update.',
                        ),
                    ),
                ),
            ),
            $graph[1]
        );
        $this->assertStringNotContainsString( 'Rating', (string) json_encode( $graph ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Only inspects the test graph.
        $this->assertStringNotContainsString( 'Review', (string) json_encode( $graph ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Only inspects the test graph.
    }

    /**
     * A FAQPage already in the graph takes the KB questions, so the page keeps one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_merges_into_an_existing_faq_page(): void {
        $this->stub_module();
        $this->load_kb( array( 'start' => array( self::entry( 1, 'Install?', 'Upload it.' ) ) ) );
        $this->blocks = array( self::faq_block( 'start' ) );
        $this->article();
        $own   = FaqSchema::questions(
            array(
                array(
                    'question' => 'Own?',
                    'answer'   => 'From the FAQ section.',
                ),
            )
        );
        $graph = array(
            array( '@type' => 'TechArticle' ),
            array(
                '@type'      => 'FAQPage',
                '@id'        => self::URL . '#faq',
                'mainEntity' => $own,
            ),
        );

        $graph = ( new LicensioKbFaqSchema( new LicensioKbFaqEntries() ) )->add_schema_graph( $graph );

        $this->assertCount( 2, $graph );
        $this->assertSame( array( 'Own?', 'Install?' ), array_column( $graph[1]['mainEntity'], 'name' ) );
    }

    /**
     * A FAQPage typed as a list, holding a single Question, is merged into too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_merges_into_a_faq_page_with_a_single_question(): void {
        $this->stub_module();
        $this->load_kb( array( 'start' => array( self::entry( 1, 'Install?', 'Upload it.' ) ) ) );
        $this->blocks = array( self::faq_block( 'start' ) );
        $this->article();
        $own   = FaqSchema::questions(
            array(
                array(
                    'question' => 'Own?',
                    'answer'   => 'Yes.',
                ),
            )
        );
        $graph = array(
            array(
                '@type'      => array( 'WebPage', 'FAQPage' ),
                'mainEntity' => $own[0],
            ),
        );

        $graph = ( new LicensioKbFaqSchema( new LicensioKbFaqEntries() ) )->add_schema_graph( $graph );

        $this->assertCount( 1, $graph );
        $this->assertSame( array( 'Own?', 'Install?' ), array_column( $graph[0]['mainEntity'], 'name' ) );
    }

    /**
     * A question already marked up, by the FAQ section or an earlier block, is not repeated.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_repeated_questions_are_marked_up_once(): void {
        $this->stub_module();
        $this->load_kb(
            array(
                'start'   => array(
                    self::entry( 1, 'Own?', 'From the block.' ),
                    self::entry( 2, 'Install?', 'Upload it.' ),
                ),
                'billing' => array( self::entry( 3, 'Install?', 'Another article, same title.' ) ),
            )
        );
        $this->blocks = array( self::faq_block( 'start' ), self::faq_block( 'billing' ) );
        $own          = FaqSchema::entity(
            $this->article(),
            array(
                array(
                    'question' => 'Own?',
                    'answer'   => 'From the FAQ section.',
                ),
            )
        );
        $schema       = new LicensioKbFaqSchema( new LicensioKbFaqEntries() );

        $merged = $schema->add_schema_graph( array( $own ) );
        $added  = $schema->add_schema_graph( array() );

        $this->assertSame( array( 'Own?', 'Install?' ), array_column( $merged[0]['mainEntity'], 'name' ) );
        $this->assertSame( 'From the FAQ section.', $merged[0]['mainEntity'][0]['acceptedAnswer']['text'] );
        $this->assertSame( 'Upload it.', $merged[0]['mainEntity'][1]['acceptedAnswer']['text'] );
        $this->assertSame( array( 'Own?', 'Install?' ), array_column( $added[0]['mainEntity'], 'name' ) );
        $this->assertSame( 'From the block.', $added[0]['mainEntity'][0]['acceptedAnswer']['text'] );
    }

    /**
     * A FAQPage whose questions all repeat existing ones is left as it is.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_existing_faq_page_unchanged_when_every_question_repeats(): void {
        $this->stub_module();
        $this->load_kb( array( 'start' => array( self::entry( 1, 'Own?', 'From the block.' ) ) ) );
        $this->blocks = array( self::faq_block( 'start' ) );
        $own          = FaqSchema::questions(
            array(
                array(
                    'question' => 'Own?',
                    'answer'   => 'Yes.',
                ),
            )
        );
        $graph        = array(
            array(
                '@type'      => 'FAQPage',
                'mainEntity' => $own[0],
            ),
        );
        $this->article();

        $this->assertSame( $graph, ( new LicensioKbFaqSchema( new LicensioKbFaqEntries() ) )->add_schema_graph( $graph ) );
    }

    /**
     * With no entries left, no FAQPage is added.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_faq_page_without_entries(): void {
        $this->stub_module();
        $this->load_kb( array( 'start' => array( self::entry( 2, 'No excerpt?', '' ) ) ) );
        $this->blocks = array( self::faq_block( 'start' ) );
        $this->article();
        $graph = array( array( '@type' => 'TechArticle' ) );

        $this->assertSame( $graph, ( new LicensioKbFaqSchema( new LicensioKbFaqEntries() ) )->add_schema_graph( $graph ) );
    }

    /**
     * Module off, schema setting off, Licensio KB inactive or another page: the graph is unchanged.
     *
     * @since 1.0.0
     *
     * @dataProvider gate_provider
     *
     * @param bool|null $module_on Module state, or null to resolve it (Licensio KB inactive).
     * @param bool      $schema_on Schema setting.
     * @param bool      $singular  Whether the request is singular.
     *
     * @return void
     */
    public function test_gates_leave_the_graph_unchanged( ?bool $module_on, bool $schema_on, bool $singular ): void {
        $this->stub_module( $module_on, $schema_on );
        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturn( true );
        Functions\when( 'is_singular' )->justReturn( $singular );
        $this->load_kb( array( 'start' => array( self::entry( 1, 'Install?', 'Upload it.' ) ) ) );
        $this->blocks = array( self::faq_block( 'start' ) );
        $this->article();
        $graph = array( array( '@type' => 'TechArticle' ) );

        $this->assertSame( $graph, ( new LicensioKbFaqSchema( new LicensioKbFaqEntries() ) )->add_schema_graph( $graph ) );
        $this->assertSame( array(), Licensio_KB_FAQ_Block::$calls );
    }

    /**
     * Gate cases.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: bool|null, 1: bool, 2: bool}>
     */
    public static function gate_provider(): array {
        return array(
            'module off'          => array( false, true, true ),
            'schema setting off'  => array( true, false, true ),
            'licensio kb missing' => array( null, true, true ),
            'not singular'        => array( true, true, false ),
        );
    }

    /**
     * The module registers the graph filter after FaqSchema.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_registers_filter_after_faq_schema(): void {
        ( new LicensioKb() )->register_hooks();

        $this->assertSame( LicensioKbFaqSchema::PRIORITY, has_filter( 'statute_seo_schema_graph', LicensioKbFaqSchema::class . '->add_schema_graph()' ) );
        $this->assertGreaterThan( 20, LicensioKbFaqSchema::PRIORITY );
    }
}
