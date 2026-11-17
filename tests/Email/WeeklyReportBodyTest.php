<?php
/**
 * Tests for the weekly report email body.
 *
 * @package StatuteSeo\Tests\Email
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Email;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Email\EmailRenderer;

/**
 * Renders the weekly report body with sample data and checks its content.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Email\EmailRenderer
 */
class WeeklyReportBodyTest extends TestCase {

    /**
     * Stub the translation and escaping functions the template calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();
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
     * Sample metric payload.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Report.
     */
    private function report(): array {
        return array(
            'audit_score'      => 62,
            'audit_score_diff' => 4,
            'issues_count'     => 7,
            'error_404_count'  => 13,
            'top_pages'        => array(
                array(
                    'title' => 'Family law guide',
                    'url'   => 'https://example.test/family-law/',
                    'score' => 91,
                ),
                array(
                    'title' => 'Contact the firm',
                    'url'   => 'https://example.test/contact/',
                    'score' => 38,
                ),
            ),
            'issues'           => array(
                array(
                    'label'    => 'Missing meta description',
                    'severity' => 'critical',
                    'count'    => 3,
                ),
                array(
                    'label'    => 'Image without alt text',
                    'severity' => 'unknown',
                    'count'    => 1,
                ),
            ),
        );
    }

    /**
     * Every section renders its sample data when all toggles are on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_renders_all_sections(): void {
        $report   = $this->report();
        $settings = array(
            'include_audit_score' => true,
            'include_404_count'   => true,
            'include_top_pages'   => true,
        );
        Actions\expectDone( 'statute_seo_email_report_before_body' )->once()->with( $report, $settings );
        Actions\expectDone( 'statute_seo_email_report_after_body' )->once()->with( $report, $settings );

        $html = EmailRenderer::get_report_body( $report, $settings, 'https://example.test/wp-admin/admin.php?page=statute-seo' );

        $this->assertStringContainsString( 'Authority Score', $html );
        $this->assertMatchesRegularExpression( '#color:\#d4af37;[^>]*>\s*62\s*</span>#', $html, 'Score in the 50 to 74 band uses gold.' );
        $this->assertStringContainsString( 'width:62%', $html );
        $this->assertStringContainsString( '▲ 4', $html );
        $this->assertMatchesRegularExpression( '#New issues.*?>\s*7\s*<#s', $html );
        $this->assertMatchesRegularExpression( '#404 errors.*?>\s*13\s*<#s', $html );
        $this->assertStringContainsString( 'Top performing pages', $html );
        $this->assertStringContainsString( 'href="https://example.test/family-law/"', $html );
        $this->assertStringContainsString( 'Family law guide', $html );
        $this->assertStringContainsString( 'Contact the firm', $html );
        $this->assertStringContainsString( 'Issues to address', $html );
        $this->assertStringContainsString( 'Missing meta description', $html );
        $this->assertStringContainsString( 'Critical', $html );
        $this->assertStringContainsString( '3 pages', $html );
        $this->assertStringContainsString( 'Info', $html, 'An unknown severity falls back to info.' );
        $this->assertStringNotContainsString( '1 page<', $html, 'A count of one is not printed.' );
        $this->assertSame( 2, substr_count( $html, 'href="https://example.test/wp-admin/admin.php?page=statute-seo"' ) );
    }

    /**
     * Sections whose toggle is off are left out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_out_disabled_sections(): void {
        $html = EmailRenderer::get_report_body( $this->report(), array(), 'https://example.test/wp-admin/' );

        $this->assertStringNotContainsString( 'Authority Score', $html );
        $this->assertStringNotContainsString( '404 errors', $html );
        $this->assertStringNotContainsString( 'Top performing pages', $html );
        $this->assertStringContainsString( 'New issues', $html );
        $this->assertStringContainsString( 'Issues to address', $html );
        $this->assertStringContainsString( 'View Full Dashboard', $html );
    }
}
