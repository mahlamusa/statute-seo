<?php
/**
 * Tests for PostSettingsController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\REST\PostSettingsController;

/**
 * Covers how the drawer's robots directives are cleaned before they are saved for a post.
 *
 * @covers \StatuteSeo\REST\PostSettingsController
 */
class PostSettingsControllerTest extends TestCase {

    /**
     * Set up Brain\Monkey and stub sanitizing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'sanitize_text_field' )->returnArg();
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
     * Run the controller's field sanitizer.
     *
     * @since 1.0.0
     *
     * @param string $key   Meta key.
     * @param mixed  $value Request value.
     *
     * @return mixed The sanitized value.
     */
    private function sanitize( string $key, $value ) {
        $method = new ReflectionMethod( PostSettingsController::class, 'sanitize_field' );
        $method->setAccessible( true );
        return $method->invoke( new PostSettingsController(), $key, $value );
    }

    /**
     * The robots list is saved as a clean list of directives.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_list_is_saved_as_clean_list(): void {
        $this->assertSame(
            array( 'noarchive', 'noindex' ),
            $this->sanitize( '_statute_seo_robots', array( 'noarchive', '', 4, 'noindex', 'noarchive' ) )
        );
    }

    /**
     * A robots value that is not a list is saved as an empty list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_robots_non_list_is_saved_as_empty_list(): void {
        $this->assertSame( array(), $this->sanitize( '_statute_seo_robots', 'noindex' ) );
    }
}
