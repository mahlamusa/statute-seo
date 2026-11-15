<?php
/**
 * Statute Cloud writing ticket client.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\ApiUrl;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\PendingJobs;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Asks Statute Cloud for permission to write: a stream ticket, or a background job.
 *
 * This class and the JavaScript `streamClient.js` are the only places that
 * know the wire contract of the writing endpoints, so a change on Statute
 * Cloud is a change in one of the two. All calls go server to server with the
 * site token; the browser only ever sees the single-use ticket and the stream
 * URL, and streams the text straight from Statute Cloud (this plugin never
 * proxies the stream).
 *
 * Ticket request, `POST /v1/write/tickets` (JSON body, `Statute-API-Version: 1`):
 *
 * - `action`: what to do (`freeform` today; features add their own).
 * - `tier`: `standard` or `premium`.
 * - `language`: a language code, the post or site language unless the user picks one.
 * - `max_words`: most words the run may generate; the credits for this many are reserved.
 * - `voice`: the voice profile rendered as text, at most 4000 characters.
 * - `origins`: the site's `home_url` and `site_url` origins (scheme, host, port), deduplicated, one or two. The editor runs on the `site_url` origin, which differs from the `home_url` origin on some hosts. Statute Cloud accepts only origins that match the registered site or webhook address, and the stream CORS policy allows only these.
 * - `user_hash`: HMAC-SHA256 of the WordPress user ID keyed with the site's `auth` salt, 64 lowercase hex characters. The user ID itself never leaves the site; Statute Cloud stores a hash of this value with the site ID.
 * - `input`: the action fields (freeform: `prompt`, optional `context`).
 *
 * Ticket response (201): `ticket`, `stream_url` (absolute URL on the API
 * host), `expires_in` (seconds), `run_id`, `action`, `tier`, `model_family`,
 * `max_words` and `reserved_credits`. Errors: 422 `origin_not_allowed` or
 * validation, 426 `plan_upgrade_required`, 429 `credits_exhausted`,
 * `rate_limited` or `too_many_streams`, 503 `provider_unavailable`.
 *
 * Background job, `POST /v1/write/jobs`: the same body without `origins`,
 * plus `post_id`. Response (202): `job_id`, `status`,
 * `eta_seconds`, `cached`, `run_id`. The result arrives by the signed webhook
 * as `{ run_id, action, tier, model_family, text, words, credits, stopped }`.
 *
 * @since 1.0.0
 */
class TicketClient {

