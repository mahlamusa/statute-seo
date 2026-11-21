<?php
/**
 * Tests for OptimizeRequestBuilder.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\Optimize\OptimizeRequestBuilder;
use StatuteSeo\Optimize\OptimizeService;
use WP_Post;

/**
 * Covers the per-post optimize request shape.
 *
 * @covers \StatuteSeo\Optimize\OptimizeRequestBuilder
 */
class OptimizeRequestBuilderTest extends TestCase {

    /**
     * Set up Brain\Monkey and WordPress function stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/how-to-choose/' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'wpautop' )->returnArg();
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key ) {
                $meta = array(
                    '_statute_seo_title'            => 'Old title',
                    '_statute_seo_meta_description' => '',
                    '_statute_seo_focus_keywords'   => array( 'family lawyer', 'family lawyer' ),
                );
                return $meta[ $key ] ?? '';
            }
        );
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
     * A post under test.
     *
     * @return WP_Post Post.
     */
    private function post(): WP_Post {
        $post               = new WP_Post();
        $post->ID           = 42;
        $post->post_type    = 'post';
        $post->post_title   = 'How to Choose a Family Lawyer';
        $post->post_content = '<p>Body text.</p>';
        return $post;
    }

    /**
     * Audit result failing the given criterion IDs.
     *
     * @param string[] $failing Criterion IDs that fail.
     *
     * @return array<string, mixed> Audit result.
     */
    private function audit( array $failing ): array {
        $rows = array();
        foreach ( $failing as $id ) {
            $rows[] = array(
                'id'     => $id,
                'status' => 'fail',
            );
        }
        return array( 'criteria' => array( 'basic' => $rows ) );
    }

    /**
     * The payload carries SEO fields, metrics and blocks, without site_posts.
     *
     * @return void
     */
    public function test_builds_contract_payload_without_site_posts(): void {
        Functions\expect( 'get_posts' )->never();

        $payload = ( new OptimizeRequestBuilder() )->build( $this->post(), $this->audit( array( 'title_power_word', 'external_links' ) ), OptimizeMetrics::group_keys() );

        $this->assertSame(
            array(
                'post_id'          => 42,
                'post_type'        => 'post',
                'url'              => 'https://example.test/how-to-choose/',
                'title'            => 'How to Choose a Family Lawyer',
                'seo_title'        => 'Old title',
                'meta_description' => '',
                'focus_keywords'   => array( 'family lawyer' ),
                'language'         => 'en',
                'metrics'          => array( 'title_power_word' ),
                'blocks'           => array(
                    array(
                        'index'      => 0,
                        'type'       => 'paragraph',
                        'text'       => 'Body text.',
                        'rewritable' => true,
                    ),
                ),
            ),
            $payload
        );
    }

    /**
     * A post in a language the plugin has word lists for sends the word-list
     * metrics and its language.
     *
     * @return void
     */
    public function test_listed_language_sends_word_list_metrics(): void {
        Functions\when( 'get_locale' )->justReturn( 'es_ES' );

        $payload = ( new OptimizeRequestBuilder() )->build( $this->post(), $this->audit( array_keys( OptimizeMetrics::WORD_LIST_METRICS ) ), OptimizeMetrics::group_keys() );

        $this->assertSame( 'es', $payload['language'] );
        $this->assertSame( array( 'title_power_word', 'title_sentiment', 'transition_words' ), $payload['metrics'] );
    }

    /**
     * A post in a language without word lists leaves the word-list metrics out
     * but still sends its language.
     *
     * @return void
     */
    public function test_unlisted_language_leaves_out_word_list_metrics(): void {
        Functions\when( 'get_locale' )->justReturn( 'nl_NL' );

        $payload = ( new OptimizeRequestBuilder() )->build( $this->post(), $this->audit( array( 'title_power_word', 'title_sentiment', 'transition_words', 'seo_title_length' ) ), OptimizeMetrics::group_keys() );

        $this->assertSame( 'nl', $payload['language'] );
        $this->assertSame( array( 'seo_title_length' ), $payload['metrics'] );
    }

    /**
     * Every language the plugin has word lists for gets all three metrics.
     *
     * @return void
     */
    public function test_every_listed_language_supports_word_list_metrics(): void {
        foreach ( array( 'en', 'es', 'fr', 'de', 'pt', 'it' ) as $language ) {
            foreach ( array_keys( OptimizeMetrics::WORD_LIST_METRICS ) as $id ) {
                $this->assertTrue( OptimizeMetrics::supports_language( $id, $language ), $id . ' ' . $language );
            }
        }
        $this->assertFalse( OptimizeMetrics::supports_language( 'title_power_word', '..' ) );
        $this->assertTrue( OptimizeMetrics::supports_language( 'seo_title_length', 'nl' ) );
    }

