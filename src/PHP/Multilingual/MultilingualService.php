<?php
/**
 * Multilingual orchestrator.
 *
 * @package StatuteSeo\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual;

use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\RobotsOutput;
use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Utils\ArchiveCanonical;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Wires multilingual providers to frontend `<head>` and sitemap XML output.
 *
 * Detects the active translation plugin via {@see ProviderRegistry}, then:
 *
 *   - hooks `statute_seo_head` to emit `<link rel="alternate" hreflang="…">`;
 *   - hooks `statute_seo_sitemap_namespaces` to register `xmlns:xhtml`;
 *   - hooks `statute_seo_sitemap_url_entry` to attach per-URL alternates;
 *   - hooks `pll_rel_hreflang_attributes`, `wpml_hreflangs` and
 *     `bogo_rel_alternate_hreflang` to stop Polylang, WPML and Bogo
 *     printing a second hreflang set where ours prints.
 *
 * No-ops gracefully when no translation plugin is active.
 *
 * @since 1.0.0
 */
class MultilingualService {

    /**
     * XHTML namespace used for `xhtml:link` sitemap nodes.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const XMLNS_XHTML = 'http://www.w3.org/1999/xhtml';

    /**
     * Register WordPress hooks.
     *
     * Always-on. If no provider is active at request time, every callback
     * short-circuits — there is no setup cost beyond the `add_*()` calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'statute_seo_head', array( $this, 'output_hreflang' ), 90 );
        add_filter( 'statute_seo_sitemap_namespaces', array( $this, 'add_xhtml_namespace' ) );
        add_filter( 'statute_seo_sitemap_url_entry', array( $this, 'annotate_sitemap_entry' ), 10, 2 );
        add_filter( 'pll_rel_hreflang_attributes', array( $this, 'filter_polylang_hreflang' ) );
        add_filter( 'wpml_hreflangs', array( $this, 'filter_wpml_hreflang' ) );
        add_filter( 'bogo_rel_alternate_hreflang', array( $this, 'filter_bogo_hreflang' ) );
    }

    /**
     * Empty Polylang's head hreflang list where our own set prints.
     *
     * Polylang prints its own hreflang links in `wp_head`, so without this a
     * page carries two sets that can disagree (ours drops unpublished and
     * noindex translations, Polylang's does not). The list is emptied only
     * while our Polylang provider is the active one and the request is a
     * page we handle: a singular post, a term archive, or a post type
     * archive the provider maps to each language. Elsewhere, such as date
     * archives or a blog front page, Polylang's list is kept because we
     * print none there.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $hreflangs Polylang map of language code to URL.
     *
     * @return array<string, string>
     */
    public function filter_polylang_hreflang( $hreflangs ) {
        return $this->suppress_provider_hreflang( $hreflangs, 'polylang' );
    }

    /**
     * Empty WPML's head hreflang list where our own set prints.
     *
     * WPML prints its own hreflang links in `wp_head` and passes the list
     * through its `wpml_hreflangs` filter first, so without this a page
     * carries two sets. The same rules as for Polylang apply: the list is
     * emptied only while our WPML provider is the active one and the request
     * is a page we handle.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $hreflangs WPML map of hreflang code to URL.
     *
     * @return array<string, string>
     */
    public function filter_wpml_hreflang( $hreflangs ) {
        return $this->suppress_provider_hreflang( $hreflangs, 'wpml' );
    }

    /**
     * Empty Bogo's head hreflang list where our own set prints.
     *
     * Bogo prints its own hreflang links in `wp_head` and passes them
     * through its `bogo_rel_alternate_hreflang` filter first. On a singular
     * post its list includes draft, pending, private and scheduled
     * translations, so without this a page carries two sets that disagree.
     * Our Bogo provider maps posts only, so the list is emptied only on a
     * post we have translations for; term archives, post type archives and
     * other pages keep Bogo's list.
     *
     * @since 1.0.0
     *
     * @param array<int, array{hreflang: string, href: string}> $hreflangs Bogo list of hreflang code and URL pairs.
     *
     * @return array<int, array{hreflang: string, href: string}>
     */
    public function filter_bogo_hreflang( $hreflangs ) {
        return $this->suppress_provider_hreflang( $hreflangs, 'bogo', true );
    }

