<?php
/**
 * Statute Cloud data for admin scripts.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\Cloud\CloudContext;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the `cloud` entry every admin Vue app (the page apps and the editor
 * drawer) receives in its localized config.
 *
 * Read by the shared AI button, the Connect and credits dialogs and the AI
 * tools registry, which the Content AI page, the editor drawer AI tab, the
 * Posts list bulk actions and every AI tool use. Reads the cached cloud
 * context only, so a page load never waits on Statute Cloud.
 *
 * @since 1.0.0
 */
final class CloudScriptData {

    /**
     * The cloud entry for a localized script config.
     *
     * @since 1.0.0
     *
     * @return array{context: array<string, mixed>, tools: array<int, array<string, string>>} Cloud context and registered AI tools.
     */
    public static function get(): array {
        return array(
            'context' => CloudContext::create()->get(),
            'tools'   => AiToolRegistry::all(),
        );
    }
}
