<?php
/**
 * Tests for ClassicEditorTrigger.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\ClassicEditorTrigger;
use WP_Post;

/**
 * The classic editor Edit SEO button shows only to users who may open the drawer.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\ClassicEditorTrigger
 */
class ClassicEditorTriggerTest extends TestCase {

    /**
     * Set up Brain Monkey.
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
     * Render the trigger for post 7 as a user who may edit it.
     *
     * @since 1.0.0
     *
     * @param bool $optimizer Whether the user has the Content Optimizer capability.
     *
     * @return string The output.
     */
    private function render( bool $optimizer ): string {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = null ) use ( $optimizer ): bool {
                if ( 'statute_seo_optimizer' === $cap ) {
                    return $optimizer;
                }

                return 'edit_post' === $cap && 7 === $id;
            }
        );

        $post     = new WP_Post();
        $post->ID = 7;

        ob_start();
        ( new ClassicEditorTrigger() )->render( $post );

        return (string) ob_get_clean();
    }

    /**
     * An optimizer gets the button.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_renders_the_button_for_an_optimizer(): void {
        $this->assertStringContainsString( 'class="statute-seo-trigger button" data-id="7"', $this->render( true ) );
    }

    /**
     * Without the Content Optimizer capability or manage_options, no button.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_renders_nothing_without_the_optimizer_capability(): void {
        $this->assertSame( '', $this->render( false ) );
    }
}
