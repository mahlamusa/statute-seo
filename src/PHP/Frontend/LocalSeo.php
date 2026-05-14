<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Services\ModuleRegistry;

/**
 * Local SEO integration: LocalBusiness schema for local businesses.
 */
class LocalSeo {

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
     * @return array
     */
    private function build_local_business_schema(): array {
        $s = 'local_seo';

        $business_name = Settings::get( $s, 'business_name', '' );
        if ( '' === $business_name ) {
            return array();
        }

        $type = Settings::get( $s, 'business_type', 'LocalBusiness' );

        $schema = array(
            '@type' => $type,
            '@id'   => home_url( '/' ) . '#localbusiness',
            'name'  => $business_name,
        );

        // Legal name.
        $legal_name = Settings::get( $s, 'legal_name', '' );
        if ( '' !== $legal_name ) {
            $schema['legalName'] = $legal_name;
        }

        // Description.
        $description = Settings::get( $s, 'description', '' );
        if ( '' !== $description ) {
            $schema['description'] = $description;
        }

        // URL.
        $website       = Settings::get( $s, 'website', '' );
        $schema['url'] = '' !== $website ? esc_url( $website ) : home_url( '/' );

        // Logo.
        $logo_id = intval( Settings::get( $s, 'logo_id', 0 ) );
        if ( $logo_id ) {
            $logo_url = wp_get_attachment_url( $logo_id );
            if ( $logo_url ) {
                $schema['logo'] = $logo_url;
            }
        }

        // Address.
        $street  = Settings::get( $s, 'street_address', '' );
        $city    = Settings::get( $s, 'address_locality', '' );
        $region  = Settings::get( $s, 'address_region', '' );
        $postal  = Settings::get( $s, 'postal_code', '' );
        $country = Settings::get( $s, 'address_country', 'US' );

        if ( '' !== $street || '' !== $city ) {
            $address = array( '@type' => 'PostalAddress' );
            if ( '' !== $street ) {
                $address['streetAddress'] = $street;
            }
            if ( '' !== $city ) {
                $address['addressLocality'] = $city;
            }
            if ( '' !== $region ) {
                $address['addressRegion'] = $region;
            }
            if ( '' !== $postal ) {
                $address['postalCode'] = $postal;
            }
            if ( '' !== $country ) {
                $address['addressCountry'] = $country;
            }
            $schema['address'] = $address;
        }

        // Geo coordinates.
        $lat = Settings::get( $s, 'geo_latitude', '' );
        $lng = Settings::get( $s, 'geo_longitude', '' );
        if ( '' !== $lat && '' !== $lng ) {
            $schema['geo'] = array(
                '@type'     => 'GeoCoordinates',
                'latitude'  => floatval( $lat ),
                'longitude' => floatval( $lng ),
            );
        }

        // Telephone.
        $telephone = Settings::get( $s, 'telephone', '' );
        if ( '' !== $telephone ) {
            $schema['telephone'] = $telephone;
        }

        // Email.
        $email = Settings::get( $s, 'email', '' );
        if ( '' !== $email ) {
            $schema['email'] = $email;
        }

        // Opening hours.
        $hours = Settings::get( $s, 'opening_hours', array() );
        if ( is_array( $hours ) && ! empty( $hours ) ) {
            $spec = $this->build_opening_hours( $hours );
            if ( ! empty( $spec ) ) {
                $schema['openingHoursSpecification'] = $spec;
            }
        }

        // Price range.
        $price_range = Settings::get( $s, 'price_range', '' );
        if ( '' !== $price_range ) {
            $schema['priceRange'] = $price_range;
        }

        // Social profiles (sameAs).
        $same_as = Settings::get( $s, 'same_as', array() );
        if ( is_array( $same_as ) && ! empty( $same_as ) ) {
            $schema['sameAs'] = array_filter( array_map( 'esc_url', $same_as ) );
        }

        return $schema;
    }

    /**
     * Build opening hours specification array.
     *
     * @param array $hours Opening hours data from settings.
     * @return array
     */
    private function build_opening_hours( array $hours ): array {
        $spec = array();
        $days = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );

        foreach ( $hours as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }

            $day    = isset( $entry['day'] ) ? $entry['day'] : '';
            $opens  = isset( $entry['opens'] ) ? $entry['opens'] : '';
            $closes = isset( $entry['closes'] ) ? $entry['closes'] : '';

            if ( '' === $day || '' === $opens || '' === $closes ) {
                continue;
            }

            // Validate day name.
            if ( ! in_array( $day, $days, true ) ) {
                continue;
            }

            // The 24-hour case is `opens=00:00` and `closes=23:59`.
            if ( '00:00' === $opens && '23:59' === $closes ) {
                $spec[] = array(
                    '@type'     => 'OpeningHoursSpecification',
                    'dayOfWeek' => $day,
                    'opens'     => '00:00',
                    'closes'    => '23:59',
                );
            } else {
                $spec[] = array(
                    '@type'     => 'OpeningHoursSpecification',
                    'dayOfWeek' => $day,
                    'opens'     => sanitize_text_field( $opens ),
                    'closes'    => sanitize_text_field( $closes ),
                );
            }
        }

        return $spec;
    }
}
