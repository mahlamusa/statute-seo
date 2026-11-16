<?php
/**
 * EmailReportRetryJob — single-shot retry for one failed report recipient.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Utils\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * One-shot Action Scheduler job that retries a single recipient delivery.
 *
 * Scheduled by EmailReportJob when wp_mail() reports a failure. Performs a
 * single retry via EmailReportJob::send_now() — no further retries on
 * subsequent failure, since the only realistic cause is a mis-configured
 * MTA and continuing to retry would just amplify the failure.
 *
 * @since 1.0.0
 */
class EmailReportRetryJob extends AbstractJob {

    /**
     * Recipient address to retry.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $email;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string $email Recipient address to retry. Empty when constructed
     *                      for registration only (handle() reads the address
     *                      from the dispatched action arguments).
     */
    public function __construct( string $email = '' ) {
        $this->email = $email;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_email_report_retry';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return JobDispatcher::GROUP_EMAIL_REPORTS;
    }

    /**
     * Forwarded as the action's args at schedule time.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public function get_args(): array {
        return array( $this->email );
    }

    /**
     * Retry delivery to the address from $args[0]. No further retries on failure.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args [0] is the recipient address.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $email = isset( $args[0] ) ? (string) $args[0] : '';
        if ( '' === $email ) {
            return;
        }

        $job = new EmailReportJob();
        $ok  = $job->send_now( $email );
        Logger::log(
            'email_report_retry',
            $ok ? 'success' : 'error',
            array( 'recipient' => $email )
        );
    }
}
