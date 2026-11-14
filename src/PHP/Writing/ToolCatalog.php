<?php
/**
 * Built-in writing tool catalogue.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\ApiClient;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the built-in writing tools from Statute Cloud.
 *
 * Tool definitions (form fields, labels, help, word range) live on Statute
 * Cloud, so a new tool ships without a plugin release; the prompts never
 * leave Statute Cloud. This class is the only one that knows the shape of
 * `GET /v1/write/tools`:
 *
 * - `categories`: `{ id, label }` in display order.
 * - `tools`: `{ id, action, category, name, description, min_words,
 *   max_words, default_words, fields }`, each field as read by
 *   {@see ToolFieldSchema}. `action` is `tool` (input `{ tool, fields }`)
 *   or, for Freeform, `freeform` (input `{ prompt, context }`).
 *
 * - `commands`: the inline commands as `{ id, label }`, and `tones`: the
 *   tones of the rewrite command as `{ value, label }`. Both are passed on
 *   for the inline commands; empty lists when the answer has none.
 *
 * A good answer is cached for six hours. A Statute Cloud that does not have
 * the catalogue yet (404) is remembered for an hour and reported as
 * `available: false`, so the screens show a "not available yet" state.
 *
 * @since 1.0.0
 */
class ToolCatalog {

    /**
     * Transient that holds the catalogue.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TRANSIENT = 'statute_seo_write_tools';

    /**
     * Most fields a tool may have.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_FIELDS = 12;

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
     * The catalogue.
     *
     * @since 1.0.0
     *
     * @return array{available: bool, categories: array<int, array{id: string, label: string}>, tools: array<int, array<string, mixed>>, commands: array<int, array{id: string, label: string}>, tones: array<int, array{value: string, label: string}>, error?: string} The tools by category, the inline commands and tones; `available` is false when Statute Cloud has no catalogue yet or could not be asked, with the error code in `error` for the second case.
     */
    public function get(): array {
        $cached = get_transient( self::TRANSIENT );
        if ( is_array( $cached ) && isset( $cached['available'], $cached['tools'], $cached['categories'], $cached['commands'], $cached['tones'] ) ) {
            return $cached;
        }

        $response = $this->api->write_tools();
        if ( is_wp_error( $response ) ) {
            $data = $response->get_error_data();
            if ( is_array( $data ) && isset( $data['status'] ) && 404 === (int) $data['status'] ) {
                $missing = self::empty_catalogue();
                set_transient( self::TRANSIENT, $missing, HOUR_IN_SECONDS );
                return $missing;
            }

            return self::empty_catalogue() + array( 'error' => (string) $response->get_error_code() );
        }

        $catalogue = self::normalize( $response );
        set_transient( self::TRANSIENT, $catalogue, 6 * HOUR_IN_SECONDS );

        return $catalogue;
    }

