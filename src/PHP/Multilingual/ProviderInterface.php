<?php
/**
 * Multilingual provider interface.
 *
 * @package StatuteSeo\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual;

defined( 'ABSPATH' ) || exit;

/**
 * Contract every multilingual provider must implement.
 *
 * A provider is a thin bridge over a specific translation plugin (WPML,
 * Polylang, TranslatePress, etc). The orchestrator queries `is_active()`
 * to pick the right provider, then asks for translations of the current
 * object so hreflang tags and sitemap xhtml:link nodes can be emitted.
 *
 * Tier-1 providers (separate post-per-language) return real translation
 * URLs. Tier-2 providers (frontend-only translators like TranslatePress,
 * Weglot, GTranslate, Linguise) signal `owns_hreflang() === true` so the
 * orchestrator stays out of their way.
 *
 * @since 1.0.0
 */
interface ProviderInterface {

    /**
     * Whether the underlying translation plugin is currently active.
     *
     * Cheap detection only (function_exists / defined / class_exists).
     * Never instantiates remote APIs or hits the database.
     *
     * @since 1.0.0
     *
     * @return bool True when the provider can produce translations.
     */
    public function is_active(): bool;

    /**
     * Stable machine slug for this provider.
     *
     * Used in filters, priority arrays, and debug logging. Lowercase,
     * dash-separated. Examples: `polylang`, `wpml`, `translatepress`.
     *
     * @since 1.0.0
     *
     * @return string Provider slug.
     */
    public function get_slug(): string;

    /**
     * Whether the provider already emits its own hreflang tags.
     *
     * Frontend-translator plugins (TranslatePress, Weglot, GTranslate,
     * Linguise) inject hreflang themselves. When true, the orchestrator
     * MUST NOT emit hreflang or xhtml:link nodes — doing so would create
     * duplicates.
     *
     * @since 1.0.0
     *
     * @return bool True when the provider owns hreflang output.
     */
    public function owns_hreflang(): bool;

    /**
     * BCP-47 locale of the currently rendered request.
     *
     * Example: `en-US`, `fr-FR`. Returns the site's default locale when
     * the provider cannot determine the current language.
     *
     * @since 1.0.0
     *
     * @return string BCP-47 locale.
     */
    public function get_current_language(): string;

    /**
     * BCP-47 locale of the site's default language.
     *
     * Used to resolve the `x-default` hreflang link target.
     *
     * @since 1.0.0
     *
     * @return string BCP-47 locale.
     */
    public function get_default_language(): string;

    /**
     * All translations of a post keyed by BCP-47 locale.
     *
     * Includes the current language entry. Each entry carries the local
     * post ID of the translation (0 when it lives outside this site) so the
     * orchestrator can drop unpublished and noindex translations, and its
     * URL. Returns an empty array when the post has no translations, the
     * provider is inactive, or the provider owns its own hreflang output.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID to look up translations for.
     *
     * @return array<string, array{id: int, url: string}> Map of `locale => { id, url }`.
     */
    public function get_translations( int $post_id ): array;

    /**
     * All translations of a term keyed by BCP-47 locale.
     *
     * Same semantics as `get_translations()` but for category, tag, or
     * custom-taxonomy terms; `id` is the local term ID.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy slug (some providers need it).
     *
     * @return array<string, array{id: int, url: string}> Map of `locale => { id, url }`.
     */
    public function get_term_translations( int $term_id, string $taxonomy ): array;

    /**
     * Archive URLs of a post type in every language, keyed by BCP-47 locale.
     *
     * Each entry is the URL of page 1 of the post type archive in that
     * language, with `id` 0 because an archive is not a local object. An
     * empty array means the provider cannot map the archive, so the
     * orchestrator prints no hreflang there and leaves the translation
     * plugin's own links in place.
     *
     * Only languages whose archive has at least `$min_posts` published
     * posts are listed, so on page 2 and later no alternate points at a
     * page that does not exist. A provider that cannot count the posts of
     * each language returns an empty array when `$min_posts` is above 1.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     * @param int    $min_posts Posts a language's archive needs for the current page to exist.
     *
     * @return array<string, array{id: int, url: string}> Map of `locale => { id, url }`.
     */
    public function get_post_type_archive_translations( string $post_type, int $min_posts ): array;

    /**
     * Run a check in the language of one translation.
     *
     * Queries made by the check see the posts and terms of that language,
     * as the translation's own page does. A provider that filters queries
     * by the current language switches to the translation's language for
     * the check and back afterwards. A provider that cannot tell which of
     * its languages the locale is reports the check as failed.
     *
     * @since 1.0.0
     *
     * @param string   $locale BCP-47 locale of the translation, as keyed in a translations map.
     * @param callable $check  Check to run; returns whether it holds.
     *
     * @return bool What the check returns.
     */
    public function in_language( string $locale, callable $check ): bool;
}