    /**
     * Site posts are sent only when internal links fail.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_site_posts_when_internal_links_fail(): void {
        $other             = new WP_Post();
        $other->ID         = 7;
        $other->post_title = 'Divorce mediation steps';

        Functions\expect( 'get_posts' )
            ->once()
            ->with(
                Mockery::on(
                    static function ( $args ) {
                        return isset( $args['meta_key'] );
                    }
                )
            )
            ->andReturn( array() );
        Functions\expect( 'get_posts' )
            ->once()
            ->with(
                Mockery::on(
                    static function ( $args ) {
                        return ! isset( $args['meta_key'] ) && ! isset( $args['exclude'] ) && 201 === $args['posts_per_page'] && 'publish' === $args['post_status'];
                    }
                )
            )
            ->andReturn( array( $other ) );

        $payload = ( new OptimizeRequestBuilder() )->build( $this->post(), $this->audit( array( 'internal_links' ) ), OptimizeMetrics::group_keys() );

        $this->assertSame(
            array(
                array(
                    'id'    => 7,
                    'title' => 'Divorce mediation steps',
                    'url'   => 'https://example.test/how-to-choose/',
                ),
            ),
            $payload['site_posts']
        );
    }

    /**
     * A post with no failing AI-fixable metric is not sent.
     *
     * @return void
     */
    public function test_refuses_post_with_nothing_to_optimize(): void {
        $builder = new OptimizeRequestBuilder();
        $this->assertSame( OptimizeService::NOTHING_TO_OPTIMIZE, $builder->build( $this->post(), $this->audit( array( 'external_links', 'og_image_present' ) ), OptimizeMetrics::group_keys() )->get_error_code() );
        $this->assertSame( OptimizeService::NOTHING_TO_OPTIMIZE, $builder->build( $this->post(), $this->audit( array( 'title_power_word' ) ), array( 'body' ) )->get_error_code() );
    }

    /**
     * A password protected post is refused before its body is read.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refuses_password_protected_post(): void {
        $post                = $this->post();
        $post->post_password = 'secret';

        $result = ( new OptimizeRequestBuilder() )->build( $post, $this->audit( array( 'passive_voice' ) ), OptimizeMetrics::group_keys() );

        $this->assertSame( 'password_protected', $result->get_error_code() );
    }

    /**
     * A post over the content size limit is refused locally.
     *
     * @return void
     */
    public function test_refuses_post_over_size_limit(): void {
        $post               = $this->post();
        $post->post_content = '<p>' . str_repeat( 'a', OptimizeRequestBuilder::MAX_CONTENT_CHARS + 1 ) . '</p>';

        $result = ( new OptimizeRequestBuilder() )->build( $post, $this->audit( array( 'passive_voice' ) ), OptimizeMetrics::group_keys() );

        $this->assertSame( OptimizeService::CONTENT_TOO_LONG, $result->get_error_code() );
    }

    /**
     * The block count limit applies too.
     *
     * @return void
     */
    public function test_exceeds_limits_counts_blocks(): void {
        $this->assertFalse( OptimizeRequestBuilder::exceeds_limits( array( 'blocks' => array_fill( 0, OptimizeRequestBuilder::MAX_BLOCKS, array( 'type' => 'other' ) ) ) ) );
        $this->assertTrue( OptimizeRequestBuilder::exceeds_limits( array( 'blocks' => array_fill( 0, OptimizeRequestBuilder::MAX_BLOCKS + 1, array( 'type' => 'other' ) ) ) ) );
    }

    /**
     * Alt text and link candidate titles count towards the text cap.
     *
     * @return void
     */
    public function test_exceeds_limits_counts_alt_and_site_post_titles(): void {
        $half = (int) ( OptimizeRequestBuilder::MAX_CONTENT_CHARS / 2 );
        $this->assertTrue(
            OptimizeRequestBuilder::exceeds_limits(
                array(
                    'blocks'     => array(
                        array(
                            'type' => 'paragraph',
                            'text' => str_repeat( 'a', $half ),
                        ),
                        array(
                            'type' => 'image',
                            'alt'  => str_repeat( 'b', $half ),
                        ),
                    ),
                    'site_posts' => array( array( 'title' => 'x' ) ),
                )
            )
        );
        $this->assertFalse(
            OptimizeRequestBuilder::exceeds_limits(
                array(
                    'blocks'     => array(
                        array(
                            'type' => 'paragraph',
                            'text' => str_repeat( 'a', $half ),
                        ),
                    ),
                    'site_posts' => array( array( 'title' => str_repeat( 'c', $half ) ) ),
                )
            )
        );
    }

    /**
     * Image fields are kept within the cloud field limits.
     *
     * @return void
     */
    public function test_fit_field_limits(): void {
        $blocks = OptimizeRequestBuilder::fit_field_limits(
            array(
                array(
                    'index' => 0,
                    'type'  => 'image',
                    'src'   => 'data:image/png;base64,' . str_repeat( 'A', 3000 ),
                    'alt'   => str_repeat( 'é', 1200 ),
                ),
                array(
                    'index' => 1,
                    'type'  => 'paragraph',
                    'text'  => 'Keep',
                ),
            )
        );

        $this->assertSame( '', $blocks[0]['src'] );
        $this->assertSame( 1000, mb_strlen( $blocks[0]['alt'], 'UTF-8' ) );
        $this->assertSame( 'Keep', $blocks[1]['text'] );
    }
}
