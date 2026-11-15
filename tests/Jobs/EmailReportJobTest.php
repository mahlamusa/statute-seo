<?php
/**
 * Tests for the recurring email-report job.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Jobs\EmailReportJob;
use StatuteSeo\Settings;
use WP_Query;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
    define( 'WEEK_IN_SECONDS', 604800 );
}

/**
 * Covers the control-flow paths of EmailReportJob — interval derivation
 * from settings, and early-return safety nets for disabled / empty cases.
 *
 * @since 1.0.0
 */
class EmailReportJobTest extends TestCase {

    /**
     * Brain Monkey set up + minimal stubs used across cases.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_email' )->returnArg();
        Functions\when( 'is_email' )->alias(
            static function ( $email ) {
                return is_string( $email ) && false !== strpos( $email, '@' );
            }
        );
        Functions\when( 'sanitize_text_field' )->returnArg();
    }

    /**
     * Brain Monkey tear down.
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
     * Weekly settings → WEEK_IN_SECONDS interval.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_interval_seconds_returns_week_for_weekly(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $key, $fallback = false ) {
                return 'statute_seo_settings' === $key
                    ? array( 'email_reports' => array( 'frequency' => 'weekly' ) )
                    : $fallback;
            }
        );

        $job = new EmailReportJob();
        $this->assertSame( WEEK_IN_SECONDS, $job->get_interval_seconds() );
    }

    /**
     * Monthly settings → 30 * DAY_IN_SECONDS interval.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_interval_seconds_returns_thirty_days_for_monthly(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $key, $fallback = false ) {
                return 'statute_seo_settings' === $key
                    ? array( 'email_reports' => array( 'frequency' => 'monthly' ) )
                    : $fallback;
            }
        );

        $job = new EmailReportJob();
        $this->assertSame( 30 * DAY_IN_SECONDS, $job->get_interval_seconds() );
    }

    /**
     * When the feature is disabled, handle() must never call wp_mail().
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_handle_does_nothing_when_disabled(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $key, $fallback = false ) {
                return 'statute_seo_settings' === $key
                    ? array( 'email_reports' => array( 'enabled' => false ) )
                    : $fallback;
            }
        );
        Functions\expect( 'wp_mail' )->never();
        Functions\expect( 'update_option' )->never();

        ( new EmailReportJob() )->handle();

        // Reaching here without exceptions counts as success.
        $this->assertTrue( true );
    }

    /**
     * Enabled but with no recipients → no wp_mail call.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_handle_does_nothing_when_recipients_empty(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $key, $fallback = false ) {
                return 'statute_seo_settings' === $key
                    ? array(
                        'email_reports' => array(
                            'enabled'    => true,
                            'recipients' => array(),
                        ),
                    )
                    : $fallback;
            }
        );
        Functions\expect( 'wp_mail' )->never();
        Functions\expect( 'update_option' )->never();

        ( new EmailReportJob() )->handle();

        $this->assertTrue( true );
    }

    /**
     * Send_now() rejects an obviously invalid email without calling wp_mail.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_send_now_returns_false_for_invalid_email(): void {
        Functions\expect( 'wp_mail' )->never();

        $this->assertFalse( ( new EmailReportJob() )->send_now( 'not-an-email' ) );
        $this->assertFalse( ( new EmailReportJob() )->send_now( '' ) );
    }

    /**
     * The top pages come from every tracked post type that is registered, landing pages included.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_top_pages_cover_the_tracked_post_types(): void {
        WP_Query::$last_args = array();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return Settings::OPTION_KEY === $name
                    ? array( 'optimization' => array( 'post_types' => array( 'post', 'page', 'e-landing-page', 'book' ) ) )
                    : $fallback;
            }
        );
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page', 'e-landing-page' ), true );
            }
        );

        $method = new ReflectionMethod( EmailReportJob::class, 'get_top_pages' );
        $method->setAccessible( true );

        $this->assertSame( array(), $method->invoke( new EmailReportJob(), 5 ) );
        $this->assertSame( array( 'post', 'page', 'e-landing-page' ), WP_Query::$last_args['post_type'] );
    }
}
