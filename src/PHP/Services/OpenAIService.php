<?php
namespace StatuteSeo\Services;

use Exception;
use StatuteSeo\Meta\MetaFields;
use StatuteSeo\Settings;
use StatuteSeo\Utils\Encryption;
use StatuteSeo\Utils\Logger;
use StatuteSeo\Utils\Sanitizer;
use WP_Post;

/**
 * OpenAI API integration for SEO optimization prompts.
 */
class OpenAIService {

    /**
     * API key (from env, constant, or options).
     *
     * @var string
     */
    private $api_key;

    /**
     * OpenAI API base URL.
     *
     * @var string
     */
    private $base_url = 'https://api.openai.com/v1';

    /**
     * Constructor; loads API key.
     */
    public function __construct() {
        $this->api_key = $this->get_secure_api_key();
    }

    /**
     * Get API key from env, constant, or encrypted option.
     *
     * @return string
     */
    private function get_secure_api_key() {
        $key = getenv( 'OPENAI_API_KEY' );
        if ( $key ) {
            return $key;
        }
        if ( defined( 'STATUTE_SEO_OPENAI_KEY' ) && STATUTE_SEO_OPENAI_KEY ) {
            return STATUTE_SEO_OPENAI_KEY;
        }
        $encrypted = get_option( 'statute_seo_openai_key_encrypted', '' );
        if ( $encrypted ) {
            // Migrate legacy base64-encoded keys to proper encryption.
            if ( Encryption::is_base64_legacy( $encrypted ) ) {
                $migrated = Encryption::migrate_legacy_key( $encrypted );
                if ( $migrated ) {
                    update_option( 'statute_seo_openai_key_encrypted', $migrated );
                    $encrypted = $migrated;
                }
            }
            return Encryption::decrypt( $encrypted );
        }
        return Settings::get( 'api', 'openai_api_key', '' );
    }

    /**
     * Generate optimized SEO metadata for a post via OpenAI.
     *
     * @param int   $post_id    Post ID.
     * @param array $audit_data Optional audit findings.
     * @return array{title: string, meta_description: string, h1: string, focus_keywords: array, internal_links: array}|null
     * @throws Exception When post not found or API error.
     */
    public function optimize_content( $post_id, $audit_data = array() ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            throw new Exception( 'Post not found' );
        }

        // Bail before building the (large) prompt if there is no API key to call with.
        if ( ! $this->api_key ) {
            throw new Exception( 'OpenAI API key not configured' );
        }

        $current_meta = $this->get_current_seo_meta( $post_id );
        $prompt       = $this->build_optimization_prompt( $post, $current_meta, $audit_data );
        $response     = $this->call_chat( $prompt );

        if ( ! $response ) {
            throw new Exception( 'OpenAI API error' );
        }

