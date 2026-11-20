<?php
/**
 * Tests for the option lists of settings select fields.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Settings;

/**
 * Select fields must save the keys their consumers read.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Settings
 */
class SettingsSelectOptionsTest extends TestCase {

    /**
     * Set up Brain Monkey and the translation stub.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain Monkey.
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
     * Every select field lists its options as value and label pairs.
     *
     * The settings screen saves opt.value, so a plain key to label map would
     * save the label, for example Monthly instead of monthly.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_select_options_are_value_label_pairs(): void {
        foreach ( Settings::get_schema() as $group_id => $group ) {
            foreach ( $group['fields'] as $key => $field ) {
                if ( 'select' !== ( $field['type'] ?? '' ) || empty( $field['options'] ) ) {
                    continue;
                }
                $this->assertSame( array_values( $field['options'] ), $field['options'], "$group_id.$key" );
                foreach ( $field['options'] as $option ) {
                    $this->assertIsArray( $option, "$group_id.$key" );
                    $this->assertArrayHasKey( 'value', $option, "$group_id.$key" );
                    $this->assertArrayHasKey( 'label', $option, "$group_id.$key" );
                }
            }
        }
    }

    /**
     * Email report schedule options save the keys the scheduler reads.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_email_report_schedule_option_values(): void {
        $fields = Settings::get_schema()['email_reports']['fields'];

        $this->assertSame( array( 'weekly', 'monthly' ), array_column( $fields['frequency']['options'], 'value' ) );
        $this->assertSame( array( '1', '2', '3', '4', '5', '6', '7' ), array_column( $fields['send_day_of_week']['options'], 'value' ) );
    }

    /**
     * Local SEO business types are valid schema.org type names and price ranges are distinct.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_local_seo_business_types_and_price_ranges(): void {
        $fields = Settings::get_schema()['local_seo']['fields'];

        $types = array_column( $fields['business_type']['options'], 'value' );
        $this->assertSame(
            array(
                'LocalBusiness',
                'Store',
                'Restaurant',
                'AutoRepair',
                'Dentist',
                'Physician',
                'Electrician',
                'HairSalon',
                'Hotel',
                'Plumber',
                'RealEstateAgent',
                'Bakery',
                'CafeOrCoffeeShop',
                'ExerciseGym',
                'LegalService',
                'AccountingService',
                'AutomotiveBusiness',
                'HealthAndBeautyBusiness',
                'HomeAndConstructionBusiness',
                'ProfessionalService',
                'ShoppingCenter',
            ),
            $types
        );

        $this->assertSame(
            array(
                array(
                    'value' => '$',
                    'label' => '$',
                ),
                array(
                    'value' => '$$',
                    'label' => '$$',
                ),
                array(
                    'value' => '$$$',
                    'label' => '$$$',
                ),
                array(
                    'value' => '$$$$',
                    'label' => '$$$$',
                ),
            ),
            $fields['price_range']['options']
        );
    }

    /**
     * The Licensio KB section has its toggles on and defaults articles to TechArticle.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_licensio_kb_defaults(): void {
        $fields = Settings::get_schema()['licensio_kb']['fields'];

        $this->assertTrue( $fields['enable_og_article']['default'] );
        $this->assertTrue( $fields['enable_schema']['default'] );
        $this->assertTrue( $fields['noindex_search']['default'] );
        $this->assertSame( 'TechArticle', $fields['default_article_type']['default'] );
        $this->assertSame(
            array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ),
            array_column( $fields['default_article_type']['options'], 'value' )
        );
        $this->assertSame(
            $fields['default_article_type']['options'],
            Settings::get_schema()['rich_snippet']['fields']['default_article_type']['options'],
            'Both sections offer the same Article family.'
        );
    }

    /**
     * The Licensio KB section sits under integrations and follows its module.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_licensio_kb_section_is_gated_by_its_module(): void {
        $metadata = Settings::get_nav_metadata()['licensio_kb'];

        $this->assertSame( 'integrations', $metadata['nav_group'] );
        $this->assertSame( 'licensio-kb', $metadata['gated_by_module'] );
    }
}