    /**
     * Empty a translation plugin's own hreflang list where ours prints.
     *
     * @since 1.0.0
     *
     * @param array<mixed> $hreflangs          The plugin's own hreflang list.
     * @param string       $provider_slug      Slug of the provider that owns the list.
     * @param bool         $needs_translations Whether to keep the plugin's list on any page our provider has no translations for.
     *
     * @return array<mixed> An empty list where ours prints, otherwise the list unchanged.
     */
    private function suppress_provider_hreflang( $hreflangs, string $provider_slug, bool $needs_translations = false ) {
        $provider = ProviderRegistry::get_active();
        if ( null === $provider || $provider_slug !== $provider->get_slug() ) {
            return $hreflangs;
        }

        $queried = $this->resolve_queried_object();
        if ( null === $queried || ( ( $needs_translations || 'post_type_archive' === $queried['type'] ) && empty( $this->fetch_translations( $provider, $queried ) ) ) ) {
            return $hreflangs;
        }

        return array();
    }

    /**
     * Emit hreflang links for the current singular post, term or post type archive.
     *
     * On page 2 and later of an archive each link points at the same page
     * of that translation, so the set matches the page's canonical. A
     * translation whose archive has fewer pages is left out, and when no
     * other language remains no link prints.
     *
     * Short-circuits when:
     *   - no provider is active;
     *   - the active provider owns its own hreflang;
     *   - the current page is `noindex`, including page 2 and later of a
     *     list when the settings noindex those pages;
     *   - the queried object cannot be resolved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function output_hreflang(): void {
        $provider = ProviderRegistry::get_active();
        if ( null === $provider || $provider->owns_hreflang() ) {
            return;
        }

        $queried = $this->resolve_queried_object();
        if ( null === $queried || RobotsOutput::is_noindex_paged() || $this->is_object_noindex( $queried['type'], $queried['id'] ) ) {
            return;
        }

        $translations = $this->public_urls( $this->existing_pages( $provider, $this->fetch_translations( $provider, $queried ), $queried ), $queried['type'] );
        if ( empty( $translations ) || ( $this->follows_page( $queried ) && ArchivePage::min_posts() > 1 && count( $translations ) < 2 ) ) {
            return;
        }
        $translations = $this->current_page_urls( $translations, $queried );

        $context = array(
            'object_id'     => $queried['id'],
            'object_type'   => $queried['type'],
            'provider_slug' => $provider->get_slug(),
        );
        if ( 'post_type_archive' === $queried['type'] ) {
            $context['post_type'] = $queried['subtype'];
        }

        /**
         * Filter the translations map before hreflang tags are rendered.
         *
         * @since 1.0.0
         *
         * @param array<string, string> $translations Map of `locale => url`.
         * @param array<string, mixed>  $context      Context: `object_id`, `object_type` (`post`, `term` or `post_type_archive`), `provider_slug`, and `post_type` on a post type archive.
         */
        $translations = apply_filters( 'statute_seo_hreflang_links', $translations, $context );

        if ( ! is_array( $translations ) || empty( $translations ) ) {
            return;
        }

        foreach ( $translations as $locale => $url ) {
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            printf(
                '<link rel="alternate" hreflang="%1$s" href="%2$s" />' . "\n",
                esc_attr( $locale ),
                esc_url( $url )
            );
        }

