<?php
/**
 * Tests for the FAQ section reader and FAQPage schema.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\FaqContentReader;
use StatuteSeo\Frontend\FaqSchema;
use WP_Post;

/**
 * Covers reading FAQ blocks back from post content and the FAQPage entity.
 *
 * @covers \StatuteSeo\Frontend\FaqContentReader
 * @covers \StatuteSeo\Frontend\FaqSchema
 */
class FaqSchemaTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_post_meta' )->justReturn( '' );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Block markup as the FAQ generator inserts it.
     *
     * @return string Post content.
     */
    private static function faq_block(): string {
        return '<!-- wp:paragraph --><p>Intro.</p><!-- /wp:paragraph -->'
            . '<!-- wp:details --><details class="wp-block-details"><summary>Not a FAQ</summary><!-- wp:paragraph --><p>Outside.</p><!-- /wp:paragraph --></details><!-- /wp:details -->'
            . '<!-- wp:group {"className":"statute-seo-faq"} --><div class="wp-block-group statute-seo-faq">'
            . '<!-- wp:heading --><h2 class="wp-block-heading">Frequently asked questions</h2><!-- /wp:heading -->'
            . '<!-- wp:details --><details class="wp-block-details"><summary>Is &lt;script&gt; text safe &amp; sound?</summary>'
            . '<!-- wp:paragraph --><p>Yes, it is <strong>plain</strong>!</p><!-- /wp:paragraph -->'
            . '<!-- wp:paragraph --><p>Second paragraph.</p><!-- /wp:paragraph --></details><!-- /wp:details -->'
            . '<!-- wp:details --><details class="wp-block-details"><summary>Empty answer</summary></details><!-- /wp:details -->'
            . '<!-- wp:details --><details class="wp-block-details"><summary>Ünïcode?</summary><!-- wp:paragraph --><p>Ja.</p><!-- /wp:paragraph --></details><!-- /wp:details -->'
            . '</div><!-- /wp:group -->';
    }

    /**
     * A post double with content.
     *
     * @param string $content Post content.
     *
     * @return WP_Post Post.
     */
    private function post( string $content ): WP_Post {
        $post               = Mockery::mock( WP_Post::class );
        $post->ID           = 9;
        $post->post_content = $content;
        return $post;
    }

    /**
     * Only details inside the FAQ section are read, as decoded plain text.
     *
     * @return void
     */
    public function test_reader_reads_pairs_inside_the_section(): void {
        $this->assertSame(
            array(
                array(
                    'question' => 'Is <script> text safe & sound?',
                    'answer'   => 'Yes, it is plain! Second paragraph.',
                ),
                array(
                    'question' => 'Ünïcode?',
                    'answer'   => 'Ja.',
                ),
            ),
            ( new FaqContentReader() )->read( self::faq_block() )
        );
    }

    /**
     * Plain HTML with the section class is read too, and content without it yields nothing.
     *
     * @return void
     */
    public function test_reader_handles_plain_html_and_no_section(): void {
        $reader = new FaqContentReader();

        $this->assertSame(
            array(
                array(
                    'question' => 'Q',
                    'answer'   => 'A',
                ),
            ),
            $reader->read( '<div class="statute-seo-faq"><details><summary>Q</summary>A</details></div>' )
        );
        $this->assertSame( array(), $reader->read( '<details><summary>Q</summary><p>A</p></details>' ) );
        $this->assertSame( array(), $reader->read( '' ) );
    }

    /**
     * The FAQPage entity holds one Question per pair.
     *
     * @return void
     */
    public function test_builds_faq_page(): void {
        $entity = ( new FaqSchema( new FaqContentReader() ) )->build( $this->post( self::faq_block() ), array() );

        $this->assertSame( 'FAQPage', $entity['@type'] );
        $this->assertSame( 'https://example.test/post/#faq', $entity['@id'] );
        $this->assertCount( 2, $entity['mainEntity'] );
        $this->assertSame(
            array(
                '@type'          => 'Question',
                'name'           => 'Ünïcode?',
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text'  => 'Ja.',
                ),
            ),
            $entity['mainEntity'][1]
        );

        // Decoded text stays plain and is made safe by the JSON-LD encoding.
        $this->assertSame( 'Is <script> text safe & sound?', $entity['mainEntity'][0]['name'] );
        $json = json_encode( $entity, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Same flags as SchemaOutput; WordPress is not loaded in unit tests.
        $this->assertStringNotContainsString( '<', $json );
        $this->assertStringContainsString( 'Is \\u003Cscript\\u003E text safe \\u0026 sound?', $json );
    }

    /**
     * The classic editor FAQ, as saved from the Visual tab with its paragraph tags stripped, outputs a FAQPage.
     *
     * @return void
     */
    public function test_builds_faq_page_from_classic_editor_markup(): void {
        $content = "Intro.\n\n<div class=\"statute-seo-faq\">\n<h2>Frequently asked questions</h2>\n"
            . "<details><summary>Is it &lt;safe&gt;?</summary>Yes.\n\nReally &amp; truly.</details>\n"
            . "<details><summary>Second?</summary>Ja.</details>\n</div>";

        $entity = ( new FaqSchema( new FaqContentReader() ) )->build( $this->post( $content ), array() );

        $this->assertSame( 'FAQPage', $entity['@type'] );
        $this->assertCount( 2, $entity['mainEntity'] );
        $this->assertSame( 'Is it <safe>?', $entity['mainEntity'][0]['name'] );
        $this->assertSame( 'Yes. Really & truly.', $entity['mainEntity'][0]['acceptedAnswer']['text'] );
        $this->assertSame( 'Ja.', $entity['mainEntity'][1]['acceptedAnswer']['text'] );
    }

    /**
     * Malformed markup is read without warnings and keeps the pairs it can.
     *
     * @return void
     */
    public function test_reader_tolerates_malformed_markup(): void {
        $content = '<div class="statute-seo-faq"><p>Unclosed <b>bold'
            . '<details><summary>Q1</summary><p>A1</details>'
            . '<details><summary>Q2</summary>A2 &nbsp; &bogus; <span>tail'
            . '</div></div></span>';

        $pairs = ( new FaqContentReader() )->read( $content );

        $this->assertSame( 'Q1', $pairs[0]['question'] );
        $this->assertSame( 'A1', $pairs[0]['answer'] );
        $this->assertSame( 'Q2', $pairs[1]['question'] );
        $this->assertStringStartsWith( 'A2', $pairs[1]['answer'] );
        $this->assertSame( array(), libxml_get_errors() );
    }

    /**
     * A page built with Elementor gets the FAQPage from its Text Editor widgets.
     *
     * @return void
     */
    public function test_builds_faq_page_from_elementor_text_editor_widgets(): void {
        $faq  = '<div class="statute-seo-faq"><h2>FAQ</h2><details><summary>Rock plate?</summary><p>On sharp trails.</p></details></div>';
        $data = array(
            array(
                'elType'   => 'container',
                'elements' => array(
                    array(
                        'elType'     => 'widget',
                        'widgetType' => 'heading',
                        'settings'   => array( 'title' => 'Trail shoes' ),
                    ),
                    array(
                        'elType'     => 'widget',
                        'widgetType' => 'text-editor',
                        'settings'   => array( 'editor' => $faq ),
                    ),
                ),
            ),
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key ) use ( $data ) {
                return array(
                    '_elementor_edit_mode' => 'builder',
                    '_elementor_data'      => json_encode( $data ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test fixture without WordPress.
                )[ $key ] ?? '';
            }
        );

        // Elementor's plain copy in the post content has lost the class.
        $entity = ( new FaqSchema( new FaqContentReader() ) )->build( $this->post( '<h2>FAQ</h2><details><summary>Rock plate?</summary><p>On sharp trails.</p></details>' ), array() );

        $this->assertSame( 'Rock plate?', $entity['mainEntity'][0]['name'] );
        $this->assertCount( 1, $entity['mainEntity'] );
    }

    /**
     * A page not built with Elementor reads only its content.
     *
     * @return void
     */
    public function test_ignores_elementor_data_of_a_page_not_built_with_elementor(): void {
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key ) {
                return '_elementor_data' === $key ? '[{"widgetType":"text-editor","settings":{"editor":"<div class=\\"statute-seo-faq\\"><details><summary>Q</summary><p>A</p></details></div>"}}]' : '';
            }
        );

        $this->assertNull( ( new FaqSchema( new FaqContentReader() ) )->build( $this->post( '<p>No FAQ.</p>' ), array() ) );
    }

    /**
     * No second FAQPage when the graph already has one.
     *
     * @return void
     */
    public function test_skips_when_graph_has_faq_page(): void {
        $schema = new FaqSchema( new FaqContentReader() );

        $this->assertNull( $schema->build( $this->post( self::faq_block() ), array( array( '@type' => 'FAQPage' ) ) ) );
        $this->assertNull( $schema->build( $this->post( self::faq_block() ), array( array( '@type' => array( 'WebPage', 'FAQPage' ) ) ) ) );
        $this->assertNull( $schema->build( $this->post( '<p>No FAQ.</p>' ), array() ) );
    }

    /**
     * A password protected post gives no FAQPage.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_password_protected_post(): void {
        $post                = $this->post( self::faq_block() );
        $post->post_password = 'secret';

        $this->assertNull( ( new FaqSchema( new FaqContentReader() ) )->build( $post, array() ) );
    }

    /**
     * The graph filter appends the entity on singular views only.
     *
     * @return void
     */
    public function test_graph_filter_appends_on_singular(): void {
        $post = $this->post( self::faq_block() );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post );

        $graph = ( new FaqSchema( new FaqContentReader() ) )->add_schema_graph( array( array( '@type' => 'WebPage' ) ) );
        $this->assertCount( 2, $graph );
        $this->assertSame( 'FAQPage', $graph[1]['@type'] );

        Functions\when( 'is_singular' )->justReturn( false );
        $this->assertCount( 1, ( new FaqSchema( new FaqContentReader() ) )->add_schema_graph( array( array( '@type' => 'WebPage' ) ) ) );
    }
}
