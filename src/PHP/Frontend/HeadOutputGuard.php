<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Utils\Logger;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Renders front-end head output into a string so a failure cannot cut the page short.
 *
 * Head output is printed after the response headers are sent, so an error
 * thrown halfway through used to end the response right there with a 200
 * status and no message. The guard buffers the output, and when the renderer
 * throws it drops the half-built markup, logs the error once an hour and lets
 * the rest of the page render.
 *
 * Errors that PHP cannot hand to a catch block (a parse error in a file that is
 * being replaced during a non-atomic deploy, running out of memory) still end
 * the request; deploys must swap the plugin files atomically.
 *
 * @since 1.0.0
 */
class HeadOutputGuard {

    /**
     * Log entry action for head output failures.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const LOG_ACTION = 'head_output';

    /**
     * Run a renderer and return what it printed, or nothing when it throws.
     *
     * @since 1.0.0
     *
     * @param callable $render Callback that prints head markup.
     * @param string   $source Short name of the output, for the log entry.
     *
     * @return string The complete markup, or an empty string when the renderer failed.
     */
    public static function capture( callable $render, string $source ): string {
        $level = ob_get_level();
        ob_start();

        try {
            $render();
        } catch ( Throwable $e ) {
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
            self::report( $source, $e );

            return '';
        }

        return (string) ob_get_clean();
    }

    /**
     * Log a head output failure, once an hour for the same error.
     *
     * Front-end requests can fail on every page view, so repeats of the same
     * error are not written to the log until the hour has passed.
     *
     * @since 1.0.0
     *
     * @param string    $source Short name of the output that failed.
     * @param Throwable $error  The error the renderer threw.
     *
     * @return void
     */
    private static function report( string $source, Throwable $error ): void {
        $key = 'statute_seo_head_error_' . md5( $source . $error->getMessage() . $error->getFile() . $error->getLine() );

        if ( get_transient( $key ) ) {
            return;
        }

        set_transient( $key, 1, HOUR_IN_SECONDS );

        Logger::log(
            self::LOG_ACTION,
            'error',
            array(
                'source'  => $source,
                'message' => $error->getMessage(),
                'file'    => $error->getFile(),
                'line'    => $error->getLine(),
            )
        );
    }
}
