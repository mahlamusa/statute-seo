<?php
/**
 * JobException — marker exception thrown by background jobs to signal failure.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Exception thrown by job handlers to signal failure.
 *
 * Action Scheduler catches any Throwable from a hook handler and marks the
 * action failed. The {@see RetryHandler} matches on this exception type
 * (and all uncaught Throwables) when deciding whether to re-enqueue with
 * backoff.
 *
 * @since 1.0.0
 */
class JobException extends RuntimeException {

}
