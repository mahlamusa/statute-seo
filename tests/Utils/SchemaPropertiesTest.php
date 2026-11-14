<?php
/**
 * Tests for SchemaProperties.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\SchemaProperties;

/**
 * Covers removing empty properties from a schema entity.
 *
 * @covers \StatuteSeo\Utils\SchemaProperties
 */
class SchemaPropertiesTest extends TestCase {

    /**
     * Empty string properties are removed and other falsy values are kept.
     *
     * @return void
     */
    public function test_removes_empty_strings_only(): void {
        $entity = array(
            '@type'       => 'LocalBusiness',
            'name'        => 'Acme',
            'address'     => '',
            'telephone'   => '',
            'ratingCount' => 0,
            'priceRange'  => '0',
        );

        $this->assertSame(
            array(
                '@type'       => 'LocalBusiness',
                'name'        => 'Acme',
                'ratingCount' => 0,
                'priceRange'  => '0',
            ),
            SchemaProperties::without_empty( $entity )
        );
    }

    /**
     * Nested objects lose their empty properties and are removed when only @type is left.
     *
     * @return void
     */
    public function test_cleans_nested_objects_and_lists(): void {
        $entity = array(
            '@type'     => 'Recipe',
            'nutrition' => array( '@type' => 'NutritionInformation' ),
            'step'      => array(
                array(
                    '@type' => 'HowToStep',
                    'text'  => '',
                ),
                array(
                    '@type' => 'HowToStep',
                    'text'  => 'Stir.',
                    'name'  => '',
                ),
            ),
        );

        $this->assertSame(
            array(
                '@type' => 'Recipe',
                'step'  => array(
                    array(
                        '@type' => 'HowToStep',
                        'text'  => 'Stir.',
                    ),
                ),
            ),
            SchemaProperties::without_empty( $entity )
        );
    }
}
