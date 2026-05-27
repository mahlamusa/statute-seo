<?php
/**
 * Tests for ModulesController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ModulesController;

/**
 * ModulesController test suite.
 *
 * @covers \StatuteSeo\REST\ModulesController
 */
class ModulesControllerTest extends TestCase {

    /**
     * Set up Brain\Monkey + the WP-function stubs ModuleRegistry needs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        // ModuleRegistry::get_all() reads enabled slugs via get_option.
        Functions\when( 'get_option' )->justReturn( array() );
    }

    /**
     * Tear down Brain\Monkey + Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * The Modules grid list excludes content-ai (it lives on Connections) but
     * still includes other modules.
     *
     * @return void
     */
    public function test_get_modules_excludes_content_ai(): void {
        $controller = new ModulesController();
        $request    = Mockery::mock( 'WP_REST_Request' );

        $response = $controller->get_modules( $request );
        $slugs    = array_column( $response->get_data(), 'slug' );

        $this->assertNotContains( 'content-ai', $slugs );
        $this->assertContains( '404-monitor', $slugs );
    }
}
