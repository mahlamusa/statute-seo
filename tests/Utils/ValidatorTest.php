<?php
namespace StatuteSeo\Tests\Utils;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Utils\Validator;

/**
 * @covers \StatuteSeo\Utils\Validator
 */
class ValidatorTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_title_returns_true_for_valid_length(): void {
        $this->assertTrue( Validator::title( 'A Good Title' ) );
    }

    public function test_title_returns_true_for_exactly_60_chars(): void {
        $this->assertTrue( Validator::title( str_repeat( 'a', 60 ) ) );
    }

    public function test_title_returns_false_for_over_60_chars(): void {
        $this->assertFalse( Validator::title( str_repeat( 'a', 61 ) ) );
    }

    public function test_title_returns_true_for_empty_string(): void {
        $this->assertTrue( Validator::title( '' ) );
    }

    public function test_meta_description_returns_true_for_valid_length(): void {
        $this->assertTrue( Validator::meta_description( 'A valid description under 160 chars.' ) );
    }

    public function test_meta_description_returns_true_for_exactly_160_chars(): void {
        $this->assertTrue( Validator::meta_description( str_repeat( 'b', 160 ) ) );
    }

    public function test_meta_description_returns_false_for_over_160_chars(): void {
        $this->assertFalse( Validator::meta_description( str_repeat( 'b', 161 ) ) );
    }

    public function test_meta_description_returns_true_for_empty_string(): void {
        $this->assertTrue( Validator::meta_description( '' ) );
    }

    public function test_focus_keywords_returns_true_for_5_or_fewer(): void {
        $this->assertTrue( Validator::focus_keywords( array( 'a', 'b', 'c', 'd', 'e' ) ) );
    }

    public function test_focus_keywords_returns_false_for_over_5(): void {
        $this->assertFalse( Validator::focus_keywords( array( 'a', 'b', 'c', 'd', 'e', 'f' ) ) );
    }

    public function test_focus_keywords_returns_true_for_empty_array(): void {
        $this->assertTrue( Validator::focus_keywords( array() ) );
    }

    public function test_focus_keywords_returns_true_for_non_array(): void {
        // Non-array input always returns true per implementation.
        $this->assertTrue( Validator::focus_keywords( 'keyword1, keyword2' ) );
    }
}
