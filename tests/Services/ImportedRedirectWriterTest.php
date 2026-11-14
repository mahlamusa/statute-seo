<?php
/**
 * ImportedRedirectWriterTest — imported redirects are saved through the Redirections service.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\ImportedRedirectWriter;
use StatuteSeo\Services\RedirectionService;
use WP_Error;

/**
 * ImportedRedirectWriter test suite.
 *
 * @covers \StatuteSeo\Services\ImportedRedirectWriter
 */
class ImportedRedirectWriterTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $value ) {
                return $value instanceof WP_Error;
            }
        );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Sources become root-relative paths without a trailing slash, and a source that already has a redirect, with or without a trailing slash, is not counted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_normalises_sources_and_keeps_existing_redirects(): void {
        $service = Mockery::mock( RedirectionService::class )->makePartial();
        $service->shouldReceive( 'exists' )->with( '/kept/' )->andReturn( true );
        $service->shouldReceive( 'exists' )->andReturn( false );
        $service->shouldReceive( 'create' )->once()->with(
            array(
                'source_url'  => '/shop/old?ref=1',
                'target_url'  => '/shop/new',
                'header_code' => 301,
                'status'      => 'active',
            )
        )->andReturn( 3 );
        $service->shouldReceive( 'create' )->once()->with(
            array(
                'source_url'  => '/old-folder',
                'target_url'  => '/new-folder/',
                'header_code' => 301,
                'status'      => 'active',
            )
        )->andReturn( 4 );
        $service->shouldReceive( 'create' )->once()->with(
            array(
                'source_url'  => '/taken',
                'target_url'  => '/elsewhere',
                'header_code' => 302,
                'status'      => 'active',
            )
        )->andReturn( new WP_Error( 'duplicate_source', 'exists' ) );

        $result = ( new ImportedRedirectWriter( $service ) )->import(
            array(
                array(
                    'source' => 'https://example.com/shop/old?ref=1',
                    'target' => '/shop/new',
                    'code'   => 301,
                ),
                array(
                    'source' => 'taken',
                    'target' => '/elsewhere',
                    'code'   => 302,
                ),
                array(
                    'source' => '/old-folder/',
                    'target' => '/new-folder/',
                    'code'   => 301,
                ),
                array(
                    'source' => '/kept',
                    'target' => '/new-kept/',
                    'code'   => 301,
                ),
                array(
                    'source' => '',
                    'target' => '/nowhere',
                    'code'   => 301,
                ),
            )
        );

        $this->assertSame(
            array(
                'migrated' => 2,
                'total'    => 5,
            ),
            $result
        );
    }
}
