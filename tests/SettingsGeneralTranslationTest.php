<?php
/**
 * Tests that the General settings labels and help texts are translatable.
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
 * The General group labels and help texts were plain strings, so they showed
 * in English on translated sites. Every one must pass through the translation
 * functions with the statute-seo text domain.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Settings
 */
class SettingsGeneralTranslationTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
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
     * Every General field label and help text is translated.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_general_labels_and_help_are_translated(): void {
        Functions\when( '__' )->alias(
            static function ( $text, $domain ) {
                return 'statute-seo' === $domain ? '[t]' . $text : $text;
            }
        );

        $fields = Settings::get_schema()['general']['fields'];

        $this->assertNotEmpty( $fields );
        foreach ( $fields as $key => $field ) {
            $this->assertStringStartsWith( '[t]', $field['label'], $key . ' label' );
            $this->assertStringStartsWith( '[t]', $field['help'], $key . ' help' );
        }
    }
}