    /**
     * Pending job type of a background writing job.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const JOB_TYPE = 'write';

    /**
     * Statute Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api Statute Cloud API client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Ask for a stream ticket.
     *
     * Reserves the credits for the run on Statute Cloud, so the cached
     * balance is forgotten.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $run     Clean run from {@see WritingRunRequest::clean()}.
     * @param int                  $user_id User who writes.
     *
     * @return array{ticket: string, stream_url: string, expires_in: int, run_id: string, reserved_credits: int}|WP_Error The ticket, or the cloud error, or `invalid_ticket` when the answer has no usable ticket or stream URL.
     */
    public function create_ticket( array $run, int $user_id ): array|WP_Error {
        $response = $this->api->write(
            'tickets',
            $this->common( $run, $user_id ) + array( 'origins' => $this->origins() )
        );
        CloudContext::forget();
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $ticket     = isset( $response['ticket'] ) && is_string( $response['ticket'] ) ? $response['ticket'] : '';
        $stream_url = isset( $response['stream_url'] ) && is_string( $response['stream_url'] ) ? $response['stream_url'] : '';
        if ( '' === $ticket || ! $this->is_api_url( $stream_url ) ) {
            return new WP_Error( 'invalid_ticket', __( 'Statute Cloud returned an unexpected answer. Try again.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        return array(
            'ticket'           => $ticket,
            'stream_url'       => $stream_url,
            'expires_in'       => isset( $response['expires_in'] ) && is_numeric( $response['expires_in'] ) ? (int) $response['expires_in'] : 60,
            'run_id'           => isset( $response['run_id'] ) && is_string( $response['run_id'] ) ? $response['run_id'] : '',
            'reserved_credits' => isset( $response['reserved_credits'] ) && is_numeric( $response['reserved_credits'] ) ? max( 0, (int) $response['reserved_credits'] ) : 0,
        );
    }

    /**
     * Submit the run as a background job.
     *
     * The pending job keeps the user and the run, so the webhook can save the
     * result to that user's history whatever the payload says. The job is
     * also listed for the user, so erasing their personal data drops it. It
     * keeps the input the browser sent, not the one sent to Statute Cloud,
     * so the history holds what a streamed run would.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $run     Clean run from {@see WritingRunRequest::clean()}.
     * @param int                  $user_id User who writes.
     *
     * @return array{job_id: string, status: string, eta_seconds: int|null}|WP_Error The receipt, or the cloud error, or `invalid_job` when the answer has no job ID.
     */
    public function submit_job( array $run, int $user_id ): array|WP_Error {
        $response = $this->api->write( 'jobs', $this->common( $run, $user_id ) + array( 'post_id' => $run['post_id'] ) );
        CloudContext::forget();
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $job_id = isset( $response['job_id'] ) && is_string( $response['job_id'] ) ? $response['job_id'] : '';
        if ( '' === $job_id ) {
            return new WP_Error( 'invalid_job', __( 'Statute Cloud returned an unexpected answer. Try again.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        PendingJobs::add(
            $job_id,
            array(
                'type'     => self::JOB_TYPE,
                'job_id'   => $job_id,
                'user_id'  => $user_id,
                'post_id'  => (int) $run['post_id'],
                'kind'     => RunKinds::for_action( (string) $run['action'] ),
                'tool'     => (string) $run['tool'],
                'voice_id' => (string) $run['voice_id'],
                'language' => (string) $run['language'],
                'tier'     => (string) $run['tier'],
                'input'    => $run['history_input'],
            )
        );
        PendingWriteJobs::track( $user_id, $job_id );

        return array(
            'job_id'      => $job_id,
            'status'      => isset( $response['status'] ) && is_string( $response['status'] ) ? $response['status'] : 'queued',
            'eta_seconds' => isset( $response['eta_seconds'] ) && is_numeric( $response['eta_seconds'] ) ? (int) $response['eta_seconds'] : null,
        );
    }

    /**
     * The fields a ticket and a job share.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $run     Clean run.
     * @param int                  $user_id User who writes.
     *
     * @return array<string, mixed> Request body fields.
     */
    private function common( array $run, int $user_id ): array {
        return array(
            'action'    => $run['action'],
            'tier'      => $run['tier'],
            'language'  => $run['language'],
            'max_words' => $run['max_words'],
            'voice'     => $run['voice'],
            'input'     => $run['input'],
            'user_hash' => $this->user_hash( $user_id ),
        );
    }

    /**
     * The hash Statute Cloud knows the user by.
     *
     * Keyed with the site's secret salt, so the WordPress user ID cannot be
     * read back from it or guessed by hashing small numbers.
     *
     * @since 1.0.0
     *
     * @param int $user_id User who writes.
     *
     * @return string 64 lowercase hex characters, stable for the user on this site.
     */
    private function user_hash( int $user_id ): string {
        return hash_hmac( 'sha256', (string) $user_id, wp_salt( 'auth' ) );
    }

    /**
     * The origins of the site: where the editor runs and where the site is served.
     *
     * @since 1.0.0
     *
     * @return string[] Origins (scheme, host and a non-default port), without duplicates.
     */
    private function origins(): array {
        $origins = array();
        foreach ( array( home_url(), site_url() ) as $url ) {
            $parts = wp_parse_url( (string) $url );
            if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
                continue;
            }
            $origins[] = strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
        }

        return array_values( array_unique( $origins ) );
    }

    /**
     * Whether a URL is on the Statute Cloud API host.
     *
     * The browser sends the ticket to the stream URL, so a URL on another
     * host is refused.
     *
     * @since 1.0.0
     *
     * @param string $url Stream URL from the ticket response.
     *
     * @return bool True when scheme, host and port match the API base URL.
     */
    private function is_api_url( string $url ): bool {
        return ApiUrl::is_on_api_host( $url, $this->api->get_base_url() );
    }
}
