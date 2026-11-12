<?php
/**
 * Tests for CredentialStore.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Utils\Encryption;

/**
 * CredentialStore test suite.
 *
 * @covers \StatuteSeo\Cloud\CredentialStore
 */
class CredentialStoreTest extends TestCase {

    /**
     * Set up Brain\Monkey and a deterministic encryption salt.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_salt' )->justReturn( 'deterministic-test-salt' );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A stored account whose optional webhook_secret is empty must remain
     * connected — the empty field is not a decryption failure and must never
     * trigger a disconnect (which previously stranded the UI on "Connect").
     *
     * @return void
     */
    public function test_empty_webhook_secret_keeps_the_connection(): void {
        $option = array(
            'connected'        => true,
            'account_id'       => 'acct-1',
            'email'            => 'owner@example.test',
            'plan'             => 'pro',
            'access_token'     => Encryption::encrypt( 'access-token-value' ),
            'refresh_token'    => Encryption::encrypt( 'refresh-token-value' ),
            'webhook_secret'   => '',
            'token_expires_at' => 1234567890,
            'api_version'      => 1,
        );

        Functions\when( 'get_option' )->justReturn( $option );
        Functions\expect( 'delete_option' )->never();

        $account = ( new CredentialStore() )->get_account();

        $this->assertInstanceOf( Account::class, $account );
        $this->assertSame( 'access-token-value', $account->get_access_token() );
        $this->assertSame( '', $account->get_webhook_secret() );
    }

    /**
     * A non-empty token that fails to decrypt (rotated salts) must clear the
     * stored account, report disconnected and write a new connection stamp,
     * so AI jobs queued before it stop counting as running.
     *
     * @return void
     */
    public function test_undecryptable_token_disconnects(): void {
        $option = array(
            'connected'      => true,
            'access_token'   => 'sodium:!!!not-valid-base64!!!',
            'refresh_token'  => Encryption::encrypt( 'refresh-token-value' ),
            'webhook_secret' => '',
        );

        Functions\when( 'get_option' )->justReturn( $option );
        Functions\when( 'wp_generate_uuid4' )->justReturn( 'new-stamp' );
        Functions\expect( 'delete_option' )->once();
        Functions\expect( 'update_option' )->once()->with( ConnectionStamp::OPTION, 'new-stamp', true );

        $this->assertNull( ( new CredentialStore() )->get_account() );
    }

    /**
     * No stored account reports disconnected without touching the store.
     *
     * @return void
     */
    public function test_absent_account_returns_null(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\expect( 'delete_option' )->never();

        $this->assertNull( ( new CredentialStore() )->get_account() );
    }
}
