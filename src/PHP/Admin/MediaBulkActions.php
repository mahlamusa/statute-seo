<?php
/**
 * Media Library bulk action for AI alt text.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\ImageAlt\ImageAltService;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Adds "Generate alt text with AI" to the Media Library list view bulk actions.
 *
 * The selected images are handed to {@see ImageAltService}; the outcome is
 * kept in a per-user transient and shown as an admin notice after core's
 * redirect. A missing connection, a credit shortfall or a plan gate is handed
 * to the Media Library app ({@see MediaAltTextScript}), which opens the
 * Connect or credits dialog. The grid
 * view of the Media Library has no bulk action hook, so it is not covered.
 *
 * @since 1.0.0
 */
class MediaBulkActions {

    /**
     * Bulk action value.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACTION = 'statute_seo_bulk_alt_text';

    /**
     * Request field set when the alt text should also be filled in the posts that show the image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const UPDATE_CONTENT_FIELD = 'statute_seo_alt_update_content';

    /**
     * Transient key prefix for the post-redirect notice, keyed per user.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NOTICE_PREFIX = 'statute_seo_alt_notice_';

    /**
     * Mapped cloud error codes the Media Library app answers with the Connect or credits dialog.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const DIALOG_ERROR_CODES = array(
        CloudErrorMapper::NOT_CONNECTED,
        CloudErrorMapper::INSUFFICIENT_CREDITS,
        CloudErrorMapper::PLAN_REQUIRED,
        CloudErrorMapper::SITE_LOCKED,
        CloudErrorMapper::SITE_MOVED,
        CloudErrorMapper::ORGANIZATION_LOCKED,
    );

    /**
     * Register the bulk action and the notice.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'bulk_actions-upload', array( $this, 'add_bulk_action' ) );
        add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );
        add_action( 'admin_notices', array( $this, 'show_notice' ) );
    }

    /**
     * Add the action to the bulk action dropdown.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $actions Existing bulk actions.
     *
     * @return array<string, string> Bulk actions.
     */
    public function add_bulk_action( array $actions ): array {
        if ( current_user_can( 'upload_files' ) ) {
            $actions[ self::ACTION ] = __( 'Generate alt text with AI', 'statute-seo' );
        }
        return $actions;
    }

    /**
     * Queue alt text jobs for the selected images.
     *
     * @since 1.0.0
     *
     * @param string $redirect_to    Redirect URL after processing.
     * @param string $action         The bulk action being processed.
     * @param int[]  $attachment_ids Selected attachment IDs.
     *
     * @return string Unmodified redirect URL.
     */
    public function handle_bulk_action( string $redirect_to, string $action, array $attachment_ids ): string {
        if ( self::ACTION !== $action ) {
            return $redirect_to;
        }

        $user_id = get_current_user_id();
        if ( ! current_user_can( 'upload_files' ) ) {
            $this->store_notice(
                $user_id,
                array(
                    'type'    => 'error',
                    'message' => __( 'You are not allowed to edit media.', 'statute-seo' ),
                )
            );
            return $redirect_to;
        }

        $result = ImageAltService::create()->queue( $attachment_ids, $user_id, $this->requested_update_content() );
        $error  = $result['error'];
        unset( $result['error'] );

        $notice = array(
            'type'   => 'result',
            'counts' => $result,
        );
        if ( $error instanceof WP_Error ) {
            $notice['error'] = $this->build_error( $error );
        }
        $this->store_notice( $user_id, $notice );

        return $redirect_to;
    }

