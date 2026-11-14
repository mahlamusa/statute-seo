<?php
/**
 * Loads the docs folder into the Licensio Knowledge Base
 *
 * @since 1.0.0
 *
 * @package StatuteSEO\Docs
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Loads the docs folder into the Knowledge Base
 *
 * @since 1.0.0
 */
class Statute_Docs_Loader {

    /**
     * Meta key holding the docs path an article or image was loaded from.
     *
     * @since 1.0.0
     */
    const SOURCE_META = '_statute_docs_source';

    /**
     * Meta key holding the hash of what was last loaded.
     *
     * @since 1.0.0
     */
    const HASH_META = '_statute_docs_hash';

    /**
     * Absolute path of the docs folder, with a trailing slash.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $root;

    /**
     * Report changes without writing.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private $dry_run;

    /**
     * Created / updated / skipped counts per kind.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, int>>
     */
    private $counts = array();

    /**
     * Problems found while loading.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private $warnings = array();

    /**
     * Category term IDs by slug.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private $categories = array();

    /**
     * Uploaded images by file name: array( 'id' => int, 'url' => string ).
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>
     */
    private $images = array();

    /**
     * Article permalinks by docs-relative path.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private $permalinks = array();

    /**
     * Constructor
     *
     * @since 1.0.0
     *
     * @param string $root    The docs folder.
     * @param bool   $dry_run Report without writing.
     */
    public function __construct( $root, $dry_run ) {
        $this->root    = trailingslashit( $root );
        $this->dry_run = $dry_run;
    }

