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
     * Only titles of 50 to 60 characters pass, both ends included.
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
                array( str_pad( 'Short', 49, 's' ), $ok_50, str_pad( 'Long', 61, 'z' ), $ok_60, 42 ),
                ''
            )
        );
    }

    /**
     * Only descriptions of 120 to 160 characters pass, both ends included, without duplicates.
     *
     * @return void
     */
    public function test_keeps_descriptions_in_the_ideal_length_range(): void {
        $ok_120 = str_pad( 'Description', 120, 'd' );
        $ok_160 = str_pad( 'Other', 160, 'o' );

        $this->assertSame(
            array( $ok_120, $ok_160 ),
            ( new MetaCandidatePicker() )->passing(
                BulkMetaFields::DESCRIPTION,
                array( str_pad( 'Short', 119, 's' ), $ok_120, $ok_120, str_pad( 'Long', 161, 'l' ), $ok_160 ),
                ''
            )
        );
    }

    /**
     * Only the first five suggestions are read, however many the result holds.
     *
     * @return void
     */
    public function test_reads_at_most_five_suggestions(): void {
        $candidates = array();
        for ( $i = 0; $i < 8; $i++ ) {
            $candidates[] = str_pad( "Title {$i}", 55, '.' );
        }

        $this->assertSame(
            array_slice( $candidates, 0, MetaCandidatePicker::MAX_CANDIDATES ),
            ( new MetaCandidatePicker() )->passing( BulkMetaFields::TITLE, $candidates, '' )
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
