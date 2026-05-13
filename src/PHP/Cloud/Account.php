<?php
/**
 * Statute Cloud account value object.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object representing a connected Statute Cloud account.
 *
 * Constructed from the decrypted data stored in the statute_seo_cloud_account
 * option. Tokens are already decrypted by CredentialStore before being passed
 * to the constructor.
 *
 * @since 1.0.0 Added as part of Phase B cloud connector.
 */
final class Account {

    /**
     * Account identifier on Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $account_id;

    /**
     * Account email address.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $email;

    /**
     * Subscription plan slug (free | starter | pro).
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $plan;

    /**
     * Decrypted OAuth access token.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $access_token;

    /**
     * Decrypted OAuth refresh token.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $refresh_token;

    /**
     * Decrypted HMAC webhook signing secret.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $webhook_secret;

    /**
     * Unix timestamp when the access token expires.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $token_expires_at;

    /**
     * Cloud API version negotiated at connection time.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $api_version;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string $account_id       Account identifier on Statute Cloud.
     * @param string $email            Account email address.
     * @param string $plan             Subscription plan slug (free | starter | pro).
     * @param string $access_token     Decrypted OAuth access token.
     * @param string $refresh_token    Decrypted OAuth refresh token.
     * @param string $webhook_secret   Decrypted HMAC webhook signing secret.
     * @param int    $token_expires_at Unix timestamp when the access token expires.
     * @param int    $api_version      Cloud API version.
     */
    public function __construct(
        string $account_id,
        string $email,
        string $plan,
        string $access_token,
        string $refresh_token,
        string $webhook_secret,
        int $token_expires_at,
        int $api_version = 1
    ) {
        $this->account_id       = $account_id;
        $this->email            = $email;
        $this->plan             = $plan;
        $this->access_token     = $access_token;
        $this->refresh_token    = $refresh_token;
        $this->webhook_secret   = $webhook_secret;
        $this->token_expires_at = $token_expires_at;
        $this->api_version      = $api_version;
    }

    /**
     * Get the account identifier.
     *
     * @since 1.0.0
     *
     * @return string Account identifier.
     */
    public function get_account_id(): string {
        return $this->account_id;
    }

    /**
     * Get the account email.
     *
     * @since 1.0.0
     *
     * @return string Account email address.
     */
    public function get_email(): string {
        return $this->email;
    }

    /**
     * Get the subscription plan slug.
     *
     * @since 1.0.0
     *
     * @return string Plan slug (free | starter | pro).
     */
    public function get_plan(): string {
        return $this->plan;
    }

    /**
     * Get the decrypted access token.
     *
     * @since 1.0.0
     *
     * @return string OAuth access token.
     */
    public function get_access_token(): string {
        return $this->access_token;
    }

    /**
     * Get the decrypted refresh token.
     *
     * @since 1.0.0
     *
     * @return string OAuth refresh token.
     */
    public function get_refresh_token(): string {
        return $this->refresh_token;
    }

    /**
     * Get the decrypted webhook signing secret.
     *
     * @since 1.0.0
     *
     * @return string HMAC webhook secret.
     */
    public function get_webhook_secret(): string {
        return $this->webhook_secret;
    }

    /**
     * Get the access token expiry timestamp.
     *
     * @since 1.0.0
     *
     * @return int Unix timestamp.
     */
    public function get_token_expires_at(): int {
        return $this->token_expires_at;
    }

    /**
     * Get the negotiated API version.
     *
     * @since 1.0.0
     *
     * @return int API version integer.
     */
    public function get_api_version(): int {
        return $this->api_version;
    }

    /**
     * Return whether the access token is currently expired.
     *
     * @since 1.0.0
     *
     * @return bool True when expired.
     */
    public function is_token_expired(): bool {
        return $this->token_expires_at > 0 && time() >= $this->token_expires_at;
    }
}
