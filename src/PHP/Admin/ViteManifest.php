<?php
/**
 * Vite build manifest reader.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the stylesheets a built Vite entry needs.
 *
 * Vite moves the styles of components shared by several entries (the drawer,
 * the AI page and the other admin apps) into separate chunk stylesheets whose
 * names change as components are added. The build manifest records, for every
 * entry and chunk, the chunks it imports and the stylesheets it owns, so the
 * full list for an entry is found by walking those imports.
 *
 * The manifest is read at most once per instance.
 *
 * @since 1.0.0
 */
final class ViteManifest {

    /**
     * Absolute path to the manifest file.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $path;

    /**
     * Decoded manifest, null until first read.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>|null
     */
    private $manifest = null;

    /**
     * Create a reader for one manifest file.
     *
     * @since 1.0.0
     *
     * @param string $path Absolute path to the Vite manifest file.
     */
    public function __construct( string $path ) {
        $this->path = $path;
    }

    /**
     * Stylesheets for a built entry, in load order.
     *
     * Walks the entry's static imports depth first so imported chunk
     * stylesheets come before the stylesheets of the chunks that import
     * them, and the entry's own stylesheet comes last. Each file is listed
     * once.
     *
     * @since 1.0.0
     *
     * @param string $entry_file Built entry file relative to the build directory, e.g. `js/ai.min.js`.
     *
     * @return string[] Stylesheet paths relative to the build directory, empty when the manifest is missing, unreadable or does not list the entry.
     */
    public function entry_css( string $entry_file ): array {
        $manifest = $this->manifest();
        $key      = $this->entry_key( $manifest, $entry_file );

        if ( null === $key ) {
            return array();
        }

        $css     = array();
        $visited = array();
        $this->collect_css( $manifest, $key, $visited, $css );

        return array_keys( $css );
    }

    /**
     * Find the manifest key of the entry that builds to a file.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $manifest   Decoded manifest.
     * @param string                              $entry_file Built entry file relative to the build directory.
     *
     * @return string|null Manifest key, or null when no entry builds to the file.
     */
    private function entry_key( array $manifest, string $entry_file ): ?string {
        foreach ( $manifest as $key => $chunk ) {
            if ( ! empty( $chunk['isEntry'] ) && isset( $chunk['file'] ) && $entry_file === $chunk['file'] ) {
                return (string) $key;
            }
        }

        return null;
    }

    /**
     * Append the stylesheets of a chunk and everything it imports.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $manifest Decoded manifest.
     * @param string                              $key      Manifest key of the chunk to walk.
     * @param array<string, bool>                 $visited  Chunk keys already walked, guards against import cycles.
     * @param array<string, bool>                 $css      Collected stylesheet paths as keys, in load order.
     *
     * @return void
     */
    private function collect_css( array $manifest, string $key, array &$visited, array &$css ): void {
        if ( isset( $visited[ $key ] ) || ! isset( $manifest[ $key ] ) ) {
            return;
        }
        $visited[ $key ] = true;

        $chunk = $manifest[ $key ];

        foreach ( array_filter( (array) ( $chunk['imports'] ?? array() ), 'is_string' ) as $import ) {
            $this->collect_css( $manifest, $import, $visited, $css );
        }

        foreach ( array_filter( (array) ( $chunk['css'] ?? array() ), 'is_string' ) as $file ) {
            $css[ $file ] = true;
        }
    }

    /**
     * Read and decode the manifest once.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> Decoded manifest, empty when the file is missing or not valid JSON.
     */
    private function manifest(): array {
        if ( null !== $this->manifest ) {
            return $this->manifest;
        }

        $this->manifest = array();

        if ( ! is_readable( $this->path ) ) {
            return $this->manifest;
        }

        $json    = file_get_contents( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local build file, not a remote URL.
        $decoded = false === $json ? null : json_decode( $json, true );

        if ( is_array( $decoded ) ) {
            $this->manifest = $decoded;
        }

        return $this->manifest;
    }
}
