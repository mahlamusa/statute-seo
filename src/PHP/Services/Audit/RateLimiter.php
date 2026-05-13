<?php
namespace StatuteSeo\Services\Audit;

/**
 * Transient-based per-service rate limiting.
 */
class RateLimiter {

    /** @var string */
    private $service;

    /** @var int */
    private $max_requests;

    /** @var int */
    private $window_seconds;

    /**
     * @param string $service        Service identifier (ahrefs, semrush, moz).
     * @param int    $max_requests   Maximum requests per window.
     * @param int    $window_seconds Window duration in seconds.
     */
    public function __construct( string $service, int $max_requests = 10, int $window_seconds = 60 ) {
        $this->service        = sanitize_key( $service );
        $this->max_requests   = $max_requests;
        $this->window_seconds = $window_seconds;
    }

    /**
     * Check whether a request is allowed under the current rate limit.
     *
     * @return bool
     */
    public function allow(): bool {
        $count = (int) get_transient( $this->transient_key() );
        return $count < $this->max_requests;
    }

    /**
     * Record a request against the rate limit window.
     */
    public function record(): void {
        $key   = $this->transient_key();
        $count = (int) get_transient( $key );
        if ( 0 === $count ) {
            set_transient( $key, 1, $this->window_seconds );
        } else {
            set_transient( $key, $count + 1, $this->window_seconds );
        }
    }

    /**
     * @return string
     */
    private function transient_key(): string {
        return 'statute_seo_rate_' . $this->service;
    }
}
