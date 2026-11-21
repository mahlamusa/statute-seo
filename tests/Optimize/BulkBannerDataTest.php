<?php
/**
 * Tests for BulkBannerData.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\BulkBannerData;

/**
 * The bulk progress banner data both screens are localised with.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Optimize\BulkBannerData
 */
class BulkBannerDataTest extends TestCase {

    /**
     * Set up Brain Monkey with the REST, user and query stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\when( 'sanitize_key' )->returnArg();

        Functions\when( 'rest_url' )->alias(
            static function ( $path ) {
                return 'https://example.test/wp-json/' . $path;
            }
        );
        Functions\when( 'wp_create_nonce' )->justReturn( 'nonce-1' );
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'post_type_exists' )->justReturn( true );
        Functions\when( 'get_post_type_object' )->justReturn(
            (object) array(
                'cap' => (object) array(
                    'edit_posts'        => 'edit_posts',
                    'edit_others_posts' => 'edit_others_posts',
                ),
            )
        );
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
     * A user who may open the review list is told when suggestions wait on a post they may edit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_review_waiting_for_a_user_who_may_review(): void {
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'get_posts' )->justReturn( array( 12 ) );

        $this->assertSame(
            array(
                'restUrl'       => 'https://example.test/wp-json/statute-seo/v1/',
                'nonce'         => 'nonce-1',
                'bulkActive'    => false,
                'reviewWaiting' => true,
            ),
            BulkBannerData::for_current_user()
        );
    }

    /**
     * Without the Content Optimizer capability or manage_options the review list is closed, so no suggestion is looked up.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_lookup_for_a_user_who_may_not_review(): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) {
                return 'edit_posts' === $cap || 'edit_post' === $cap;
            }
        );
        Functions\expect( 'get_posts' )->never();

        $this->assertFalse( BulkBannerData::for_current_user()['reviewWaiting'] );
    }
}
