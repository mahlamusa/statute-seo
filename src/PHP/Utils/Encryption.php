<?php
namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Encryption utility using sodium_crypto_secretbox (PHP 7.2+) with openssl fallback.
 * Key derived from WordPress salts.
 */
class Encryption {

    /**
     * Encrypt a plaintext string.
     *
     * @param string $data Plaintext.
     * @return string Base64-encoded ciphertext with prefix.
     */
    public static function encrypt( string $data ): string {
        $key = self::derive_key();

        if ( function_exists( 'sodium_crypto_secretbox' ) ) {
            $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
            $cipher = sodium_crypto_secretbox( $data, $nonce, $key );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
            return 'sodium:' . base64_encode( $nonce . $cipher );
        }

        $iv     = openssl_random_pseudo_bytes( 16 );
        $cipher = openssl_encrypt( $data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
        return 'aes:' . base64_encode( $iv . $cipher );
    }

    /**
     * Decrypt a ciphertext string.
     *
     * @param string $encrypted Encrypted string (prefixed with sodium: or aes:).
     * @return string|false Plaintext or false on failure.
     */
    public static function decrypt( string $encrypted ) {
        $key = self::derive_key();

        if ( strpos( $encrypted, 'sodium:' ) === 0 ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
            $raw = base64_decode( substr( $encrypted, 7 ), true );
            if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
                return false;
            }
            $nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
            $cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
            $plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
            return false !== $plain ? $plain : false;
        }

        if ( strpos( $encrypted, 'aes:' ) === 0 ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
            $raw = base64_decode( substr( $encrypted, 4 ), true );
            if ( false === $raw || strlen( $raw ) < 17 ) {
                return false;
            }
            $iv     = substr( $raw, 0, 16 );
            $cipher = substr( $raw, 16 );
            $plain  = openssl_decrypt( $cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
            return false !== $plain ? $plain : false;
        }

        return false;
    }

    /**
     * Derive a 32-byte encryption key from WordPress salts.
     *
     * @return string 32-byte binary key.
     */
    private static function derive_key(): string {
        $salt = wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
        return hash( 'sha256', $salt, true );
    }

    /**
     * Detect whether a stored value is a legacy base64-encoded (not encrypted) key.
     *
     * New encrypted values are prefixed with 'sodium:' or 'aes:'. Legacy values
     * are plain base64 without a prefix.
     *
     * @param string $value Stored value.
     * @return bool True if legacy base64 format.
     */
    public static function is_base64_legacy( string $value ): bool {
        if ( '' === $value ) {
            return false;
        }
        if ( strpos( $value, 'sodium:' ) === 0 || strpos( $value, 'aes:' ) === 0 ) {
            return false;
        }
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
        $decoded = base64_decode( $value, true );
        if ( false === $decoded ) {
            return false;
        }
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
        return base64_encode( $decoded ) === $value;
    }

    /**
     * Migrate a legacy base64-encoded key to proper encryption.
     *
     * @param string $base64_value Legacy base64-encoded plaintext.
     * @return string Properly encrypted value.
     */
    public static function migrate_legacy_key( string $base64_value ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
        $plaintext = base64_decode( $base64_value, true );
        if ( false === $plaintext ) {
            return '';
        }
        return self::encrypt( $plaintext );
    }
}
