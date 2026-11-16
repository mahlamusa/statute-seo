<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Local SEO integration: LocalBusiness schema for local businesses.
 *
 * @since 1.0.0
 */
class LocalSeo {

    /**
     * Settings group holding the Local SEO fields.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const GROUP = 'local_seo';

    /**
     * Cached module enabled state.
     *
     * @var bool|null
     */
    private static $enabled = null;

    /**
     * Register hooks.
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_local_business_schema' ) );
    }

    /**
     * Check if the Local SEO module is enabled.
     *
     * @return bool
     */
    public static function is_module_enabled(): bool {
        if ( null === self::$enabled ) {
            self::$enabled = ModuleRegistry::is_enabled( 'local-seo' );
        }
        return self::$enabled;
    }

    /**
     * Add LocalBusiness schema to the graph on all pages.
     *
     * @param array $graph Schema graph items.
     * @return array
     */
    public function add_local_business_schema( array $graph ): array {
        if ( ! self::is_module_enabled() ) {
            return $graph;
        }

        $schema = $this->build_local_business_schema();
        if ( empty( $schema ) ) {
            return $graph;
        }

        $graph[] = $schema;
        return $graph;
    }

    /**
     * Build LocalBusiness schema from settings.
     *
     * Every value is read defensively: settings that are empty, of the wrong
     * type or malformed are left out of the entity instead of breaking the
     * schema output.
     *
     * @since 1.0.0
     *
     * @return array LocalBusiness entity, or an empty array when no business name is set.
     */
    private function build_local_business_schema(): array {
        $business_name = $this->text( 'business_name' );
        if ( '' === $business_name ) {
            return array();
        }

        // Only a type the settings screen offers is a known schema.org type.
        $type = $this->text( 'business_type' );
        if ( ! in_array( $type, $this->business_types(), true ) ) {
            $type = 'LocalBusiness';
        }

        $schema = array(
            '@type' => $type,
            '@id'   => home_url( '/' ) . '#localbusiness',
            'name'  => $business_name,
        );

        $legal_name = $this->text( 'legal_name' );
        if ( '' !== $legal_name ) {
            $schema['legalName'] = $legal_name;
        }

        $description = $this->text( 'description' );
        if ( '' !== $description ) {
            $schema['description'] = $description;
        }

        $website       = esc_url_raw( $this->text( 'website' ) );
        $schema['url'] = '' !== $website ? $website : home_url( '/' );

        $logo_id = absint( $this->text( 'logo_id' ) );
        if ( $logo_id ) {
            $logo_url = wp_get_attachment_url( $logo_id );
            if ( $logo_url ) {
                $schema['logo'] = $logo_url;
            }
        }

        $address = array_filter(
            array(
                'streetAddress'   => $this->text( 'street_address' ),
                'addressLocality' => $this->text( 'address_locality' ),
                'addressRegion'   => $this->text( 'address_region' ),
                'postalCode'      => $this->text( 'postal_code' ),
                'addressCountry'  => $this->text( 'address_country' ),
            ),
            'strlen'
        );
        if ( isset( $address['streetAddress'] ) || isset( $address['addressLocality'] ) ) {
            $schema['address'] = array_merge( array( '@type' => 'PostalAddress' ), $address );
        }

        $lat = $this->text( 'geo_latitude' );
        $lng = $this->text( 'geo_longitude' );
        if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
            $schema['geo'] = array(
                '@type'     => 'GeoCoordinates',
                'latitude'  => (float) $lat,
                'longitude' => (float) $lng,
            );
        }

        $telephone = $this->text( 'telephone' );
        if ( '' !== $telephone ) {
            $schema['telephone'] = $telephone;
        }

        $email = $this->text( 'email' );
        if ( '' !== $email && is_email( $email ) ) {
            $schema['email'] = $email;
        }

        $hours = OpeningHours::to_specification( Settings::get( self::GROUP, 'opening_hours', array() ) );
        if ( ! empty( $hours ) ) {
            $schema['openingHoursSpecification'] = $hours;
        }

        $price_range = $this->text( 'price_range' );
        if ( '' !== $price_range ) {
            $schema['priceRange'] = $price_range;
        }

        $same_as = Settings::get( self::GROUP, 'same_as', array() );
        if ( is_array( $same_as ) ) {
            $profiles = array_values( array_filter( array_map( 'esc_url_raw', array_filter( $same_as, 'is_string' ) ) ) );
            if ( ! empty( $profiles ) ) {
                $schema['sameAs'] = $profiles;
            }
        }

        return $schema;
    }

    /**
     * Business types the Local SEO settings screen offers.
     *
     * @since 1.0.0
     *
     * @return array<int, string> schema.org type names.
     */
    private function business_types(): array {
        $schema  = Settings::get_schema();
        $options = $schema[ self::GROUP ]['fields']['business_type']['options'] ?? array();

        return array_column( (array) $options, 'value' );
    }

    /**
     * Read a Local SEO setting as trimmed text.
     *
     * @since 1.0.0
     *
     * @param string $key Field key in the Local SEO settings group.
     *
     * @return string The value, or an empty string when it is missing or not a scalar.
     */
    private function text( string $key ): string {
        $value = Settings::get( self::GROUP, $key, '' );

        return is_scalar( $value ) ? trim( (string) $value ) : '';
    }
}
