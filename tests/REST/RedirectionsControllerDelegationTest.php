<?php
/**
 * Unit tests for the redirections controller delegation seam.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeoPro\REST {

    use StatuteSeo\REST\RedirectionsController;

    // phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
    if ( ! class_exists( ProRedirectionsController::class ) ) {
        /**
         * Lightweight stand-in for the Pro plugin's controller so the
         * delegation branch can be exercised without the Pro plugin installed.
         */
        class ProRedirectionsController extends RedirectionsController {
        }
    }
    // phpcs:enable
}

namespace StatuteSeo\Tests\REST {

    use Brain\Monkey;
    use PHPUnit\Framework\TestCase;
    use StatuteSeo\Plugin;
    use StatuteSeo\REST\RedirectionsController;

    /**
     * Unit tests for Plugin::redirections_controller_class().
     *
     * The Pro stand-in above is defined at file load, so these tests exercise
     * the "Pro active" branch; the fallback branch is the trivial else path.
     *
     * @covers \StatuteSeo\Plugin
     *
     * @since 1.0.0
     */
    class RedirectionsControllerDelegationTest extends TestCase {

        /**
         * Set up Brain Monkey before each test.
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
         * Tear down Brain Monkey after each test.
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
         * The resolver returns a concrete controller class string.
         *
         * @since 1.0.0
         *
         * @return void
         */
        public function test_resolves_a_controller_class(): void {
            $method = new \ReflectionMethod( Plugin::class, 'redirections_controller_class' );
            $method->setAccessible( true );

            $resolved = $method->invoke( null );

            $this->assertIsString( $resolved );
            $this->assertTrue( class_exists( $resolved ) );
        }

        /**
         * When a StatuteSeoPro redirections controller exists it is delegated
         * to, and it must extend the free controller so every free route still
         * registers.
         *
         * @since 1.0.0
         *
         * @return void
         */
        public function test_delegates_to_pro_controller_when_present(): void {
            $method = new \ReflectionMethod( Plugin::class, 'redirections_controller_class' );
            $method->setAccessible( true );

            $resolved = $method->invoke( null );

            $this->assertSame( 'StatuteSeoPro\REST\ProRedirectionsController', $resolved );
            $this->assertTrue( is_subclass_of( $resolved, RedirectionsController::class ) );
        }
    }
}
