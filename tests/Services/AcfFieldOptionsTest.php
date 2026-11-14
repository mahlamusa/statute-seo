<?php
/**
 * Tests for AcfFieldOptions.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\AcfFieldOptions;

/**
 * The Fields to analyze setting lists ACF fields, not post types.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\AcfFieldOptions
 */
class AcfFieldOptionsTest extends TestCase {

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
     * Without ACF only the All fields choice is offered.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_only_all_fields_without_acf(): void {
        $this->assertSame(
            array(
                array(
                    'value' => 'all',
                    'label' => 'All fields',
                ),
            ),
            AcfFieldOptions::get()
        );
    }

    /**
     * Each top-level field of every field group is listed once by name.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_lists_field_group_fields_by_name(): void {
        eval( 'class ACF {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines the ACF class the options lookup checks for.
        Functions\when( 'acf_get_field_groups' )->justReturn(
            array(
                array( 'key' => 'group_a' ),
                array( 'key' => 'group_b' ),
            )
        );
        Functions\when( 'acf_get_fields' )->alias(
            function ( $group ) {
                if ( 'group_a' === $group['key'] ) {
                    return array(
                        array(
                            'name'  => 'tagline',
                            'label' => 'Tagline',
                        ),
                        array(
                            'name'  => 'specs',
                            'label' => '',
                        ),
                    );
                }
                return array(
                    array(
                        'name'  => 'tagline',
                        'label' => 'Tagline again',
                    ),
                );
            }
        );

        $this->assertSame(
            array(
                array(
                    'value' => 'all',
                    'label' => 'All fields',
                ),
                array(
                    'value' => 'tagline',
                    'label' => 'Tagline (tagline)',
                ),
                array(
                    'value' => 'specs',
                    'label' => 'specs (specs)',
                ),
            ),
            AcfFieldOptions::get()
        );
    }
}
