<?php
/**
 * Messages for social image render failures.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Says what went wrong with a social image and what to do, for each Statute Cloud error code.
 *
 * The same codes come back when Statute Cloud refuses a request (`400
 * unsafe_image_url`, `422 unsupported_script` or `empty_title`, `429
 * too_many_pending` or `render_limit_reached`) and when a queued render
 * fails (the webhook `error.code` or the job's `error_code`).
 *
 * @since 1.0.0
 */
final class OgImageErrors {

    /**
     * Codes of requests Statute Cloud refuses for good: sending the same request again fails the same way.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const PERMANENT = array( 'unsafe_image_url', 'invalid_image', 'background_too_large', 'unsupported_script', 'empty_title' );

    /**
     * Message for a Statute Cloud error code.
     *
     * @since 1.0.0
     *
     * @param string $code Statute Cloud error code.
     *
     * @return string Translated message, or an empty string for a code without its own message.
     */
    public static function message( string $code ): string {
        switch ( $code ) {
            case 'unsafe_image_url':
            case 'image_fetch_failed':
                return __( 'Statute Cloud could not fetch the background image or the logo. They must be publicly reachable from the internet, which a local or private site is not. Choose the plain background or try again later.', 'statute-seo' );
            case 'invalid_image':
                return __( 'Statute Cloud could not read the background image or the logo. Use a JPEG, PNG, WebP or GIF image.', 'statute-seo' );
            case 'background_too_large':
                return __( 'The background image is too large for a social image. Use an image of at most 2560 pixels and 10 MB.', 'statute-seo' );
            case 'unsupported_script':
                return __( 'Social images cannot show this title yet: right-to-left scripts such as Arabic and Hebrew, and Chinese, Japanese, Korean, Indic and Thai text are not supported. Use the featured image or an image of your own as the Facebook and Twitter image instead.', 'statute-seo' );
            case 'empty_title':
                return __( 'The title has only emoji or symbols, which a social image cannot show. Add words to the title and try again.', 'statute-seo' );
            case 'too_many_pending':
                return __( 'Statute Cloud is still making other social images for your sites. Try again in a minute.', 'statute-seo' );
            case 'render_limit_reached':
                return __( 'Your sites made the most social images allowed in a day. Try again tomorrow.', 'statute-seo' );
            case 'render_failed':
            case 'job_failed':
            case 'og_image_failed':
                return __( 'Statute Cloud could not make the social image. Try again in a moment.', 'statute-seo' );
            default:
                return '';
        }
    }

    /**
     * Give a cloud error the message of its code, or say the tool is not available.
     *
     * A cloud without the social image endpoint answers 404. ApiClient puts
     * the Statute Cloud code in the error data, also for a coded 5xx.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from ApiClient.
     *
     * @return WP_Error `not_available` for a missing endpoint, else the same error, with a clearer message when its code has one.
     */
    public static function explain( WP_Error $error ): WP_Error {
        $data = $error->get_error_data();
        $data = is_array( $data ) ? $data : array();
        if ( 'api_error' === $error->get_error_code() && 404 === (int) ( $data['status'] ?? 0 ) ) {
            return new WP_Error( 'not_available', __( 'Social image generation is not available on Statute Cloud yet.', 'statute-seo' ), array( 'status' => 501 ) );
        }

        $message = self::message( (string) ( $data['code'] ?? '' ) );

        return '' === $message ? $error : new WP_Error( $error->get_error_code(), $message, $data );
    }
}
