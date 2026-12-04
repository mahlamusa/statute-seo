<?php
/**
 * Assets of the universal SEO drawer.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Audit\Criteria\SeoTitleLength;
use StatuteSeo\Services\DrawerAccess;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Services\SiteWideAccess;
use StatuteSeo\Settings;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\AssetVersion;
use StatuteSeo\Writing\ImageHouseStyle;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the universal SEO drawer Vue app, its styles and its data.
 *
 * The core admin screens and the Licensio Knowledge Base apps load the same
 * drawer; each caller decides on which screens it loads.
 *
 * @since 1.0.0
 */
class DrawerAssets {

    /**
     * Stylesheet enqueuer for built entries.
     *
     * @since 1.0.0
     *
     * @var AdminStyles
     */
    private $styles;

    /**
     * Create the drawer loader.
     *
     * @since 1.0.0
     *
     * @param AdminStyles $styles Stylesheet enqueuer for built entries.
     */
    public function __construct( AdminStyles $styles ) {
        $this->styles = $styles;
    }

    /**
     * Enqueue the universal SEO drawer Vue app, its styles and its data.
     *
     * Loads on any screen without checking where it is; callers gate it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function enqueue(): void {
        $script_path = STATUTE_SEO_DIR . '/assets/dist/js/statute-seo-drawer.min.js';
        if ( ! file_exists( $script_path ) ) {
            return;
        }

        // The block editor fires both enqueue_block_editor_assets and
        // admin_enqueue_scripts on one screen; enqueue the drawer once so its
        // inline styles and localized data are not printed twice.
        if ( wp_script_is( 'statute-seo-drawer', 'enqueued' ) ) {
            return;
        }

        // Vite extracts the drawer's <style> blocks into `main.min.css` and the
        // styles of shared components (the credits dialog, tool panels) into
        // chunk CSS files listed in the manifest. We do NOT enqueue the shared
        // `_plugin-vue_export-helper.min.css` here — it carries ant-design-vue's
        // global reset (`html { font-family: sans-serif }`, `* { box-sizing:
        // border-box }`, etc.) that breaks WP admin styles wherever it's loaded.
        $css_deps = $this->styles->enqueue_entry( 'js/statute-seo-drawer.min.js', array(), array( AdminStyles::SHARED_RESET_CSS ) );

        if ( $css_deps ) {
            // Style-only handle that prints the drawer's inline styles after
            // its CSS files.
            wp_register_style( 'statute-seo-drawer', false, $css_deps, STATUTE_SEO_VERSION );
            wp_enqueue_style( 'statute-seo-drawer' );
            wp_add_inline_style( 'statute-seo-drawer', AdminFonts::css() );
            // Chip CSS renders on every screen where ScoreChipRenderer emits
            // markup: post list, term list, user list, user-edit / profile,
            // plus the dashboard "Pages by score" rows that reuse the same
            // class names. Without this the chip falls back to browser
            // defaults — spans render inline with no gap or padding.
            wp_add_inline_style( 'statute-seo-drawer', $this->list_chip_styles() );
        }

        // Make the WordPress media library (window.wp.media) available so the
        // drawer's Social tab image picker can open it on click.
        wp_enqueue_media();

        wp_enqueue_script(
            'statute-seo-drawer',
            STATUTE_SEO_URL . 'assets/dist/js/statute-seo-drawer.min.js',
            array( 'wp-i18n' ),
            AssetVersion::of( 'assets/dist/js/statute-seo-drawer.min.js' ),
            true
        );

        wp_set_script_translations(
            'statute-seo-drawer',
            'statute-seo',
            STATUTE_SEO_DIR . '/languages'
        );

        $post_types = TrackedPostTypes::get();

        $taxonomies = get_taxonomies( array( 'public' => true ), 'names' );

        $schema_options = array(
            array(
                'label' => __( 'None', 'statute-seo' ),
                'value' => '',
            ),
            array(
                'label' => 'Article',
                'value' => 'Article',
            ),
            array(
                'label' => 'NewsArticle',
                'value' => 'NewsArticle',
            ),
            array(
                'label' => 'BlogPosting',
                'value' => 'BlogPosting',
            ),
            array(
                'label' => 'Product',
                'value' => 'Product',
            ),
            array(
                'label' => 'FAQPage',
                'value' => 'FAQPage',
            ),
            array(
                'label' => 'HowTo',
                'value' => 'HowTo',
            ),
            array(
                'label' => 'Recipe',
                'value' => 'Recipe',
            ),
            array(
                'label' => 'Event',
                'value' => 'Event',
            ),
            array(
                'label' => 'LocalBusiness',
                'value' => 'LocalBusiness',
            ),
            array(
                'label' => 'Person',
                'value' => 'Person',
            ),
            array(
                'label' => 'Organization',
                'value' => 'Organization',
            ),
            array(
                'label' => 'WebPage',
                'value' => 'WebPage',
            ),
        );

        wp_localize_script(
            'statute-seo-drawer',
            'statuteSeoDrawer',
            array(
                'restUrl'           => rest_url( 'statute-seo/v1/' ),
                'mediaUrl'          => rest_url( 'wp/v2/media' ),
                'nonce'             => wp_create_nonce( 'wp_rest' ),
                'allowedPostTypes'  => array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) ),
                'allowedTaxonomies' => array_values( $taxonomies ),
                'titleMin'          => SeoTitleLength::MIN_LENGTH,
                'titleMax'          => SeoTitleLength::MAX_LENGTH,
                'descriptionMax'    => 160,
                'schemaTypeOptions' => $schema_options,
                'homeUrl'           => home_url( '/' ),
                'siteName'          => get_bloginfo( 'name', 'display' ),
                'tagline'           => get_bloginfo( 'description', 'display' ),
                'separator'         => (string) Settings::get( 'titles', 'title_separator', '-' ),
                'cloud'             => CloudScriptData::get(),
                // The redirect routes need manage_options, so editors do not get the drawer's Redirects card.
                'canRedirect'       => ModuleRegistry::is_enabled( 'redirections' ) && SiteWideAccess::can_manage(),
                // The Write tab needs the module and the same capability the writing routes check.
                'canWrite'          => ModuleRegistry::is_enabled( 'content-writer' ) && DrawerAccess::can_optimize(),
                // The block editor score chip opens the drawer, whose post routes need this.
                'canOptimize'       => DrawerAccess::can_optimize(),
                'canUploadFiles'    => current_user_can( 'upload_files' ),
                // The AI image tools start from the house style, which editors may not read from the settings.
                'imageStyle'        => ( new ImageHouseStyle() )->style(),
                'i18n'              => array(
                    'SEO settings'                       => __( 'SEO settings', 'statute-seo' ),
                    'General'                            => __( 'General', 'statute-seo' ),
                    'Social'                             => __( 'Social', 'statute-seo' ),
                    'Advanced'                           => __( 'Advanced', 'statute-seo' ),
                    'Schema'                             => __( 'Schema', 'statute-seo' ),
                    'AI'                                 => __( 'AI', 'statute-seo' ),
                    'Save'                               => __( 'Save', 'statute-seo' ),
                    'Close'                              => __( 'Close', 'statute-seo' ),
                    'Edit SEO'                           => __( 'Edit SEO', 'statute-seo' ),
                    'Post'                               => __( 'Post', 'statute-seo' ),
                    'Term'                               => __( 'Term', 'statute-seo' ),
                    'User'                               => __( 'User', 'statute-seo' ),
                    'SEO Title'                          => __( 'SEO Title', 'statute-seo' ),
                    'Meta Description'                   => __( 'Meta Description', 'statute-seo' ),
                    'Focus Keywords'                     => __( 'Focus Keywords', 'statute-seo' ),
                    'Facebook'                           => __( 'Facebook', 'statute-seo' ),
                    'Twitter'                            => __( 'Twitter', 'statute-seo' ),
                    'OG Title'                           => __( 'OG Title', 'statute-seo' ),
                    'OG Description'                     => __( 'OG Description', 'statute-seo' ),
                    'OG Image URL'                       => __( 'OG Image URL', 'statute-seo' ),
                    'Twitter Title'                      => __( 'Twitter Title', 'statute-seo' ),
                    'Twitter Description'                => __( 'Twitter Description', 'statute-seo' ),
                    'Twitter Image URL'                  => __( 'Twitter Image URL', 'statute-seo' ),
                    'Canonical URL'                      => __( 'Canonical URL', 'statute-seo' ),
                    'Defaults to permalink'              => __( 'Defaults to permalink', 'statute-seo' ),
                    'noindex — hide from search engines' => __( 'noindex — hide from search engines', 'statute-seo' ),
                    'nofollow — don\'t follow links on this page' => __( 'nofollow — don\'t follow links on this page', 'statute-seo' ),
                    'This page will not appear in search results.' => __( 'This page will not appear in search results.', 'statute-seo' ),
                    'Mark as pillar content'             => __( 'Mark as pillar content', 'statute-seo' ),
                    'Schema Type'                        => __( 'Schema Type', 'statute-seo' ),
                    'JSON-LD Preview'                    => __( 'JSON-LD Preview', 'statute-seo' ),
                    'Generate SEO copy'                  => __( 'Generate SEO copy', 'statute-seo' ),
                    'Apply to fields'                    => __( 'Apply to fields', 'statute-seo' ),
                    'Please enter a valid URL.'          => __( 'Please enter a valid URL.', 'statute-seo' ),
                    'SEO data saved'                     => __( 'SEO data saved', 'statute-seo' ),
                ),
            )
        );
    }

    /**
     * Return inline CSS for the post-list SEO Score chip, the SEO Desc missing state and the SEO column widths.
     *
     * The score chip wraps its label under the score so it stays inside its
     * column. On desktop, a list table that shows the SEO columns narrows
     * Author, Categories, Tags and Date to make room for them. From 1200px
     * wide the table sizes its columns to their content, so no column is
     * narrower than its longest word and the SEO columns keep a minimum
     * width. Narrower screens keep the fixed layout so the table never
     * scrolls sideways, and phones keep the WordPress stacked rows.
     *
     * Kept inline because the chip markup is server-rendered in
     * {@see \StatuteSeo\Admin\PostListTableColumns::render_score()} and the
     * rule set is tiny; an extra HTTP request would dwarf the payload.
     *
     * @since 1.0.0
     *
     * @return string Minified CSS.
     */
    private function list_chip_styles(): string {
        return <<<'CSS'
.statute-seo-score-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 10px 3px 5px;
    margin: 0;
    border: 1px solid transparent;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    vertical-align: middle;
    background: transparent;
    cursor: pointer;
    text-decoration: none;
    box-sizing: border-box;
    transition: transform 0.1s ease, box-shadow 0.1s ease;
}
button.statute-seo-score-chip:hover {
    transform: translateY(-1px);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
}
button.statute-seo-score-chip:focus-visible {
    outline: 2px solid #2271b1;
    outline-offset: 2px;
}
.statute-seo-score-chip__ring {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 18px;
    width: 18px;
    height: 18px;
    line-height: 0;
}
.statute-seo-score-chip__ring svg {
    display: block;
    width: 16px;
    height: 16px;
    overflow: visible;
}
.statute-seo-score-chip__num {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: -0.02em;
    min-width: 1.5em;
    text-align: right;
    font-variant-numeric: tabular-nums;
}
.statute-seo-score-chip__lbl {
    font-size: 11.5px;
    font-weight: 500;
    opacity: 0.92;
}
.statute-seo-list-missing {
    color: #b32d2e;
    font-weight: 600;
}
.statute-seo-list-fallback {
    color: #646970;
    font-style: italic;
}
td.column-statute_seo_score .statute-seo-score-chip {
    flex-wrap: wrap;
    justify-content: center;
    max-width: 100%;
}
@media screen and (min-width: 783px) {
    .wp-list-table.fixed .column-statute_seo_score {
        width: 6.5em;
    }
    .wp-list-table.fixed:has(th.column-statute_seo_score:not(.hidden)) .column-author {
        width: 8%;
    }
    .wp-list-table.fixed:has(th.column-statute_seo_score:not(.hidden)) .column-categories,
    .wp-list-table.fixed:has(th.column-statute_seo_score:not(.hidden)) .column-tags,
    .wp-list-table.fixed:has(th.column-statute_seo_score:not(.hidden)) .column-date {
        width: 9%;
    }
}
@media screen and (min-width: 1200px) {
    .wp-list-table.fixed:has(th.column-statute_seo_score:not(.hidden)) {
        table-layout: auto;
    }
    .wp-list-table.fixed:has(th.column-statute_seo_score:not(.hidden)) .column-title {
        width: 18%;
    }
    .wp-list-table.fixed .column-statute_seo_details {
        width: 7em;
    }
    .wp-list-table.fixed .column-statute_seo_title {
        width: 8em;
    }
    .wp-list-table.fixed .column-statute_seo_desc {
        width: 10em;
    }
    .wp-list-table.fixed .column-statute_seo_links {
        width: 4.5em;
    }
}
CSS;
    }
}
