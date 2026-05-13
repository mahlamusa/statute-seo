<?php
namespace StatuteSeo\Services\Audit;

use StatuteSeo\Utils\Logger;

/**
 * SEMrush Site Audit API client.
 */
class SemrushClient implements AuditClientInterface {

    private const API_BASE = 'https://api.semrush.com/reports/v1';

    /** @var string */
    private $api_key;

    /** @var RateLimiter */
    private $rate_limiter;

    /**
     * @param string $api_key SEMrush API key.
     */
    public function __construct( string $api_key ) {
        $this->api_key      = $api_key;
        $this->rate_limiter = new RateLimiter( 'semrush', 10, 60 );
    }

    /**
     * {@inheritDoc}
     */
    public function start_audit( string $url, string $callback_url ): array {
        if ( ! $this->rate_limiter->allow() ) {
            Logger::log(
                'external_audit',
                'rate_limited',
                array(
                    'service' => 'semrush',
                    'url'     => $url,
                )
            );
            return array( 'error' => 'Rate limit exceeded for SEMrush API' );
        }

        $response = wp_remote_post(
            self::API_BASE . '/site-audit',
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $this->api_key,
                    'Content-Type'  => 'application/json',
                ),
                'body'    => wp_json_encode(
                    array(
                        'target'       => $url,
                        'callback_url' => $callback_url,
                        'crawl_scope'  => 'all',
                    )
                ),
                'timeout' => 30,
            )
        );

        $this->rate_limiter->record();

        if ( is_wp_error( $response ) ) {
            $error_msg = $response->get_error_message();
            Logger::log(
                'external_audit',
                'error',
                array(
                    'service' => 'semrush',
                    'message' => $error_msg,
                )
            );
            return array( 'error' => $error_msg );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code < 200 || $code >= 300 ) {
            $error_msg = isset( $body['error'] ) ? $body['error'] : "HTTP $code";
            Logger::log(
                'external_audit',
                'error',
                array(
                    'service'   => 'semrush',
                    'http_code' => $code,
                    'message'   => $error_msg,
                )
            );
            return array( 'error' => $error_msg );
        }

        $audit_id = isset( $body['snapshot_id'] ) ? (string) $body['snapshot_id'] : '';
        Logger::log(
            'external_audit',
            'started',
            array(
                'service'  => 'semrush',
                'audit_id' => $audit_id,
                'url'      => $url,
            )
        );

        return array( 'audit_id' => $audit_id );
    }

    /**
     * {@inheritDoc}
     */
    public function get_status( string $audit_id ): array {
        $response = wp_remote_get(
            self::API_BASE . '/site-audit/' . rawurlencode( $audit_id ) . '?key=' . rawurlencode( $this->api_key ),
            array(
                'timeout' => 15,
            )
        );

        if ( is_wp_error( $response ) ) {
            return array(
                'status' => 'error',
                'error'  => $response->get_error_message(),
            );
        }

        $body   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = isset( $body['status'] ) ? (string) $body['status'] : 'unknown';

        return array(
            'status'  => $status,
            'results' => is_array( $body ) ? $body : array(),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function parse_results( array $payload ): array {
        return ResultNormalizer::normalize_semrush( $payload );
    }
}
