<?php
/**
 * Tests for the field names of the post SEO abilities.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Abilities\PostSeo\PostSeoFieldMap;

/**
 * Covers mapping field names to meta keys, typing stored values and the
 * fields schemas.
 *
 * @covers \StatuteSeo\Abilities\PostSeo\PostSeoFieldMap
 */
class PostSeoFieldMapTest extends TestCase {

    use MatchesSchema;

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubs(
            array(
                '__'             => null,
                'wp_json_encode' => 'json_encode',
            )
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
     * Stored values come back typed, so a post with no SEO meta still matches the output schema.
     *
     * @return void
     */
    public function test_to_fields_types_stored_values(): void {
        $map = new PostSeoFieldMap();

        $empty = $map->to_fields( array() );
        $this->assertSame( '', $empty['title'] );
        $this->assertSame( array(), $empty['focus_keywords'] );
        $this->assertFalse( $empty['pillar_content'] );
        $this->assertMatchesSchema( $empty, $map->schema( false ) );

        $fields = $map->to_fields(
            array(
                '_statute_seo_focus_keywords' => 'seo, law firm ,',
                '_statute_seo_pillar_content' => '1',
                '_statute_seo_robots'         => array( 'noindex', '' ),
                '_statute_seo_title'          => false,
            )
        );
        $this->assertSame( array( 'seo', 'law firm' ), $fields['focus_keywords'] );
        $this->assertTrue( $fields['pillar_content'] );
        $this->assertSame( array( 'noindex' ), $fields['robots'] );
        $this->assertSame( '', $fields['title'] );
    }

    /**
     * Writable fields map to their meta keys; read-only and unknown ones are dropped.
     *
     * @return void
     */
    public function test_to_meta(): void {
        $this->assertSame(
            array(
                '_statute_seo_title'             => 'T',
                '_statute_seo_meta_description'  => 'D',
                '_statute_seo_twitter_card_type' => 'summary',
            ),
            ( new PostSeoFieldMap() )->to_meta(
                array(
                    'title'             => 'T',
                    'description'       => 'D',
                    'facebook_image'    => 'https://example.test/a.png',
                    'unknown'           => 'x',
                    'twitter_card_type' => 'summary',
                )
            )
        );
    }

    /**
     * The update schema has only writable fields, each length or value limited, and needs one field.
     *
     * @return void
     */
    public function test_writable_schema(): void {
        $schema = ( new PostSeoFieldMap() )->schema( true );

        $this->assertSame( 1, $schema['minProperties'] );
        $this->assertFalse( $schema['additionalProperties'] );
        $this->assertArrayNotHasKey( 'facebook_image', $schema['properties'] );
        $this->assertArrayNotHasKey( 'twitter_image', $schema['properties'] );
        foreach ( $schema['properties'] as $name => $property ) {
            $limited = isset( $property['maxLength'] ) || isset( $property['enum'] ) || isset( $property['items'] ) || 'boolean' === $property['type'];
            $this->assertTrue( $limited, $name . ' must be limited' );
        }
        $this->assertSame( PostSeoFieldMap::ROBOTS, $schema['properties']['robots']['items']['enum'] );
    }

    /**
     * The schema type takes an empty string, none and every type the drawer's Schema tab offers, and nothing the front end cannot print.
     *
     * @return void
     */
    public function test_schema_type_takes_the_drawer_types(): void {
        $enum = ( new PostSeoFieldMap() )->schema( true )['properties']['schema_type']['enum'];

        $drawer = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/seo-drawer/schemaType.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file in a test.
        $this->assertSame( 1, preg_match( '/export const SCHEMA_TYPES = \[(.*?)\]/s', $drawer, $list ) );
        preg_match_all( "/'([A-Za-z]+)'/", $list[1], $types );
        $this->assertNotEmpty( $types[1] );

        foreach ( array_merge( array( '', 'none' ), $types[1] ) as $type ) {
            $this->assertContains( $type, $enum, $type );
        }
        foreach ( array( 'FAQPage', 'BlogPost', 'article' ) as $type ) {
            $this->assertNotContains( $type, $enum, $type );
        }
    }

    /**
     * The read schema type names the values an update accepts, so an agent does not send back an imported type.
     *
     * @return void
     */
    public function test_read_schema_type_names_the_accepted_values(): void {
        $map         = new PostSeoFieldMap();
        $description = $map->schema( false )['properties']['schema_type']['description'];

        $this->assertStringContainsString( 'statute-seo/update-post-seo accepts an empty string or one of none, Article, BlogPosting', $description );
        foreach ( array_filter( $map->schema( true )['properties']['schema_type']['enum'] ) as $type ) {
            $this->assertStringContainsString( $type, $description );
        }
    }
}