    /**
     * One built-in tool.
     *
     * @since 1.0.0
     *
     * @param string $id Tool ID.
     *
     * @return array<string, mixed>|null The tool, or null when the catalogue does not have it.
     */
    public function find( string $id ): ?array {
        foreach ( $this->get()['tools'] as $tool ) {
            if ( $tool['id'] === $id ) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * Clean a catalogue answer.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $response Decoded answer.
     *
     * @return array{available: bool, categories: array<int, array{id: string, label: string}>, tools: array<int, array<string, mixed>>, commands: array<int, array{id: string, label: string}>, tones: array<int, array{value: string, label: string}>} Clean catalogue.
     */
    public static function normalize( array $response ): array {
        $tools = array();
        foreach ( is_array( $response['tools'] ?? null ) ? $response['tools'] : array() as $tool ) {
            $tool = self::tool( $tool );
            if ( null !== $tool && ! isset( $tools[ $tool['id'] ] ) ) {
                $tools[ $tool['id'] ] = $tool;
            }
        }

        $categories = array();
        foreach ( is_array( $response['categories'] ?? null ) ? $response['categories'] : array() as $category ) {
            $id = is_array( $category ) && isset( $category['id'] ) && is_string( $category['id'] ) ? sanitize_key( $category['id'] ) : '';
            if ( '' !== $id ) {
                $label             = isset( $category['label'] ) && is_string( $category['label'] ) ? sanitize_text_field( $category['label'] ) : '';
                $categories[ $id ] = array(
                    'id'    => $id,
                    'label' => '' === $label ? $id : $label,
                );
            }
        }
        // A category a tool names but the list leaves out is shown after the listed ones.
        foreach ( $tools as $tool ) {
            if ( ! isset( $categories[ $tool['category'] ] ) ) {
                $categories[ $tool['category'] ] = array(
                    'id'    => $tool['category'],
                    'label' => ucfirst( $tool['category'] ),
                );
            }
        }

        return array(
            'available'  => array() !== $tools,
            'categories' => array_values( $categories ),
            'tools'      => array_values( $tools ),
            'commands'   => self::pairs( $response['commands'] ?? array(), 'id' ),
            'tones'      => self::pairs( $response['tones'] ?? array(), 'value' ),
        );
    }

    /**
     * Clean a list of `{ <key>, label }` pairs, such as the commands or the tones.
     *
     * @since 1.0.0
     *
     * @param mixed  $items Raw list.
     * @param string $key   Name of the ID key: `id` or `value`.
     *
     * @return array<int, array<string, string>> Pairs with a non-empty ID, the label defaulting to the ID.
     */
    private static function pairs( $items, string $key ): array {
        $clean = array();
        foreach ( is_array( $items ) ? $items : array() as $item ) {
            $id = is_array( $item ) && isset( $item[ $key ] ) && is_string( $item[ $key ] ) ? sanitize_key( $item[ $key ] ) : '';
            if ( '' === $id ) {
                continue;
            }
            $label   = isset( $item['label'] ) && is_string( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
            $clean[] = array(
                $key    => $id,
                'label' => '' === $label ? $id : $label,
            );
        }

        return $clean;
    }

    /**
     * Clean one tool.
     *
     * @since 1.0.0
     *
     * @param mixed $tool Raw tool.
     *
     * @return array<string, mixed>|null The tool, or null without an ID or name.
     */
    private static function tool( $tool ): ?array {
        if ( ! is_array( $tool ) ) {
            return null;
        }
        $id   = isset( $tool['id'] ) && is_string( $tool['id'] ) ? substr( sanitize_key( $tool['id'] ), 0, 64 ) : '';
        $name = isset( $tool['name'] ) && is_string( $tool['name'] ) ? sanitize_text_field( $tool['name'] ) : '';
        if ( '' === $id || '' === $name ) {
            return null;
        }

        $max     = self::words( $tool['max_words'] ?? null, 1000 );
        $min     = min( $max, self::words( $tool['min_words'] ?? null, 1 ) );
        $default = max( $min, min( $max, self::words( $tool['default_words'] ?? null, $max ) ) );
        $cat     = isset( $tool['category'] ) && is_string( $tool['category'] ) ? sanitize_key( $tool['category'] ) : '';

        return array(
            'id'            => $id,
            // Every tool runs as the `tool` action except Freeform, which is the `freeform` action.
            'action'        => isset( $tool['action'] ) && 'freeform' === $tool['action'] ? 'freeform' : 'tool',
            'category'      => '' === $cat ? 'other' : $cat,
            'name'          => $name,
            'description'   => isset( $tool['description'] ) && is_string( $tool['description'] ) ? sanitize_text_field( $tool['description'] ) : '',
            'min_words'     => $min,
            'max_words'     => $max,
            'default_words' => $default,
            'fields'        => ToolFieldSchema::clean_all( $tool['fields'] ?? array(), self::MAX_FIELDS ),
        );
    }

    /**
     * A word count from the catalogue, within what one run may write.
     *
     * @since 1.0.0
     *
     * @param mixed $value    Raw value.
     * @param int   $fallback Value when the raw one is not a positive number.
     *
     * @return int Words.
     */
    private static function words( $value, int $fallback ): int {
        $words = is_numeric( $value ) && (int) $value > 0 ? (int) $value : $fallback;

        return max( 1, min( WritingRunRequest::MAX_WORDS, $words ) );
    }

    /**
     * A catalogue with no tools.
     *
     * @since 1.0.0
     *
     * @return array{available: bool, categories: array<int, mixed>, tools: array<int, mixed>, commands: array<int, mixed>, tones: array<int, mixed>} Empty catalogue.
     */
    private static function empty_catalogue(): array {
        return array(
            'available'  => false,
            'categories' => array(),
            'tools'      => array(),
            'commands'   => array(),
            'tones'      => array(),
        );
    }
}
