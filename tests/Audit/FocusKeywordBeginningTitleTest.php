<?php
/**
 * Tests for FocusKeywordBeginningTitle.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\Criteria\FocusKeywordBeginningTitle;
use stdClass;
use WP_Post;

/**
 * FocusKeywordBeginningTitle test suite.
 *
 * @covers \StatuteSeo\Audit\Criteria\FocusKeywordBeginningTitle
 */
class FocusKeywordBeginningTitleTest extends TestCase {

    /**
     * Set up Brain\Monkey and stub translation.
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
     * Build an audit context with just the title and focus keyword set.
     *
     * @since 1.0.0
     *
     * @param string $title SEO title.
     * @param string $focus Focus keyword.
     *
     * @return AuditContext The context.
     */
    private function context( string $title, string $focus ): AuditContext {
        $ctx = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();
        ( function () use ( $title, $focus ) {
            $this->seo_title   = $title;
            $this->focus       = $focus;
            $this->focus_lower = mb_strtolower( $focus );
        } )->call( $ctx );

        return $ctx;
    }

    /**
     * Evaluate the criterion and return its status.
     *
     * @since 1.0.0
     *
     * @param string $title SEO title.
     * @param string $focus Focus keyword.
     *
     * @return string Result status.
     */
    private function evaluate_status( string $title, string $focus ): string {
        $result = ( new FocusKeywordBeginningTitle() )->evaluate( new WP_Post( new stdClass() ), $this->context( $title, $focus ) );

        return $result->status;
    }

    /**
     * A long keyword at the start of the title passes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_long_keyword_at_title_start_passes(): void {
        $this->assertSame( 'pass', $this->evaluate_status( 'How to Choose a Family Lawyer in Johannesburg: Expert Guide', 'how to choose a family lawyer in johannesburg' ) );
    }

    /**
     * A keyword starting after the first 20 characters fails.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keyword_late_in_title_fails(): void {
        $this->assertSame( 'fail', $this->evaluate_status( 'Expert Guide and Practical Tips: Family Lawyer Costs', 'family lawyer' ) );
    }

    /**
     * A missing keyword fails.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_keyword_fails(): void {
        $this->assertSame( 'fail', $this->evaluate_status( 'Expert Guide', 'family lawyer' ) );
    }
}
