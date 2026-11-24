<?php
/**
 * Tests for the Content AI suggested privacy policy text.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use StatuteSeo\Writing\PrivacyPolicyContent;

/**
 * Covers the text added to Settings > Privacy > Policy Guide.
 *
 * @covers \StatuteSeo\Writing\PrivacyPolicyContent
 */
class PrivacyPolicyContentTest extends WritingTestCase {

    /**
     * Set up the escaping stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();
    }

    /**
     * The text is added under the plugin name.
     *
     * @return void
     */
    public function test_text_is_added_under_the_plugin_name(): void {
        $added = array();
        Functions\when( 'wp_add_privacy_policy_content' )->alias(
            function ( $plugin_name, $policy_text ) use ( &$added ) {
                $added[] = array( $plugin_name, $policy_text );
            }
        );
        $content = new PrivacyPolicyContent();

        $content->register();

        $this->assertSame( array( array( 'Statute SEO', $content->content() ) ), $added );
    }

    /**
     * The text covers what is sent, background runs, AI images and their redaction, social images, the providers, research without reading pages, local storage and the user hash.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_text_covers_every_topic(): void {
        $html = ( new PrivacyPolicyContent() )->content();

        foreach ( array( 'Statute Cloud', 'Google Gemini', 'Anthropic Claude', 'Google image model', 'Standard quality', 'Premium quality', 'Use my words exactly', 'image description', 'social image', 'not been requested for 30 days', 'email address, phone number or card number', 'at most about 7 hours', 'DataForSEO', 'No ranking page is visited or read', 'voice profiles', 'stored on this site', 'hash of the user ID', 'Suggested text:' ) as $needle ) {
            $this->assertStringContainsString( $needle, $html );
        }
        $this->assertStringNotContainsString( 'StatuteBot', $html );
        $this->assertStringStartsWith( '<p class="privacy-policy-tutorial">', $html );
        $this->assertSame( 1, substr_count( $html, 'Suggested text:' ) );
    }
}