        $default = $this->resolve_x_default( $translations, $provider );
        if ( '' !== $default ) {
            printf(
                '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n",
                esc_url( $default )
            );
        }
    }

    /**
     * Register the `xhtml` namespace on `<urlset>` when a provider is active.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $namespaces Existing namespace map.
     *
     * @return array<string, string>
     */
    public function add_xhtml_namespace( array $namespaces ): array {
        $provider = ProviderRegistry::get_active();
        if ( null === $provider || $provider->owns_hreflang() ) {
            return $namespaces;
        }

        $namespaces['xhtml'] = self::XMLNS_XHTML;
        return $namespaces;
    }

    /**
     * Attach alternates to a sitemap URL entry.
     *
     * Routes to the right provider method based on `$context['type']`
     * (`post` or `term`), drops translations that are not public or are
     * noindex, and writes the resulting locale→url map into
     * `$entry['alternates']`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $entry   URL entry array.
     * @param array<string, mixed> $context Context: `type`, `object_id`, `taxonomy`.
     *
     * @return array<string, mixed>
     */
    public function annotate_sitemap_entry( array $entry, array $context ): array {
        $provider = ProviderRegistry::get_active();
        if ( null === $provider || $provider->owns_hreflang() ) {
            return $entry;
        }

        $type       = isset( $context['type'] ) ? (string) $context['type'] : '';
        $queried_id = isset( $context['object_id'] ) ? (int) $context['object_id'] : 0;
        if ( $queried_id <= 0 ) {
            return $entry;
        }

        $alternates = array();
        if ( 'post' === $type ) {
            $alternates = $provider->get_translations( $queried_id );
        } elseif ( 'term' === $type ) {
            $taxonomy   = isset( $context['taxonomy'] ) ? (string) $context['taxonomy'] : '';
            $alternates = $provider->get_term_translations( $queried_id, $taxonomy );
        }

        $alternates = $this->public_urls( $alternates, $type );
        if ( empty( $alternates ) ) {
            return $entry;
        }

        $entry['alternates'] = $alternates;
        return $entry;
    }

    /**
     * Resolve the currently queried object into a normalised struct.
     *
     * Returns `null` when the request isn't a singular post, a taxonomy
     * archive or a post type archive (e.g. front page, 404, search) — there
     * is nothing to emit hreflang for in those cases. `subtype` is the
     * taxonomy of a term or the post type of a post type archive, whose
     * `id` is 0.
     *
     * @since 1.0.0
     *
     * @return array{type: string, id: int, subtype: string}|null
     */
    private function resolve_queried_object(): ?array {
        if ( is_singular() ) {
            $post_id = (int) get_queried_object_id();
            if ( $post_id <= 0 ) {
                return null;
            }
            return array(
                'type'    => 'post',
                'id'      => $post_id,
                'subtype' => '',
            );
        }

        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                return array(
                    'type'    => 'term',
                    'id'      => (int) $term->term_id,
                    'subtype' => (string) $term->taxonomy,
                );
            }
        }

        // The post type comes from the query: on the WooCommerce shop the
        // queried object is the shop page, not the product post type. A shop
        // set as the front page is left out: its canonical is the home URL,
        // not the product archive the alternates would name.
        if ( is_post_type_archive() && ! is_search() && ! is_front_page() ) {
            $post_type = ArchiveCanonical::queried_post_type();
            if ( '' !== $post_type ) {
                return array(
                    'type'    => 'post_type_archive',
                    'id'      => 0,
                    'subtype' => $post_type,
                );
            }
        }

        return null;
    }

    /**
     * Fetch translations for an already-resolved queried object.
     *
     * @since 1.0.0
     *
     * @param ProviderInterface                             $provider Active provider.
     * @param array{type: string, id: int, subtype: string} $queried  Resolved object struct.
     *
     * @return array<string, array{id: int, url: string}>
     */
    private function fetch_translations( ProviderInterface $provider, array $queried ): array {
        if ( 'post' === $queried['type'] ) {
            return $provider->get_translations( $queried['id'] );
        }
        if ( 'term' === $queried['type'] ) {
            return $provider->get_term_translations( $queried['id'], $queried['subtype'] );
        }
        if ( 'post_type_archive' === $queried['type'] ) {
            return $provider->get_post_type_archive_translations( $queried['subtype'], $this->follows_page( $queried ) ? ArchivePage::min_posts() : 1 );
        }
        return array();
    }

    /**
     * Whether the alternates of the queried object follow the current page.
     *
     * Mirrors the canonical: term and post type archives point page 2 and
     * later at themselves, so each alternate is the same page of that
     * translation. The knowledge base archive lists the same categories on
     * every page and its canonical is always page 1, so its alternates stay
     * on page 1 too.
     *
     * @since 1.0.0
     *
     * @param array{type: string, id: int, subtype: string} $queried Resolved object struct.
     *
     * @return bool
     */
    private function follows_page( array $queried ): bool {
        return 'post' !== $queried['type'] && ! ( 'post_type_archive' === $queried['type'] && LicensioKb::is_kb_archive() );
    }

    /**
     * Drop term translations whose archive has no page like the current one.
     *
     * Only applies on page 2 and later of a term archive. The queried term
     * itself is kept. A translation without a local term ID, such as one on
     * another site of a network, cannot be checked and is dropped. Post type
     * archives are checked by the provider, which counts each language's
     * posts. Each translation is checked in its own language.
     *
     * @since 1.0.0
     *
     * @param ProviderInterface                             $provider     Active provider.
     * @param array<string, array{id: int, url: string}>    $translations Map of `locale => { id, url }`.
     * @param array{type: string, id: int, subtype: string} $queried      Resolved object struct.
     *
     * @return array<string, array{id: int, url: string}> The translations whose current page exists.
     */
    private function existing_pages( ProviderInterface $provider, array $translations, array $queried ): array {
        if ( 'term' !== $queried['type'] || ArchivePage::min_posts() < 2 ) {
            return $translations;
        }

        return array_filter(
            $translations,
            static function ( array $translation, string $locale ) use ( $provider, $queried ): bool {
                return $translation['id'] === $queried['id']
                    || ( $translation['id'] > 0 && $provider->in_language(
                        $locale,
                        static function () use ( $translation, $queried ): bool {
                            return ArchivePage::term_page_exists( $translation['id'], $queried['subtype'] );
                        }
                    ) );
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Point archive alternates at the page of the archive being viewed.
     *
     * @since 1.0.0
     *
     * @param array<string, string>                         $urls    Map of `locale => url` of page 1.
     * @param array{type: string, id: int, subtype: string} $queried Resolved object struct.
     *
     * @return array<string, string> Map of `locale => url` of the current page.
     */
    private function current_page_urls( array $urls, array $queried ): array {
        return $this->follows_page( $queried ) ? array_map( array( ArchiveCanonical::class, 'paged' ), $urls ) : $urls;
    }

    /**
     * Resolve the `x-default` URL for the current translations map.
     *
     * Preference order:
     *   1. The URL matching `$provider->get_default_language()`.
     *   2. The URL matching the language code only (e.g. `en` matches `en-US`).
     *   3. The first translation in the map (deterministic fallback).
     *
     * @since 1.0.0
     *
     * @param array<string, string> $translations Filtered translations map.
     * @param ProviderInterface     $provider     Active provider.
     *
     * @return string Resolved URL or empty string when none matched.
     */
    private function resolve_x_default( array $translations, ProviderInterface $provider ): string {
        $default_locale = $provider->get_default_language();

        if ( isset( $translations[ $default_locale ] ) ) {
            return (string) $translations[ $default_locale ];
        }

        $short = strtolower( strtok( $default_locale, '-' ) );
        foreach ( $translations as $locale => $url ) {
            if ( strtolower( strtok( (string) $locale, '-' ) ) === $short ) {
                return (string) $url;
            }
        }

        return (string) reset( $translations );
    }

    /**
     * Reduce a provider map to the URLs that may be advertised.
     *
     * Drops a translation whose local object is not publicly viewable (draft,
     * pending, future or private posts) or is marked noindex, so hreflang and
     * sitemap alternates never point at a 404 or an excluded page. Terms have
     * no publish status, so only the noindex check applies to them. Entries
     * without a local object ID (translations on another site) are kept.
     *
     * @since 1.0.0
     *
     * @param array<string, array{id: int, url: string}> $translations Provider map.
     * @param string                                     $type         Object type: `post` or `term`.
     *
     * @return array<string, string> Map of `locale => url`.
     */
    private function public_urls( array $translations, string $type ): array {
        $urls = array();
        foreach ( $translations as $locale => $translation ) {
            $id = $translation['id'];
            if ( $id > 0 && ( $this->is_object_noindex( $type, $id ) || ( 'post' === $type && ! is_post_publicly_viewable( $id ) ) ) ) {
                continue;
            }
            $urls[ $locale ] = $translation['url'];
        }

        return $urls;
    }

    /**
     * Whether a post or term is marked noindex.
     *
     * A post type archive has no robots setting of its own, so it is never
     * noindex here.
     *
     * @since 1.0.0
     *
     * @param string $type Object type: `post`, `term` or `post_type_archive`.
     * @param int    $id   Object ID.
     *
     * @return bool
     */
    private function is_object_noindex( string $type, int $id ): bool {
        if ( 'post' === $type ) {
            $robots = get_post_meta( $id, RobotsDirectives::META_KEY, true );
        } elseif ( 'term' === $type ) {
            $robots = get_term_meta( $id, RobotsDirectives::META_KEY, true );
        } else {
            return false;
        }

        return RobotsDirectives::has( $robots, 'noindex' );
    }
}
