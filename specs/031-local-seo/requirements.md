# 031 - Local SEO Module

**Priority:** P2 (Medium)
**Depends on:** 003-frontend-meta-output
**Blocks:** None

---

## Problem Statement

The Local SEO module is registered but not implemented. Local businesses need specific schema markup and settings for NAP (Name, Address, Phone) consistency and Google Maps integration.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('local-seo')` before adding Local SEO features
- When disabled, no local business schema or settings appear
- When enabled, add local business settings and schema output

### R2: Business Information Settings

- Add settings group: `local_seo`
- Required fields:
  - `business_type` (select: Organization, LocalBusiness subtype)
  - `business_name` (text)
  - `legal_name` (text, optional)
  - `description` (textarea)
  - `logo_id` (media picker)
  - `image_ids` (repeater: additional images)
- Business type options (from Schema.org LocalBusiness subtypes):
  - Store
  - Restaurant
  - AutoRepair
  - Dentist
  - Doctor
  - Electrician
  - HairSalon
  - Hotel
  - Plumber
  - RealEstateAgent
  - etc.

### R3: Address Settings

- `street_address` (text, required)
- `address_locality` (text: city)
- `address_region` (text: state/province)
- `postal_code` (text)
- `address_country` (select: ISO 3166-1 alpha-2)
- `address_country_name` (text: full country name)

### R4: Contact Settings

- `telephone` (text: phone number)
- `fax_number` (text)
- `email` (email)
- `website` (URL)

### R5: Geo Coordinates

- `geo_latitude` (float)
- `geo_longitude` (float)
- Add "Get from address" button to auto-populate via geocoding API
- Support: Google Maps Geocoding API (requires API key)

### R6: Opening Hours

- `opening_hours` (repeater: days + times)
- Format per day: `{day: "Mo", opens: "09:00", closes: "17:00"}`
- Days: Mo, Tu, We, Th, Fr, Sa, Su
- Support multiple time ranges per day
- Add special hours for holidays

### R7: Price Range

- `price_range` (select: $, $$, $$$, $$$$)
- For restaurants and retail

### R8: Social Profiles

- `same_as` (repeater: social profile URLs)
- Supported platforms: Facebook, Twitter, Instagram, LinkedIn, YouTube, etc.
- Output in schema as `sameAs` array

### R9: LocalBusiness Schema Output

- Output `LocalBusiness` (or subtype) schema on all pages:
  ```json
  {
    "@context": "https://schema.org",
    "@type": "LocalBusiness",
    "@id": "{site_url}/#organization",
    "name": "Business Name",
    "description": "...",
    "url": "{site_url}",
    "logo": {...},
    "image": [...],
    "address": {
      "@type": "PostalAddress",
      "streetAddress": "...",
      "addressLocality": "...",
      "addressRegion": "...",
      "postalCode": "...",
      "addressCountry": "US"
    },
    "geo": {
      "@type": "GeoCoordinates",
      "latitude": "...",
      "longitude": "..."
    },
    "telephone": "...",
    "email": "...",
    "openingHoursSpecification": [...],
    "priceRange": "$$",
    "sameAs": [...]
  }
  ```
- Include in existing `SchemaOutput::get_publisher_schema()`

### R10: Multiple Locations (Pro Feature - Optional)

- Create `local_seo_location` custom post type
- Each location has its own address, hours, geo
- Output schema for each location on location-specific pages
- Link locations from main organization schema

### R11: KML Sitemap

- Generate KML file for Google Maps at `/locations.kml`
- Include all locations with coordinates
- Add to sitemap index (if sitemap module enabled)

### R12: Maps Widget (Optional)

- Shortcode: `[seo_maestro_map]` to display map with location(s)
- Use Google Maps embed or OpenStreetMap
- Show marker at business location

---

## Settings Schema

```php
'local_seo' => [
    'label' => 'Local SEO',
    'fields' => [
        'business_type' => [
            'label' => 'Business type',
            'type' => 'select',
            'default' => 'LocalBusiness',
            'options' => [...], // Schema.org LocalBusiness subtypes
        ],
        'business_name' => [
            'label' => 'Business name',
            'type' => 'string',
            'default' => '',
        ],
        'street_address' => [
            'label' => 'Street address',
            'type' => 'string',
            'default' => '',
        ],
        'address_locality' => [
            'label' => 'City',
            'type' => 'string',
            'default' => '',
        ],
        'address_region' => [
            'label' => 'State/Province',
            'type' => 'string',
            'default' => '',
        ],
        'postal_code' => [
            'label' => 'Postal code',
            'type' => 'string',
            'default' => '',
        ],
        'address_country' => [
            'label' => 'Country',
            'type' => 'select',
            'default' => 'US',
            'options' => [...], // ISO country codes
        ],
        'telephone' => [
            'label' => 'Phone number',
            'type' => 'string',
            'default' => '',
        ],
        'email' => [
            'label' => 'Email',
            'type' => 'email',
            'default' => '',
        ],
        'geo_latitude' => [
            'label' => 'Latitude',
            'type' => 'number',
            'default' => '',
        ],
        'geo_longitude' => [
            'label' => 'Longitude',
            'type' => 'number',
            'default' => '',
        ],
        'opening_hours' => [
            'label' => 'Opening hours',
            'type' => 'array',
            'default' => [],
        ],
        'price_range' => [
            'label' => 'Price range',
            'type' => 'select',
            'default' => '',
            'options' => ['$', '$$', '$$$', '$$$$'],
        ],
        'same_as' => [
            'label' => 'Social profiles',
            'type' => 'array',
            'default' => [],
        ],
    ],
],
```

---

## Acceptance Criteria

1. When module is disabled, no LocalBusiness schema appears
2. All business information fields are saved and retrieved correctly
3. LocalBusiness schema is valid per Google requirements
4. Opening hours are formatted correctly in schema
5. Geo coordinates are included when provided
6. Social profiles appear in sameAs array
7. KML file is accessible at /locations.kml (if enabled)
8. Schema validates with Google Rich Results Test

---

## Implementation Notes

- Reference: Rank Math `includes/modules/local-seo/class-local-seo.php`
- Business types from: https://schema.org/LocalBusiness#subtypes
- Geocoding: Use Google Maps Geocoding API (free tier: 200 req/day)
- KML format: https://developers.google.com/kml/documentation/kmlreference
- Test schema with Google Rich Results Test
- Consider OpenStreetMap/Nominatim for free geocoding alternative
