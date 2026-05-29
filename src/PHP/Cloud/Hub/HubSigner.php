<?php
/**
 * HMAC request signer for hub heartbeat requests.
 *
 * @package StatuteSeo\Cloud\Hub
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Hub;

defined( 'ABSPATH' ) || exit;

/**
 * Produces the three hub HMAC auth headers for a heartbeat request.
 *
 * The signature string is: "{timestamp}.{nonce}.{body}" hashed with
 * HMAC-SHA256 using the site's shared_secret. This scheme must match
 * the receiver's VerifySiteHmac middleware byte-for-byte.
 *
 * The optional $timestamp and $nonce constructor parameters exist purely
 * for deterministic unit-testing; production code relies on the defaults
 * (time() and random_bytes).
 *
 * @since 1.0.0 Added as part of spec 054 (richer audit telemetry / hub heartbeat).
 */
class HubSigner {

    /**
     * Fixed timestamp injected for testing; null means use time().
     *
     * @since 1.0.0
     *
     * @var int|null
     */
    private ?int $fixed_timestamp;

    /**
     * Fixed nonce injected for testing; null means generate randomly.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    private ?string $fixed_nonce;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param int|null    $fixed_timestamp Optional unix timestamp override for tests.
     * @param string|null $fixed_nonce     Optional hex nonce override for tests.
     */
    public function __construct( ?int $fixed_timestamp = null, ?string $fixed_nonce = null ) {
        $this->fixed_timestamp = $fixed_timestamp;
        $this->fixed_nonce     = $fixed_nonce;
    }

    /**
     * Produce the HMAC auth headers for a given request body and shared secret.
     *
     * Returns an array with three keys:
     *   - 'timestamp' (int)   — X-Statute-Hub-Timestamp value.
     *   - 'nonce' (string)    — X-Statute-Hub-Nonce value (hex).
     *   - 'signature' (string) — X-Statute-Hub-Sig value, prefixed "sha256=".
     *
     * The signed message is: "{timestamp}.{nonce}.{body}".
     *
     * @since 1.0.0
     *
     * @param string $body   Exact request body string that will be sent over the wire.
     * @param string $secret Plaintext HMAC shared secret.
     *
     * @return array{timestamp: int, nonce: string, signature: string} HMAC auth header values.
     */
    public function sign( string $body, string $secret ): array {
        $timestamp = null !== $this->fixed_timestamp ? $this->fixed_timestamp : time();
        $nonce     = null !== $this->fixed_nonce ? $this->fixed_nonce : bin2hex( random_bytes( 8 ) );

        $message   = $timestamp . '.' . $nonce . '.' . $body;
        $signature = 'sha256=' . hash_hmac( 'sha256', $message, $secret );

        return array(
            'timestamp' => $timestamp,
            'nonce'     => $nonce,
            'signature' => $signature,
        );
    }
}
