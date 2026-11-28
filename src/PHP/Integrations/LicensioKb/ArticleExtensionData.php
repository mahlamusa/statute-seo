<?php
/**
 * SEO cell data of the Licensio Knowledge Base Articles app.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Admin\PostSeoColumnValues;
use StatuteSeo\Services\DrawerAccess;
use StatuteSeo\Utils\ScoreBands;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Fills the SEO columns' data of one page of KB articles.
 *
 * Runs on KB's batch filter, once per page, and works out only the SEO
 * columns the user shows. The values come from the same sources as the
 * Posts list columns, and the post meta of the whole page is read in one
 * query (none when KB's list query already read it), so there are no
 * per-row queries.
 *
 * Every cell has a `text` that KB shows when the Statute SEO script did not
 * load. The score cell also carries the score band and whether the user may
 * open the SEO drawer for the article, which on the Posts list is whether
 * they may edit it. The SEO Details cell carries the same score, so the
 * script fills both from one lazy score answer when the article has none
 * yet. A description cell says whether the article has no meta
 * description of its own, with the Missing and fallback lines to show.
 *
 * @since 1.0.0
 */
final class ArticleExtensionData {

    /**
     * Shown for a value that is missing.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NONE = '—';

    /**
     * Values of the SEO list columns.
     *
     * @since 1.0.0
     *
     * @var PostSeoColumnValues
     */
    private $values;

    /**
     * Create the data provider.
     *
     * @since 1.0.0
     *
     * @param PostSeoColumnValues $values Values of the SEO list columns.
     */
    public function __construct( PostSeoColumnValues $values ) {
        $this->values = $values;
    }

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'licensio_kb_article_extension_data_batch', array( $this, 'fill' ), 10, 3 );
    }

    /**
     * Add the SEO cells of a page of articles to KB's extension data.
     *
     * @since 1.0.0
     *
     * @param mixed     $data  Article ID to column key to data, as other plugins filled it.
     * @param WP_Post[] $posts The page of articles.
     * @param string[]  $keys  The extension column keys the user shows.
     *
     * @return mixed The data with the SEO cells added, or as given when no SEO column is shown.
     */
    public function fill( $data, $posts, $keys ) {
        $keys  = array_values( array_intersect( ArticleColumns::KEYS, (array) $keys ) );
        $posts = array_filter(
            (array) $posts,
            static function ( $post ): bool {
                return $post instanceof WP_Post;
            }
        );

        if ( ! is_array( $data ) || empty( $keys ) || empty( $posts ) ) {
            return $data;
        }

        update_meta_cache(
            'post',
            array_map(
                static function ( WP_Post $post ): int {
                    return (int) $post->ID;
                },
                $posts
            )
        );

        foreach ( $posts as $post ) {
            $id = (int) $post->ID;

            foreach ( $keys as $key ) {
                $data[ $id ][ $key ] = $this->cell( $key, $post );
            }
        }

        return $data;
    }

    /**
     * The data of one SEO cell.
     *
     * @since 1.0.0
     *
     * @param string  $key  The column key.
     * @param WP_Post $post The article.
     *
     * @return array<string, mixed> The cell data, with its `text`.
     */
    private function cell( string $key, WP_Post $post ): array {
        switch ( $key ) {
            case ArticleColumns::SCORE:
                return $this->score( (int) $post->ID );
            case ArticleColumns::TITLE:
                return $this->title( $post );
            case ArticleColumns::DESC:
                return $this->description( $post );
            case ArticleColumns::DETAILS:
                $lines = $this->values->details( (int) $post->ID );

                return array(
                    'lines' => $lines,
                    'score' => $this->values->score( (int) $post->ID ),
                    'text'  => implode( ' · ', $lines ),
                );
            default:
                $links = $this->values->links( (int) $post->ID );

                return array( 'text' => null === $links ? self::NONE : $links );
        }
    }

    /**
     * The title cell: the SEO title, or Missing above the title the page prints.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The article.
     *
     * @return array{text: string, missing: bool, lines?: string[]} The cell data.
     */
    private function title( WP_Post $post ): array {
        if ( ! $this->values->title_missing( $post ) ) {
            return array(
                'text'    => $this->values->title( $post ),
                'missing' => false,
            );
        }

        return self::missing( $this->values->missing_title_lines( $post ) );
    }

    /**
     * The description cell: the description, or Missing above the fallback the page prints.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The article.
     *
     * @return array{text: string, missing: bool, lines?: string[]} The cell data.
     */
    private function description( WP_Post $post ): array {
        if ( ! $this->values->description_missing( $post ) ) {
            return array(
                'text'    => $this->values->description( $post ),
                'missing' => false,
            );
        }

        return self::missing( $this->values->missing_description_lines( $post ) );
    }

    /**
     * The data of a cell with no value of its own: Missing, then the fallback line.
     *
     * @since 1.0.0
     *
     * @param string[] $lines The Missing line and the optional fallback line.
     *
     * @return array{text: string, missing: bool, lines: string[]} The cell data.
     */
    private static function missing( array $lines ): array {
        return array(
            'text'    => implode( ' · ', $lines ),
            'missing' => true,
            'lines'   => $lines,
        );
    }

    /**
     * The score cell: the score, its band and whether the chip opens the drawer.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article ID.
     *
     * @return array{score: int|null, label: string, tone: string, soft: string, can_edit: bool, text: string} The cell data.
     */
    private function score( int $post_id ): array {
        $score = $this->values->score( $post_id );
        $band  = ScoreBands::classify( $score );

        return array(
            'score'    => $score,
            'label'    => $band['label'],
            'tone'     => $band['tone'],
            'soft'     => $band['soft'],
            'can_edit' => DrawerAccess::can_open_post( $post_id ),
            'text'     => null === $score ? self::NONE : (string) $score,
        );
    }
}