    /**
     * Run the load
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function run() {
        $this->load_categories();

        $articles = $this->read_articles();

        foreach ( $articles as $path => &$article ) {
            $this->permalinks[ $path ] = $this->ensure_article( $article );
        }

        unset( $article );

        foreach ( $articles as $path => $article ) {
            $this->update_article( $path, $article );
        }

        $this->report( count( $articles ) );
    }

    /**
     * Create or update the categories from _categories.json
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function load_categories() {
        $file = $this->root . '_categories.json';
        $list = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

        if ( ! is_array( $list ) ) {
            WP_CLI::error( 'Missing or invalid _categories.json in ' . $this->root );
        }

        $taxonomy = Licensio_KB_Post_Types::TAXONOMY_CATEGORY;

        foreach ( $list as $category ) {
            $slug     = sanitize_title( $category['slug'] );
            $existing = get_term_by( 'slug', $slug, $taxonomy );
            $order    = (int) $category['order'] * Licensio_KB_Term_Meta::ORDER_STEP;

            if ( $this->dry_run ) {
                $changed = ! $existing
                    || $existing->name !== $category['title']
                    || $existing->description !== $category['description']
                    || (int) get_term_meta( $existing->term_id, Licensio_KB_Term_Meta::META_ORDER, true ) !== $order;

                $this->count( 'categories', $existing ? ( $changed ? 'updated' : 'skipped' ) : 'created' );
                $this->categories[ $slug ] = $existing ? (int) $existing->term_id : 0;
                continue;
            }

            if ( ! $existing ) {
                $result = wp_insert_term(
                    $category['title'],
                    $taxonomy,
                    array(
                        'slug'        => $slug,
                        'description' => $category['description'],
                    )
                );

                if ( is_wp_error( $result ) ) {
                    $this->warnings[] = 'Category ' . $slug . ': ' . $result->get_error_message();
                    continue;
                }

                $term_id = (int) $result['term_id'];
                $state   = 'created';
            } else {
                $term_id = (int) $existing->term_id;
                $state   = 'skipped';

                if ( $existing->name !== $category['title'] || $existing->description !== $category['description'] ) {
                    wp_update_term(
                        $term_id,
                        $taxonomy,
                        array(
                            'name'        => $category['title'],
                            'description' => $category['description'],
                        )
                    );
                    $state = 'updated';
                }
            }

            if ( (int) get_term_meta( $term_id, Licensio_KB_Term_Meta::META_ORDER, true ) !== $order ) {
                update_term_meta( $term_id, Licensio_KB_Term_Meta::META_ORDER, $order );
                $state = 'created' === $state ? $state : 'updated';
            }

            if ( ! empty( $category['icon'] ) && function_exists( 'sst_icon' ) && ! $this->has_icon( $term_id ) ) {
                $svg = sst_icon( $category['icon'], 21 );

                if ( '' !== $svg ) {
                    update_term_meta( $term_id, Licensio_KB_Term_Meta::META_ICON_SVG, $svg );
                    $state = 'created' === $state ? $state : 'updated';
                }
            }

            $this->categories[ $slug ] = $term_id;
            $this->count( 'categories', $state );
        }
    }

    /**
     * Whether a category already has an icon of any kind
     *
     * Icons set by the theme or by hand are kept.
     *
     * @since 1.0.0
     *
     * @param int $term_id The term ID.
     *
     * @return bool True when an icon is set.
     */
    private function has_icon( $term_id ) {
        foreach ( array( Licensio_KB_Term_Meta::META_ICON_SVG, Licensio_KB_Term_Meta::META_ICON_DATA, Licensio_KB_Term_Meta::META_ICON_ID, Licensio_KB_Term_Meta::META_ICON ) as $key ) {
            if ( ! empty( get_term_meta( $term_id, $key, true ) ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Read every article in the category folders
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> Articles by docs-relative path.
     */
    private function read_articles() {
        $articles = array();
        $files    = glob( $this->root . '*/*.md' );

        sort( $files );

        foreach ( $files as $file ) {
            $path   = substr( $file, strlen( $this->root ) );
            $folder = dirname( $path );

            if ( '_' === $folder[0] || 'bin' === $folder ) {
                continue;
            }

            list( $meta, $body ) = Statute_Docs_Front_Matter::parse( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

            foreach ( array( 'title', 'slug', 'category' ) as $required ) {
                if ( empty( $meta[ $required ] ) ) {
                    $this->warnings[] = $path . ': missing ' . $required . '; skipped.';
                    continue 2;
                }
            }

            if ( ! isset( $this->categories[ $meta['category'] ] ) ) {
                $this->warnings[] = $path . ': unknown category ' . $meta['category'] . '; skipped.';
                continue;
            }

            $meta['body']      = $body;
            $articles[ $path ] = $meta;
        }

        return $articles;
    }

    /**
     * Find an article by slug, creating an empty one when missing
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $article The article front matter.
     *
     * @return string The article permalink.
     */
    private function ensure_article( array &$article ) {
        $existing = get_posts(
            array(
                'post_type'        => Licensio_KB_Post_Types::POST_TYPE,
                'name'             => $article['slug'],
                'post_status'      => 'any',
                'numberposts'      => 1,
                'suppress_filters' => true,
            )
        );

        if ( $existing ) {
            $article['id']  = (int) $existing[0]->ID;
            $article['new'] = false;

            return get_permalink( $article['id'] );
        }

        $article['new'] = true;

        if ( $this->dry_run ) {
            $article['id'] = 0;

            return home_url( user_trailingslashit( 'docs/' . $article['slug'] ) );
        }

        $post_id = wp_insert_post(
            array(
                'post_type'   => Licensio_KB_Post_Types::POST_TYPE,
                'post_status' => 'publish',
                'post_title'  => $article['title'],
                'post_name'   => $article['slug'],
            ),
            true
        );

        if ( is_wp_error( $post_id ) ) {
            WP_CLI::error( $article['slug'] . ': ' . $post_id->get_error_message() );
        }

        $article['id'] = (int) $post_id;

        return get_permalink( $post_id );
    }

    /**
     * Write an article's content, excerpt, terms and order
     *
     * @since 1.0.0
     *
     * @param string               $path    Docs-relative path.
     * @param array<string, mixed> $article The article.
     *
     * @return void
     */
    private function update_article( $path, array $article ) {
        $folder  = dirname( $path );
        $content = Statute_Docs_Markdown::to_blocks(
            $article['body'],
            function ( $kind, $url ) use ( $folder, $path ) {
                return $this->resolve( $kind, $url, $folder, $path );
            }
        );

        $category = $this->categories[ $article['category'] ];
        $tags     = isset( $article['tags'] ) ? (array) $article['tags'] : array();
        $order    = isset( $article['order'] ) ? (int) $article['order'] : 0;
        $excerpt  = isset( $article['excerpt'] ) ? (string) $article['excerpt'] : '';
        $hash     = md5( wp_json_encode( array( $article['title'], $excerpt, $content, $order, $article['category'], $tags ) ) );
        $state    = $article['new'] ? 'created' : 'updated';

        if ( ! $article['new'] && get_post_meta( $article['id'], self::HASH_META, true ) === $hash ) {
            $this->count( 'articles', 'skipped' );
            return;
        }

        $this->count( 'articles', $state );

        if ( $this->dry_run ) {
            return;
        }

        $result = wp_update_post(
            wp_slash(
                array(
                    'ID'           => $article['id'],
                    'post_title'   => $article['title'],
                    'post_name'    => $article['slug'],
                    'post_excerpt' => $excerpt,
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'menu_order'   => $order,
                )
            ),
            true
        );

        if ( is_wp_error( $result ) ) {
            $this->warnings[] = $path . ': ' . $result->get_error_message();
            return;
        }

        wp_set_object_terms( $article['id'], array( $category ), Licensio_KB_Post_Types::TAXONOMY_CATEGORY );
        wp_set_object_terms( $article['id'], $this->tag_ids( $tags, $path ), Licensio_KB_Post_Types::TAXONOMY_TAG );

        update_post_meta( $article['id'], Licensio_KB_Article_Order::meta_key( $category ), $order * Licensio_KB_Article_Order::STEP );
        update_post_meta( $article['id'], self::SOURCE_META, $path );
        update_post_meta( $article['id'], self::HASH_META, $hash );
    }

    /**
     * Find or create tag terms
     *
     * @since 1.0.0
     *
     * @param string[] $tags Tag slugs.
     * @param string   $path Docs-relative path, for warnings.
     *
     * @return int[] Term IDs.
     */
    private function tag_ids( array $tags, $path ) {
        $names = self::tag_names();
        $ids   = array();

        foreach ( $tags as $slug ) {
            $slug = sanitize_title( $slug );

            if ( ! isset( $names[ $slug ] ) ) {
                $this->warnings[] = $path . ': tag ' . $slug . ' is not in the controlled list.';
            }

            $term = get_term_by( 'slug', $slug, Licensio_KB_Post_Types::TAXONOMY_TAG );

            if ( $term ) {
                $ids[] = (int) $term->term_id;
                $this->count( 'tags', 'skipped' );
                continue;
            }

            $result = wp_insert_term( isset( $names[ $slug ] ) ? $names[ $slug ] : $slug, Licensio_KB_Post_Types::TAXONOMY_TAG, array( 'slug' => $slug ) );

            if ( is_wp_error( $result ) ) {
                $this->warnings[] = 'Tag ' . $slug . ': ' . $result->get_error_message();
                continue;
            }

            $ids[] = (int) $result['term_id'];
            $this->count( 'tags', 'created' );
        }

        return $ids;
    }

    /**
     * Resolve a link or image target from an article
     *
     * Relative .md links become article permalinks (keeping any #anchor);
     * _media images are uploaded once and become attachment URLs. Anything
     * else is returned as written.
     *
     * @since 1.0.0
     *
     * @param string $kind   'link' or 'image'.
     * @param string $url    The target as written.
     * @param string $folder The article's folder.
     * @param string $path   The article's docs-relative path, for warnings.
     *
     * @return array{url: string, id: int} The resolved target.
     */
    private function resolve( $kind, $url, $folder, $path ) {
        if ( preg_match( '#^([a-z]+:|//|\#)#i', $url ) ) {
            return array(
                'url' => $url,
                'id'  => 0,
            );
        }

        $anchor = '';
        $target = $url;

        if ( false !== strpos( $url, '#' ) ) {
            list( $target, $anchor ) = explode( '#', $url, 2 );
            $anchor                  = '#' . $anchor;
        }

        $relative = $this->normalise( $folder . '/' . $target );

        if ( 'image' === $kind || 0 === strpos( $relative, '_media/' ) ) {
            $image = $this->image( $relative, $path );

            return array(
                'url' => $image['url'],
                'id'  => $image['id'],
            );
        }

        if ( isset( $this->permalinks[ $relative ] ) ) {
            return array(
                'url' => $this->permalinks[ $relative ] . $anchor,
                'id'  => 0,
            );
        }

        $this->warnings[] = $path . ': link target ' . $url . ' not found.';

        return array(
            'url' => $url,
            'id'  => 0,
        );
    }

    /**
     * Resolve ./ and ../ in a docs-relative path
     *
     * @since 1.0.0
     *
     * @param string $path The path.
     *
     * @return string The normalised path.
     */
    private function normalise( $path ) {
        $parts = array();

        foreach ( explode( '/', $path ) as $part ) {
            if ( '' === $part || '.' === $part ) {
                continue;
            }

            if ( '..' === $part ) {
                array_pop( $parts );
                continue;
            }

            $parts[] = $part;
        }

        return implode( '/', $parts );
    }

    /**
     * Upload a _media image once, keyed by its file name
     *
     * A changed file replaces the stored copy in place, so its URL stays the same.
     *
     * @since 1.0.0
     *
     * @param string $relative Docs-relative path of the image.
     * @param string $path     The article's docs-relative path, for warnings.
     *
     * @return array{url: string, id: int} Attachment URL and ID.
     */
    private function image( $relative, $path ) {
        $name = basename( $relative );

        if ( isset( $this->images[ $name ] ) ) {
            return $this->images[ $name ];
        }

        $file = $this->root . $relative;

        if ( ! is_readable( $file ) ) {
            $this->warnings[] = $path . ': image ' . $relative . ' not found.';

            return array(
                'url' => $relative,
                'id'  => 0,
            );
        }

        $hash     = md5_file( $file );
        $existing = get_posts(
            array(
                'post_type'        => 'attachment',
                'post_status'      => 'inherit',
                'numberposts'      => 1,
                'fields'           => 'ids',
                'meta_key'         => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'       => $name, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'suppress_filters' => true,
            )
        );

        if ( $existing ) {
            $id = (int) $existing[0];

            if ( get_post_meta( $id, self::HASH_META, true ) === $hash ) {
                $this->count( 'images', 'skipped' );
            } else {
                $this->count( 'images', 'updated' );

                if ( ! $this->dry_run ) {
                    copy( $file, get_attached_file( $id ) );
                    wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, get_attached_file( $id ) ) );
                    update_post_meta( $id, self::HASH_META, $hash );
                }
            }

            $this->images[ $name ] = array(
                'url' => (string) wp_get_attachment_url( $id ),
                'id'  => $id,
            );

            return $this->images[ $name ];
        }

        $this->count( 'images', 'created' );

        if ( $this->dry_run ) {
            $this->images[ $name ] = array(
                'url' => $relative,
                'id'  => 0,
            );

            return $this->images[ $name ];
        }

        $tmp = wp_tempnam( $name );
        copy( $file, $tmp );

        $id = media_handle_sideload(
            array(
                'name'     => $name,
                'tmp_name' => $tmp,
            ),
            0,
            ucfirst( str_replace( '-', ' ', preg_replace( '/^.*--\d+-|\.png$/', '', $name ) ) )
        );

        if ( is_wp_error( $id ) ) {
            wp_delete_file( $tmp );
            $this->warnings[] = $relative . ': ' . $id->get_error_message();

            return array(
                'url' => $relative,
                'id'  => 0,
            );
        }

        update_post_meta( $id, self::SOURCE_META, $name );
        update_post_meta( $id, self::HASH_META, $hash );

        $this->images[ $name ] = array(
            'url' => (string) wp_get_attachment_url( $id ),
            'id'  => (int) $id,
        );

        return $this->images[ $name ];
    }

    /**
     * Count one result
     *
     * @since 1.0.0
     *
     * @param string $kind  categories, tags, articles or images.
     * @param string $state created, updated or skipped.
     *
     * @return void
     */
    private function count( $kind, $state ) {
        if ( ! isset( $this->counts[ $kind ] ) ) {
            $this->counts[ $kind ] = array(
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
            );
        }

        ++$this->counts[ $kind ][ $state ];
    }

    /**
     * Print the summary
     *
     * Tags are counted once per article that uses them, so their "skipped"
     * count is a number of uses rather than of terms.
     *
     * @since 1.0.0
     *
     * @param int $total Number of articles read.
     *
     * @return void
     */
    private function report( $total ) {
        WP_CLI::log( sprintf( '%d articles read from %s%s', $total, $this->root, $this->dry_run ? ' (dry run)' : '' ) );

        foreach ( $this->counts as $kind => $counts ) {
            WP_CLI::log( sprintf( '%-10s created %3d  updated %3d  skipped %3d', $kind, $counts['created'], $counts['updated'], $counts['skipped'] ) );
        }

        foreach ( array_unique( $this->warnings ) as $warning ) {
            WP_CLI::warning( $warning );
        }

        WP_CLI::success( 'Docs loaded.' );
    }

    /**
     * Display names for the controlled tag slugs.
     *
     * @since 1.0.0
     *
     * @return array<string, string> Tag slug => name.
     */
    private static function tag_names() {
        return array(
            'setup'            => 'Setup',
            'settings'         => 'Settings',
            'modules'          => 'Modules',
            'dashboard'        => 'Dashboard',
            'site-audit'       => 'Site audit',
            'editor'           => 'Editor',
            'seo-score'        => 'SEO score',
            'keywords'         => 'Keywords',
            'titles'           => 'Titles',
            'meta-description' => 'Meta description',
            'schema'           => 'Schema',
            'social'           => 'Social',
            'breadcrumbs'      => 'Breadcrumbs',
            'robots'           => 'Robots',
            'sitemap'          => 'Sitemap',
            'indexnow'         => 'IndexNow',
            'llms-txt'         => 'llms.txt',
            'redirects'        => 'Redirects',
            '404'              => '404 errors',
            'broken-links'     => 'Broken links',
            'ai'               => 'AI',
            'credits'          => 'Credits',
            'bulk'             => 'Bulk editing',
            'media'            => 'Media',
            'readability'      => 'Readability',
            'search-console'   => 'Search Console',
            'rank-tracking'    => 'Rank tracking',
            'woocommerce'      => 'WooCommerce',
            'local-seo'        => 'Local SEO',
            'multilingual'     => 'Multilingual',
            'migration'        => 'Migration',
            'email-reports'    => 'Email reports',
            'permissions'      => 'Permissions',
            'performance'      => 'Performance',
            'hooks'            => 'Hooks',
            'troubleshooting'  => 'Troubleshooting',
            'content-ai'       => 'Content AI',
            'privacy'          => 'Privacy',
        );
    }
}
