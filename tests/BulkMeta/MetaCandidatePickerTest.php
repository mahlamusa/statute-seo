<?php
/**
 * Tests for MetaCandidatePicker.
 *
 * @package StatuteSeo\Tests\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\BulkMeta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\BulkMeta\BulkMetaFields;
use StatuteSeo\BulkMeta\MetaCandidatePicker;

/**
 * Covers which AI suggestions pass the title and description audit checks.
 *
 * @covers \StatuteSeo\BulkMeta\MetaCandidatePicker
 * @covers \StatuteSeo\BulkMeta\BulkMetaFields
 */
class MetaCandidatePickerTest extends TestCase {

    /**
     * Set up Brain Monkey and the sanitizers.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        Functions\when( 'sanitize_textarea_field' )->alias( 'trim' );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Only titles of 50 to 60 characters pass.
     *
     * @return void
     */
    public function test_keeps_titles_in_the_ideal_length_range(): void {
        $ok_50 = str_pad( 'Title', 50, 'x' );
        $ok_60 = str_pad( 'Other', 60, 'y' );

        $this->assertSame(
            array( $ok_50, $ok_60 ),
            ( new MetaCandidatePicker() )->passing(
                BulkMetaFields::TITLE,
                array( 'Too short', $ok_50, str_pad( 'Long', 75, 'z' ), $ok_60, 42 ),
                ''
            )
        );
    }

    /**
     * Only descriptions of 120 to 160 characters pass.
     *
     * @return void
     */
    public function test_keeps_descriptions_in_the_ideal_length_range(): void {
        $ok = str_pad( 'Description', 140, 'd' );

        $this->assertSame(
            array( $ok ),
            ( new MetaCandidatePicker() )->passing(
                BulkMetaFields::DESCRIPTION,
                array( str_pad( 'Short', 100, 's' ), $ok, $ok ),
                ''
            )
        );
    }

    /**
     * With a focus keyword, a suggestion must contain it, in any case.
     *
     * @return void
     */
    public function test_requires_the_focus_keyword(): void {
        $with    = str_pad( 'Best Garden Tools for spring planting', 55, '.' );
        $without = str_pad( 'Spring planting made easy for everyone', 55, '.' );

        $this->assertSame(
            array( $with ),
            ( new MetaCandidatePicker() )->passing( BulkMetaFields::TITLE, array( $without, $with ), 'garden tools' )
        );
    }

    /**
     * A malformed result yields no suggestion.
     *
     * @return void
     */
    public function test_ignores_a_non_list_result(): void {
        $this->assertSame( array(), ( new MetaCandidatePicker() )->passing( BulkMetaFields::TITLE, 'not a list', '' ) );
    }
}
