<?php
/**
 * Tests for the site-wide LocalBusiness schema.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LocalSeo;
use StatuteSeo\Frontend\OpeningHours;

/**
 * Local SEO settings can be empty, half saved or malformed. The schema must
 * still build, leaving the bad parts out.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LocalSeo
 * @covers \StatuteSeo\Frontend\OpeningHours
 */
class LocalSeoTest extends TestCase {

    /**
     * Set up Brain Monkey and the WordPress functions the builder calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
        Functions\when( 'esc_url_raw' )->alias(
            static function ( $url ) {
                return 0 === strpos( (string) $url, 'https://' ) ? (string) $url : '';
            }
        );
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\when( 'is_email' )->alias(
            static function ( $email ) {
                return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
            }
        );
        Functions\when( 'wp_get_attachment_url' )->alias(
            static function ( $id ) {
                return 42 === $id ? 'https://example.test/logo.png' : false;
            }
        );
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
     * Stub the Local SEO settings group and module state, then build the graph.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $values Stored Local SEO values.
     *
     * @return array<int, array<string, mixed>> Graph after the Local SEO filter.
     */
    private function graph_for( array $values ): array {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) use ( $values ) {
                return array_key_exists( $key, $values ) ? $values[ $key ] : $default_value;
            }
        );
        $settings->shouldReceive( 'get_schema' )->andReturn(
            array(
                'local_seo' => array(
                    'fields' => array(
                        'business_type' => array(
                            'options' => array(
                                array(
                                    'value' => 'LocalBusiness',
                                    'label' => 'LocalBusiness',
                                ),
                                array(
                                    'value' => 'Bakery',
                                    'label' => 'Bakery',
                                ),
                                array(
                                    'value' => 'Physician',
                                    'label' => 'Physician',
                                ),
                            ),
                        ),
                    ),
                ),
            )
        );
        $registry = Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' );
        $registry->shouldReceive( 'is_enabled' )->andReturn( true );

        return ( new LocalSeo() )->add_local_business_schema( array( array( '@type' => 'WebSite' ) ) );
    }

    /**
     * The values from the test site that broke the front page build a clean Bakery entity.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reported_values_build_a_clean_entity(): void {
        $graph = $this->graph_for(
            array(
                'business_type'    => 'Bakery',
                'business_name'    => 'Acme Bakery',
                'legal_name'       => '',
                'description'      => '',
                'logo_id'          => '',
                'street_address'   => '1 Main Street',
                'address_locality' => 'Anytown',
                'address_region'   => '',
                'postal_code'      => '',
                'address_country'  => 'US',
                'telephone'        => '',
                'email'            => '',
                'website'          => '',
                'geo_latitude'     => '',
                'geo_longitude'    => '',
                'opening_hours'    => array( 'Mo-Fr 07:00-17:00', 'Sa 08:00-13:00' ),
                'price_range'      => '',
                'same_as'          => array( 'https://www.facebook.com/acme' ),
            )
        );

        $this->assertCount( 2, $graph );
        $entity = $graph[1];

        $this->assertSame( 'Bakery', $entity['@type'] );
        $this->assertSame( 'Acme Bakery', $entity['name'] );
        $this->assertSame( 'https://example.test/', $entity['url'] );
        $this->assertSame(
            array(
                '@type'           => 'PostalAddress',
                'streetAddress'   => '1 Main Street',
                'addressLocality' => 'Anytown',
                'addressCountry'  => 'US',
            ),
            $entity['address']
        );
        $this->assertSame(
            array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ),
            $entity['openingHoursSpecification'][0]['dayOfWeek']
        );
        $this->assertSame( '07:00', $entity['openingHoursSpecification'][0]['opens'] );
        $this->assertSame( '17:00', $entity['openingHoursSpecification'][0]['closes'] );
        $this->assertSame( array( 'Saturday' ), $entity['openingHoursSpecification'][1]['dayOfWeek'] );
        $this->assertSame( array( 'https://www.facebook.com/acme' ), $entity['sameAs'] );
        foreach ( array( 'legalName', 'description', 'logo', 'geo', 'telephone', 'email', 'priceRange' ) as $key ) {
            $this->assertArrayNotHasKey( $key, $entity, $key );
        }
        $this->assertNotFalse( json_encode( $graph ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Checks the graph encodes.
    }

    /**
     * Malformed values are dropped instead of breaking the schema.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_malformed_values_are_dropped(): void {
        $graph = $this->graph_for(
            array(
                'business_type'    => 'Accounting Firm',
                'business_name'    => 'Acme',
                'legal_name'       => array( 'not', 'text' ),
                'logo_id'          => 'abc',
                'street_address'   => null,
                'address_locality' => array(),
                'email'            => 'not-an-email',
                'website'          => 'javascript:alert(1)',
                'geo_latitude'     => 'north',
                'geo_longitude'    => '18.4',
                'opening_hours'    => array( 'Someday 25:00-26:00', array( 'day' => 'Monday' ), 'Fr-Mo 09:00-17:00', 7 ),
                'price_range'      => array( '$$' ),
                'same_as'          => array( array( 'https://x.test' ), 5, 'ftp://bad', 'https://ok.test/acme' ),
            )
        );

        $entity = $graph[1];

        $this->assertSame( 'LocalBusiness', $entity['@type'] );
        $this->assertSame( 'https://example.test/', $entity['url'] );
        $this->assertSame( array( 'https://ok.test/acme' ), $entity['sameAs'] );
        foreach ( array( 'legalName', 'logo', 'address', 'geo', 'email', 'openingHoursSpecification', 'priceRange' ) as $key ) {
            $this->assertArrayNotHasKey( $key, $entity, $key );
        }
    }

    /**
     * Stored business types and the schema type each one outputs.
     *
     * Doctor, Lawyer and GymOrFitnessCenter look like schema.org type names but
     * are not schema.org types, so a value saved before they were renamed must
     * not reach the schema.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}> Stored type and expected schema type.
     */
    public static function business_types(): array {
        return array(
            'offered type'      => array( 'Physician', 'Physician' ),
            'old Doctor'        => array( 'Doctor', 'LocalBusiness' ),
            'old Lawyer'        => array( 'Lawyer', 'LocalBusiness' ),
            'old gym type'      => array( 'GymOrFitnessCenter', 'LocalBusiness' ),
            'old accounting'    => array( 'Accounting Firm', 'LocalBusiness' ),
            'wrong letter case' => array( 'bakery', 'LocalBusiness' ),
        );
    }

    /**
     * Only a business type the settings screen offers is output; anything else falls back to LocalBusiness.
     *
     * @dataProvider business_types
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @param string $stored   Stored business type.
     * @param string $expected Expected schema type.
     *
     * @return void
     */
    public function test_business_type_must_be_offered( string $stored, string $expected ): void {
        $graph = $this->graph_for(
            array(
                'business_type' => $stored,
                'business_name' => 'Acme',
            )
        );

        $this->assertSame( $expected, $graph[1]['@type'] );
    }

    /**
     * A valid logo ID, geo pair and price range are kept.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_valid_optional_values_are_kept(): void {
        $graph = $this->graph_for(
            array(
                'business_name' => 'Acme',
                'logo_id'       => '42',
                'geo_latitude'  => '-33.9',
                'geo_longitude' => '18.4',
                'price_range'   => '$$$',
                'email'         => 'hello@example.test',
            )
        );

        $entity = $graph[1];

        $this->assertSame( 'https://example.test/logo.png', $entity['logo'] );
        $this->assertSame( -33.9, $entity['geo']['latitude'] );
        $this->assertSame( 18.4, $entity['geo']['longitude'] );
        $this->assertSame( '$$$', $entity['priceRange'] );
        $this->assertSame( 'hello@example.test', $entity['email'] );
    }

    /**
     * No business name means no entity at all.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_business_name_adds_nothing(): void {
        $graph = $this->graph_for( array( 'business_name' => array() ) );

        $this->assertCount( 1, $graph );
    }

    /**
     * Day lists with commas and ranges expand to day names in week order.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_opening_hours_day_lists_expand(): void {
        $spec = OpeningHours::to_specification( array( 'Sa,Mo-We 9:30-12:00', 'su 10:00 - 14:00' ) );

        $this->assertSame( array( 'Monday', 'Tuesday', 'Wednesday', 'Saturday' ), $spec[0]['dayOfWeek'] );
        $this->assertSame( '09:30', $spec[0]['opens'] );
        $this->assertSame( array( 'Sunday' ), $spec[1]['dayOfWeek'] );
        $this->assertSame( array(), OpeningHours::to_specification( 'Mo-Fr 09:00-17:00' ) );
    }

    /**
     * Lines that are not a day list followed by a time range are dropped; valid lines around them are kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_opening_hours_invalid_lines_are_dropped(): void {
        $spec = OpeningHours::to_specification(
            array(
                'Su closed',
                'Monday 09:00-17:00',
                'Mo, 09:00-17:00',
                'Mo-Fr 09:00',
                'Mo-Fr 24:00-17:00',
                'Fr-Mo 09:00-17:00',
                '',
                'Mo-Fr 07:00-17:00',
            )
        );

        $this->assertCount( 1, $spec );
        $this->assertSame( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ), $spec[0]['dayOfWeek'] );
        $this->assertSame( '07:00', $spec[0]['opens'] );
        $this->assertSame( '17:00', $spec[0]['closes'] );
    }
}
