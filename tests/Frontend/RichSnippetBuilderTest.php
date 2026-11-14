<?php
/**
 * Tests that every per-post rich snippet type reaches its schema builder.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Frontend\RichSnippet;
use WP_Post;

/**
 * A schema type chosen on a post must produce its entity. The builder for
 * LocalBusiness was once unreachable because the method name was derived
 * from the type name and did not match.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\RichSnippet
 */
class RichSnippetBuilderTest extends TestCase {

    /**
     * Set up Brain\Monkey and the WordPress functions the builders call.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $data = array(
            'name'       => 'Acme',
            'mainEntity' => array(
                array(
                    'name'           => 'Question',
                    'acceptedAnswer' => 'Answer',
                ),
            ),
        );
        Functions\when( 'get_post_meta' )->justReturn( json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fixture stands in for the stored meta value.
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( '__' )->returnArg();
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
     * Every per-post complex schema type and the entity @type it outputs.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}> Selected type and expected @type.
     */
    public static function complex_types(): array {
        return array(
            'Recipe'              => array( 'Recipe', 'Recipe' ),
            'HowTo'               => array( 'HowTo', 'HowTo' ),
            'FAQ'                 => array( 'FAQ', 'FAQPage' ),
            'Course'              => array( 'Course', 'Course' ),
            'Event'               => array( 'Event', 'Event' ),
            'Review'              => array( 'Review', 'Review' ),
            'Person'              => array( 'Person', 'Person' ),
            'LocalBusiness'       => array( 'LocalBusiness', 'LocalBusiness' ),
            'SoftwareApplication' => array( 'SoftwareApplication', 'SoftwareApplication' ),
        );
    }

    /**
     * Each complex type is recognised and builds a non-empty entity of the right @type.
     *
     * @dataProvider complex_types
     *
     * @since 1.0.0
     *
     * @param string $type          Schema type selected on the post.
     * @param string $expected_type Expected @type of the built entity.
     *
     * @return void
     */
    public function test_complex_type_builds_its_entity( string $type, string $expected_type ): void {
        $this->assertTrue( RichSnippet::is_complex_type( $type ) );

        $post             = new WP_Post();
        $post->ID         = 7;
        $post->post_title = 'Acme';

        $method = new ReflectionMethod( RichSnippet::class, 'build_schema' );
        $method->setAccessible( true );
        $schema = $method->invoke( new RichSnippet(), $type, $post );

        $this->assertNotEmpty( $schema );
        $this->assertSame( $expected_type, $schema['@type'] );
        $this->assertStringStartsWith( 'https://example.test/post/#', $schema['@id'] );
    }

    /**
     * Article variants and none are not complex types.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_article_variants_are_not_complex_types(): void {
        foreach ( array( 'none', 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', '' ) as $type ) {
            $this->assertFalse( RichSnippet::is_complex_type( $type ), $type );
        }
    }

    /**
     * A LocalBusiness without an address or telephone omits both rather than printing empty strings.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_local_business_omits_empty_properties(): void {
        $post             = new WP_Post();
        $post->ID         = 7;
        $post->post_title = 'Acme';

        $method = new ReflectionMethod( RichSnippet::class, 'build_schema' );
        $method->setAccessible( true );
        $schema = $method->invoke( new RichSnippet(), 'LocalBusiness', $post );

        $this->assertSame( 'Acme', $schema['name'] );
        $this->assertArrayNotHasKey( 'address', $schema );
        $this->assertArrayNotHasKey( 'telephone', $schema );
    }

    /**
     * Build a schema entity from the given stored schema data.
     *
     * @since 1.0.0
     *
     * @param string               $type Schema type selected on the post.
     * @param array<string, mixed> $data Stored schema data.
     *
     * @return array<string, mixed> Built entity.
     */
    private function build_with( string $type, array $data ): array {
        Functions\when( 'get_post_meta' )->justReturn( json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fixture stands in for the stored meta value.
        $post             = new WP_Post();
        $post->ID         = 7;
        $post->post_title = 'Acme';

        $method = new ReflectionMethod( RichSnippet::class, 'build_schema' );
        $method->setAccessible( true );

        return $method->invoke( new RichSnippet(), $type, $post );
    }

    /**
     * A Review without a rating omits reviewRating rather than claiming the lowest rating.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_review_without_rating_omits_it(): void {
        $schema = $this->build_with( 'Review', array( 'itemReviewed' => 'Widget' ) );

        $this->assertArrayNotHasKey( 'reviewRating', $schema );
    }

    /**
     * A Review rating is kept, whether stored as a string or a number, and clamped to the scale.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_review_rating_is_kept_and_clamped(): void {
        $this->assertSame( 4.0, $this->build_with( 'Review', array( 'reviewRating' => '4' ) )['reviewRating'] );
        $this->assertSame( 3.0, $this->build_with( 'Review', array( 'reviewRating' => 3 ) )['reviewRating'] );
        $this->assertSame( 5.0, $this->build_with( 'Review', array( 'reviewRating' => '9' ) )['reviewRating'] );
    }

    /**
     * An offer without a price is omitted; a price of 0 is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_offer_needs_a_price(): void {
        $this->assertArrayNotHasKey( 'offers', $this->build_with( 'Event', array( 'offers' => array( 'currency' => 'EUR' ) ) ) );
        $this->assertArrayNotHasKey( 'offers', $this->build_with( 'SoftwareApplication', array( 'offers' => array( 'price' => '' ) ) ) );

        $offer = $this->build_with( 'SoftwareApplication', array( 'offers' => array( 'price' => '0' ) ) )['offers'];
        $this->assertSame( '0', $offer['price'] );
        $this->assertSame( 'USD', $offer['priceCurrency'] );
    }
}