    /**
     * Render the pending notice, if any.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function show_notice(): void {
        $user_id = get_current_user_id();
        $notice  = get_transient( self::NOTICE_PREFIX . $user_id );
        if ( ! is_array( $notice ) ) {
            return;
        }
        delete_transient( self::NOTICE_PREFIX . $user_id );

        if ( 'error' === ( $notice['type'] ?? '' ) ) {
            $this->render_notice( 'error', (string) ( $notice['message'] ?? '' ) );
            return;
        }

        $counts  = is_array( $notice['counts'] ?? null ) ? $notice['counts'] : array();
        $summary = self::summary( $counts );
        if ( '' !== $summary ) {
            $this->render_notice( (int) ( $counts['queued'] ?? 0 ) > 0 ? 'success' : 'warning', $summary );
        }

        $error = is_array( $notice['error'] ?? null ) ? $notice['error'] : null;
        if ( null !== $error ) {
            $this->show_error( $error );
        }
    }

    /**
     * Notice text for a run's outcome counts.
     *
     * @since 1.0.0
     *
     * @param array<string, int> $counts Counts from ImageAltService::queue(), without the error.
     *
     * @return string Translated summary; empty when nothing happened.
     */
    public static function summary( array $counts ): string {
        $parts  = array();
        $queued = (int) ( $counts['queued'] ?? 0 );
        if ( $queued > 0 ) {
            $parts[] = sprintf(
                /* translators: %d: number of images sent to Statute Cloud */
                _n( '%d image queued for AI alt text. Its alt text is saved as soon as it is ready.', '%d images queued for AI alt text. Their alt text is saved as each one is ready.', $queued, 'statute-seo' ),
                $queued
            );
        }

        $messages = array(
            /* translators: %d: number of images skipped */
            'has_alt'     => _n_noop( '%d image already had alt text and was skipped.', '%d images already had alt text and were skipped.', 'statute-seo' ),
            /* translators: %d: number of images skipped */
            'in_progress' => _n_noop( '%d image skipped: its AI alt text is already being written.', '%d images skipped: their AI alt text is already being written.', 'statute-seo' ),
            /* translators: %d: number of images skipped */
            'unsupported' => _n_noop( '%d file skipped: only JPEG, PNG and WebP images up to 4 MB are supported.', '%d files skipped: only JPEG, PNG and WebP images up to 4 MB are supported.', 'statute-seo' ),
            /* translators: %d: number of images not sent */
            'over_limit'  => _n_noop( '%d image not sent: one run handles up to 50 images.', '%d images not sent: one run handles up to 50 images.', 'statute-seo' ),
            /* translators: %d: number of images that failed */
            'failed'      => _n_noop( '%d image could not be sent to Statute Cloud.', '%d images could not be sent to Statute Cloud.', 'statute-seo' ),
            /* translators: %d: number of images not sent in time */
            'out_of_time' => _n_noop( '%d image not sent: the run ran out of time. Select it again to send it.', '%d images not sent: the run ran out of time. Select them again to send them.', 'statute-seo' ),
        );
        foreach ( $messages as $key => $noop ) {
            $count = (int) ( $counts[ $key ] ?? 0 );
            if ( $count > 0 ) {
                $parts[] = sprintf( translate_nooped_plural( $noop, $count, 'statute-seo' ), $count );
            }
        }

        return implode( ' ', $parts );
    }

    /**
     * Whether the user asked to fill the alt text in the posts that show the images.
     *
     * The confirm dialog adds the field to the list-table form before it
     * submits; core has already verified the bulk-media nonce for this request.
     *
     * @since 1.0.0
     *
     * @return bool True when the option was checked.
     */
    private function requested_update_content(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Bulk action request; core checks the bulk-media nonce before handle_bulk_actions runs.
        return isset( $_REQUEST[ self::UPDATE_CONTENT_FIELD ] ) && '1' === sanitize_text_field( wp_unslash( (string) $_REQUEST[ self::UPDATE_CONTENT_FIELD ] ) );
    }

    /**
     * Notice payload for the cloud error that stopped a run.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the alt text service.
     *
     * @return array<string, mixed> Mapped error for a dialog, or `{code: '', message}` for a plain notice.
     */
    private function build_error( WP_Error $error ): array {
        $mapped = CloudErrorMapper::map( $error );
        unset( $mapped['status'] );
        if ( in_array( $mapped['code'], self::DIALOG_ERROR_CODES, true ) ) {
            return $mapped;
        }

        $data    = $error->get_error_data();
        $missing = is_array( $data ) && 404 === (int) ( $data['status'] ?? 0 );

        return array(
            'code'    => '',
            'message' => $missing ? __( 'AI alt text is not available on Statute Cloud yet.', 'statute-seo' ) : $error->get_error_message(),
        );
    }

    /**
     * Hand a connection, credit or plan error to the Media Library app, or show any other error as a notice.
     *
     * The app script prints in the footer, after the admin notices, so the
     * error is added in front of it. Plan names come from the cloud, so angle
     * brackets and ampersands are hex-escaped to keep the JSON inert inside
     * the script tag.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $error Notice error payload.
     *
     * @return void
     */
    private function show_error( array $error ): void {
        $dialog = in_array( $error['code'] ?? '', self::DIALOG_ERROR_CODES, true );
        if ( $dialog && wp_script_is( MediaAltTextScript::HANDLE, 'enqueued' ) && ! wp_script_is( MediaAltTextScript::HANDLE, 'done' ) ) {
            wp_add_inline_script(
                MediaAltTextScript::HANDLE,
                'window.statuteSeoConfig.bulkAltTextError = ' . wp_json_encode( $error, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
                'before'
            );
            return;
        }
        $this->render_notice( 'error', (string) ( $error['message'] ?? '' ) );
    }

    /**
     * Keep a notice for the user's next page load.
     *
     * @since 1.0.0
     *
     * @param int                  $user_id User ID.
     * @param array<string, mixed> $notice  Notice payload.
     *
     * @return void
     */
    private function store_notice( int $user_id, array $notice ): void {
        set_transient( self::NOTICE_PREFIX . $user_id, $notice, 5 * MINUTE_IN_SECONDS );
    }

    /**
     * Render a dismissible admin notice.
     *
     * @since 1.0.0
     *
     * @param string $type    Notice type slug (success, warning, error).
     * @param string $message Already-translated message; escaped here.
     *
     * @return void
     */
    private function render_notice( string $type, string $message ): void {
        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            esc_attr( $type ),
            esc_html( $message )
        );
    }
}
