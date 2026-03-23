<?php
namespace SeoMaestro\Services;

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
        if ( defined( 'SEO_MAESTRO_OPENAI_KEY' ) && SEO_MAESTRO_OPENAI_KEY ) {
            return SEO_MAESTRO_OPENAI_KEY;
        }
        $encrypted = get_option( 'seo_maestro_openai_key_encrypted', '' );
        if ( $encrypted ) {
            return $this->decrypt( $encrypted );
        }
        return \SeoMaestro\Settings::get( 'api', 'openai_api_key', '' );
    }

    /**
     * Generate optimized SEO metadata for a post via OpenAI.
     *
     * @param int   $post_id    Post ID.
     * @param array $audit_data Optional audit findings.
     * @return array{title: string, meta_description: string, h1: string, focus_keywords: array, internal_links: array}|null
     * @throws \Exception When post not found or API error.
     */
    public function optimize_content( $post_id, $audit_data = array() ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            throw new \Exception( 'Post not found' );
        }

        $current_meta = $this->get_current_seo_meta( $post_id );
        $prompt       = $this->build_optimization_prompt( $post, $current_meta, $audit_data );
        $response     = $this->call_chat( $prompt );

        if ( ! $response ) {
            throw new \Exception( 'OpenAI API error' );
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
        $geo = get_post_meta( $post->ID, '_seo_maestro_geo_target', true );

        $prompt  = "You are an expert SEO specialist. Analyze this WordPress post and provide optimized metadata.\n\n";
        $prompt .= 'POST TITLE: ' . $post->post_title . "\n";
        $prompt .= 'POST CONTENT: ' . wp_strip_all_tags( $post->post_content ) . "\n";
        $prompt .= 'POST EXCERPT: ' . $post->post_excerpt . "\n";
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
     */
    private function call_chat( $prompt ) {
        if ( ! $this->api_key ) {
            return false;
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
                        'model'       => 'gpt-4-turbo-preview',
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
            do_action( 'seo_maestro_log_error', 'OpenAI API Error: ' . $response->get_error_message() );
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $body['choices'][0]['message']['content'] ) ) {
            return false;
        }

        return $body['choices'][0]['message']['content'];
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
            'title'            => \SeoMaestro\Utils\Sanitizer::title( $data['title'] ?? '' ),
            'meta_description' => \SeoMaestro\Utils\Sanitizer::meta_description( $data['meta_description'] ?? '' ),
            'h1'               => sanitize_text_field( $data['h1'] ?? '' ),
            'focus_keywords'   => \SeoMaestro\Meta\MetaFields::sanitize_keywords( $data['focus_keywords'] ?? array() ),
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
            'title'            => get_post_meta( $post_id, '_seo_maestro_title', true ),
            'meta_description' => get_post_meta( $post_id, '_seo_maestro_meta_description', true ),
            'h1'               => get_post_meta( $post_id, '_seo_maestro_h1_tag', true ),
            'focus_keywords'   => get_post_meta( $post_id, '_seo_maestro_focus_keywords', true ),
        );
    }

    /**
     * Simple obfuscation for API key in options (not cryptographic).
     *
     * @param string $data Raw string.
     * @return string
     */
    private function encrypt( $data ) {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used only to obscure API key in DB, not for security.
        return base64_encode( $data );
    }

    /**
     * Reverse obfuscation for API key.
     *
     * @param string $encrypted Base64 string.
     * @return string|false
     */
    private function decrypt( $encrypted ) {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Paired with encrypt for API key storage.
        return base64_decode( $encrypted, true );
    }
}
