<?php
namespace StatuteSeo\Tests\Utils;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Utils\Encryption;

/**
 * @covers \StatuteSeo\Utils\Encryption
 */
class EncryptionTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_salt' )->justReturn( 'test-salt-value-for-unit-tests' );
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_encrypt_decrypt_roundtrip(): void {
        $plaintext = 'sk-my-secret-api-key-12345';
        $encrypted = Encryption::encrypt( $plaintext );

        $this->assertNotSame( $plaintext, $encrypted );
        $this->assertTrue(
            strpos( $encrypted, 'sodium:' ) === 0 || strpos( $encrypted, 'aes:' ) === 0,
            'Encrypted value must be prefixed with sodium: or aes:'
        );

        $decrypted = Encryption::decrypt( $encrypted );
        $this->assertSame( $plaintext, $decrypted );
    }

    public function test_encrypt_produces_different_ciphertext_each_time(): void {
        $plaintext = 'same-key';
        $enc1      = Encryption::encrypt( $plaintext );
        $enc2      = Encryption::encrypt( $plaintext );

        $this->assertNotSame( $enc1, $enc2, 'Random nonce/IV should produce different ciphertext' );
    }

    public function test_decrypt_returns_false_for_invalid_prefix(): void {
        $result = Encryption::decrypt( 'unknown:data' );
        $this->assertFalse( $result );
    }

    public function test_decrypt_returns_false_for_corrupted_sodium_data(): void {
        $result = Encryption::decrypt( 'sodium:not-valid-base64!!!' );
        $this->assertFalse( $result );
    }

    public function test_decrypt_returns_false_for_corrupted_aes_data(): void {
        $result = Encryption::decrypt( 'aes:not-valid-base64!!!' );
        $this->assertFalse( $result );
    }

    public function test_is_base64_legacy_returns_false_for_empty(): void {
        $this->assertFalse( Encryption::is_base64_legacy( '' ) );
    }

    public function test_is_base64_legacy_returns_false_for_sodium_prefix(): void {
        $this->assertFalse( Encryption::is_base64_legacy( 'sodium:abc123' ) );
    }

    public function test_is_base64_legacy_returns_false_for_aes_prefix(): void {
        $this->assertFalse( Encryption::is_base64_legacy( 'aes:abc123' ) );
    }

    public function test_is_base64_legacy_returns_true_for_base64_value(): void {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
        $encoded = base64_encode( 'sk-my-old-key' );
        $this->assertTrue( Encryption::is_base64_legacy( $encoded ) );
    }

    public function test_is_base64_legacy_returns_false_for_non_base64(): void {
        $this->assertFalse( Encryption::is_base64_legacy( 'not base64 at all !!!' ) );
    }

    public function test_migrate_legacy_key_encrypts_decoded_value(): void {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
        $legacy  = base64_encode( 'sk-legacy-key' );
        $migrated = Encryption::migrate_legacy_key( $legacy );

        $this->assertNotEmpty( $migrated );
        $this->assertTrue(
            strpos( $migrated, 'sodium:' ) === 0 || strpos( $migrated, 'aes:' ) === 0
        );

        $decrypted = Encryption::decrypt( $migrated );
        $this->assertSame( 'sk-legacy-key', $decrypted );
    }

    public function test_migrate_legacy_key_returns_empty_for_invalid_base64(): void {
        $result = Encryption::migrate_legacy_key( 'not-valid-base64!!!' );
        $this->assertSame( '', $result );
    }
}
