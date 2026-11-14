<?php
/**
 * Load the Statute SEO docs into the Licensio Knowledge Base
 *
 * WP-CLI eval-file script. Reads every article under docs/<category>/,
 * converts its Markdown to block markup and creates or updates the matching
 * Knowledge Base article, category and tags. Running it again only touches
 * what changed: articles, terms and images are matched by slug (images by
 * file name), so the script is safe to run as often as you like.
 *
 * Usage:
 *   wp eval-file docs/bin/load-into-kb.php [<docs-dir>] [dry-run]
 *
 * <docs-dir> defaults to the folder above this script. Pass the word dry-run
 * to report what would change without writing anything.
 *
 * The work is done by the classes in lib/.
 *
 * Needs the Licensio Knowledge Base plugin to be active. No Composer packages:
 * the Markdown converter covers what the docs use (headings,
 * paragraphs, ordered and unordered lists with nested content, fenced code,
 * tables, blockquotes, images, links, inline code, bold and italic; HTML
 * comments are removed).
 *
 * @since 1.0.0
 *
 * @package StatuteSEO\Docs
 */

if ( ! defined( 'ABSPATH' ) ) {
    fwrite( STDERR, "Run this file with wp eval-file.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
    return;
}

if ( ! class_exists( 'Licensio_KB_Post_Types' ) || ! class_exists( 'Licensio_KB_Term_Meta' ) || ! class_exists( 'Licensio_KB_Article_Order' ) ) {
    WP_CLI::error( 'The Licensio Knowledge Base plugin is not active.' );
}

require_once __DIR__ . '/lib/class-statute-docs-front-matter.php';
require_once __DIR__ . '/lib/class-statute-docs-markdown.php';
require_once __DIR__ . '/lib/class-statute-docs-loader.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

kses_remove_filters();

$statute_docs_args    = isset( $args ) ? (array) $args : array();
$statute_docs_dry_run = in_array( 'dry-run', $statute_docs_args, true );
$statute_docs_paths   = array_values( array_diff( $statute_docs_args, array( 'dry-run' ) ) );
$statute_docs_root    = $statute_docs_paths ? $statute_docs_paths[0] : dirname( __DIR__ );

( new Statute_Docs_Loader( $statute_docs_root, $statute_docs_dry_run ) )->run();