        return $this->parse_response( $response );
    }

    /**
     * Build the prompt sent to OpenAI.
     *
     * @param \WP_Post $post        Post object.
     * @param array    $current_meta Current SEO meta.
     * @param array    $audit_data  Audit findings.
     * @return string
     */
    private function build_optimization_prompt( $post, $current_meta, $audit_data ) {
        $geo = get_post_meta( $post->ID, '_statute_seo_geo_target', true );

        $prompt      = "You are an expert SEO specialist. Analyze this WordPress post and provide optimized metadata.\n\n";
        $prompt     .= 'POST TITLE: ' . $post->post_title . "\n";
        $raw_content = apply_filters( 'statute_seo_post_content', $post->post_content, $post->ID );
        $prompt     .= 'POST CONTENT: ' . wp_strip_all_tags( $raw_content ) . "\n";
        $prompt     .= 'POST EXCERPT: ' . $post->post_excerpt . "\n";
        if ( $geo ) {
            $prompt .= 'GEOGRAPHIC TARGET: ' . $geo . "\n";
        }
        if ( ! empty( $audit_data ) ) {
            $prompt .= "SEO AUDIT FINDINGS:\n" . wp_json_encode( $audit_data, JSON_PRETTY_PRINT ) . "\n";
        }
        $prompt .= "CURRENT SEO DATA:\n" . wp_json_encode( $current_meta, JSON_PRETTY_PRINT ) . "\n";
        $prompt .= "Provide optimized values as valid JSON:\n";
        $prompt .= "{\n  \"title\": \"optimized title (max 60 chars)\",\n  \"meta_description\": \"optimized description (max 160 chars)\",\n  \"h1\": \"optimized H1 tag\",\n  \"focus_keywords\": [\"keyword1\", \"keyword2\", \"keyword3\"],\n  \"internal_links\": [\"url1\", \"url2\"]\n}\n";

        return $prompt;
    }

    /**
     * Call OpenAI chat completions API.
     *
     * @param string $prompt User prompt.
     * @return string|false Response content or false on failure.
     * @throws Exception When the per-user rate limit has been exceeded.
     */
    private function call_chat( $prompt ) {
        if ( ! $this->api_key ) {
            return false;
        }

        // Per-user rate limiting.
        $user_id       = get_current_user_id();
        $transient_key = 'statute_seo_rate_' . $user_id;
        $count         = (int) get_transient( $transient_key );
        $limit         = (int) Settings::get( 'api', 'rate_limit', 10 );

        if ( $count >= $limit ) {
            $ttl     = self::get_transient_ttl( $transient_key );
            $minutes = max( 1, (int) ceil( $ttl / 60 ) );
            Logger::log(
                'rate_limit',
                'exceeded',
                array(
                    'user_id' => $user_id,
                    'count'   => $count,
                    'limit'   => $limit,
                )
            );
            throw new Exception(
                sprintf(
                    /* translators: %d: minutes until rate limit reset */
                    __( 'Rate limit exceeded. Please try again in %d minutes.', 'statute-seo' ),
                    $minutes
                )
            );
        }

        set_transient( $transient_key, $count + 1, HOUR_IN_SECONDS );

        $allowed_models = array( 'gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo', 'gpt-3.5-turbo' );
        $model          = Settings::get( 'api', 'openai_model', 'gpt-4o' );
        if ( ! in_array( $model, $allowed_models, true ) ) {
            $model = 'gpt-4o';
        }

        $response = wp_remote_post(
            $this->base_url . '/chat/completions',
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $this->api_key,
                    'Content-Type'  => 'application/json',
                ),
                'body'    => wp_json_encode(
                    array(
                        'model'       => $model,
                        'messages'    => array(
                            array(
                                'role'    => 'system',
                                'content' => 'You are an expert SEO specialist. Always respond with valid JSON only.',
                            ),
                            array(
                                'role'    => 'user',
                                'content' => $prompt,
                            ),
                        ),
                        'temperature' => 0.7,
                        'max_tokens'  => 2000,
                    )
                ),
                'timeout' => 30,
            )
        );

        if ( is_wp_error( $response ) ) {
            do_action( 'statute_seo_log_error', 'OpenAI API Error: ' . $response->get_error_message() );
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $body['choices'][0]['message']['content'] ) ) {
            return false;
        }

        return $body['choices'][0]['message']['content'];
    }

    /**
     * Get remaining TTL for a transient in seconds.
     *
     * @param string $transient_key Transient key (without prefix).
     * @return int Seconds remaining, or HOUR_IN_SECONDS as fallback.
     */
    private static function get_transient_ttl( $transient_key ) {
        $timeout = get_option( '_transient_timeout_' . $transient_key );
        if ( false !== $timeout ) {
            $remaining = (int) $timeout - time();
            if ( $remaining > 0 ) {
                return $remaining;
            }
        }
        return HOUR_IN_SECONDS;
    }

    /**
     * Parse JSON from OpenAI response and sanitize.
     *
     * @param string $response Raw response content.
     * @return array|null Sanitized array or null.
     */
    private function parse_response( $response ) {
        preg_match( '/\{.*\}/s', $response, $matches );
        if ( empty( $matches[0] ) ) {
            return null;
        }
        $data = json_decode( $matches[0], true );
        if ( ! $data ) {
            return null;
        }
        return array(
            'title'            => Sanitizer::title( $data['title'] ?? '' ),
            'meta_description' => Sanitizer::meta_description( $data['meta_description'] ?? '' ),
            'h1'               => sanitize_text_field( $data['h1'] ?? '' ),
            'focus_keywords'   => MetaFields::sanitize_keywords( $data['focus_keywords'] ?? array() ),
            'internal_links'   => array_slice( array_map( 'esc_url_raw', $data['internal_links'] ?? array() ), 0, 5 ),
        );
    }

    /**
     * Get current SEO meta for a post.
     *
     * @param int $post_id Post ID.
     * @return array<string, mixed>
     */
    private function get_current_seo_meta( $post_id ) {
        return array(
            'title'            => get_post_meta( $post_id, '_statute_seo_title', true ),
            'meta_description' => get_post_meta( $post_id, '_statute_seo_meta_description', true ),
            'h1'               => get_post_meta( $post_id, '_statute_seo_h1_tag', true ),
            'focus_keywords'   => get_post_meta( $post_id, '_statute_seo_focus_keywords', true ),
        );
    }
}
