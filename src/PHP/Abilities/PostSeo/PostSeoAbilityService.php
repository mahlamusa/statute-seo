<?php
/**
 * What the post SEO abilities do.
 *
 * @package StatuteSeo\Abilities\PostSeo
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\PostSeo;

use StatuteSeo\Services\PostAccess;
use StatuteSeo\Services\PostAudit;
use StatuteSeo\Services\PostSeoFields;
use StatuteSeo\Services\PostSeoQuery;
use StatuteSeo\Services\SeoFilterQuery;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, finds, updates and audits the SEO of posts for the post SEO
 * abilities, through the services the Statute SEO screens use: the drawer's
 * fields ({@see PostSeoFields}), the posts list query ({@see PostSeoQuery})
 * and the stored audit ({@see PostAudit}).
 *
 * Callers have already checked permission and that the post exists.
 *
 * @since 1.0.0
 */
class PostSeoAbilityService {

    /**
     * Post statuses `find()` can list.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

    /**
     * The `find()` flags that apply an SEO list filter, by flag name, with
     * the {@see SeoFilterQuery} key each applies.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const SEO_FILTER_FLAGS = array(
        'missing_focus_keyword' => 'missing_focus_keyword',
        'missing_description'   => 'missing_meta',
        'missing_title'         => 'not_optimised',
    );

    /**
     * Post SEO fields.
     *
     * @since 1.0.0
     *
     * @var PostSeoFields
     */
    private PostSeoFields $fields;

    /**
     * Stored audits.
     *
     * @since 1.0.0
     *
     * @var PostAudit
     */
    private PostAudit $audit;

    /**
     * Field names.
     *
     * @since 1.0.0
     *
     * @var PostSeoFieldMap
     */
    private PostSeoFieldMap $map;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param PostSeoFields   $fields Post SEO fields.
     * @param PostAudit       $audit  Stored audits.
     * @param PostSeoFieldMap $map    Field names.
     */
    public function __construct( PostSeoFields $fields, PostAudit $audit, PostSeoFieldMap $map ) {
        $this->fields = $fields;
        $this->audit  = $audit;
        $this->map    = $map;
    }

    /**
     * The SEO of one post: its fields, score and failing checks.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<string, mixed> Output of the read ability.
     */
    public function get( WP_Post $post ): array {
        $summary = $this->audit->summary( $post->ID );

        return array(
            'post_id'        => $post->ID,
            'post_title'     => $post->post_title,
            'post_type'      => $post->post_type,
            'post_status'    => $post->post_status,
            'url'            => (string) get_permalink( $post ),
            'fields'         => $this->map->to_fields( $this->fields->read( $post->ID ) ),
            'score'          => $summary['score'],
            'audited_at'     => $summary['audited_at'],
            'failing_checks' => $this->audit->failing_checks( $this->audit->stored( $post->ID ) ?? array() ),
        );
    }

    /**
     * One page of the posts that match the filters, with the total.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input; numbers and flags are also read from their string form.
     *
     * @return array<string, mixed> Output of the find ability.
     */
    public function find( array $input ): array {
        $page     = max( 1, (int) ( $input['page'] ?? 1 ) );
        $per_page = min( 100, max( 1, (int) ( $input['per_page'] ?? 20 ) ) );

        $args                   = self::query_args( $input );
        $args['posts_per_page'] = $per_page;
        $args['paged']          = $page;

        $query = new WP_Query( $args );
        $posts = array();
        foreach ( $query->posts as $post ) {
            // The query already leaves out posts the user may not read; this is the backstop.
            if ( $post instanceof WP_Post && PostAccess::can_read( $post->ID ) ) {
                $posts[] = $this->row( $post );
            }
        }

        $total = (int) $query->found_posts;

        return array(
            'posts'       => $posts,
            'total'       => $total,
            'total_pages' => (int) ceil( $total / $per_page ),
            'page'        => $page,
            'per_page'    => $per_page,
        );
    }

    /**
     * The IDs of the first posts that match the filters, with the number that match.
     *
     * Finds the posts `find()` lists for the same filters, in the same
     * order, and leaves out the posts the user may not read the same way.
     * Used by the bulk audit ability to audit the posts a filter finds.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $filters Filters, as the find ability takes them; paging is ignored.
     * @param int                  $limit   Most post IDs to return.
     *
     * @return array{post_ids: int[], total: int} The first matching post IDs, and how many posts match.
     */
    public static function find_ids( array $filters, int $limit ): array {
        $args                   = self::query_args( $filters );
        $args['posts_per_page'] = max( 1, $limit );
        $args['fields']         = 'ids';

        $query = new WP_Query( $args );

        return array(
            'post_ids' => array_values( array_filter( array_map( 'intval', $query->posts ), array( PostAccess::class, 'can_read' ) ) ),
            'total'    => (int) $query->found_posts,
        );
    }

    /**
     * The posts list query arguments of the find filters, without paging.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $filters Filters, as the find ability takes them.
     *
     * @return array<string, mixed> WP_Query arguments from {@see PostSeoQuery::args()}.
     */
    private static function query_args( array $filters ): array {
        $status = (string) ( $filters['status'] ?? 'publish' );

        return PostSeoQuery::args(
            array(
                'post_type'     => (string) ( $filters['post_type'] ?? '' ),
                'statuses'      => 'any' === $status ? self::STATUSES : array( $status ),
                'search'        => (string) ( $filters['search'] ?? '' ),
                'score_min'     => isset( $filters['score_min'] ) ? (int) $filters['score_min'] : null,
                'score_max'     => isset( $filters['score_max'] ) ? (int) $filters['score_max'] : null,
                'seo_filters'   => self::seo_filters( $filters ),
                'noindex'       => self::flag( $filters, 'noindex' ),
                'failing_check' => (string) ( $filters['failing_check'] ?? '' ),
                'orderby'       => (string) ( $filters['orderby'] ?? 'date' ),
                'order'         => (string) ( $filters['order'] ?? 'desc' ),
            )
        );
    }

    /**
     * Save fields of a post, then answer their values before and after.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param array<string, mixed> $fields  Writable values by field name.
     *
     * @return array<string, mixed> Output of the update ability.
     */
    public function update( int $post_id, array $fields ): array {
        $sent     = array_flip( array_keys( $fields ) );
        $previous = array_intersect_key( $this->map->to_fields( $this->fields->read( $post_id ) ), $sent );
        $score    = $this->fields->save( $post_id, $this->map->to_meta( $fields ) );
        $current  = array_intersect_key( $this->map->to_fields( $this->fields->read( $post_id ) ), $sent );

        return array(
            'post_id'  => $post_id,
            'previous' => $previous,
            'current'  => $current,
            'score'    => $score,
        );
    }

    /**
     * Audit a post again and answer its score and checks.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed> Output of the audit ability.
     */
    public function audit( int $post_id ): array {
        $audit = $this->audit->run( $post_id );

        return array(
            'post_id'        => $post_id,
            'score'          => (int) ( $audit['score'] ?? 0 ),
            'audited_at'     => (int) ( $audit['audited_at'] ?? 0 ),
            'checks'         => $this->audit->checks( $audit ),
            'failing_checks' => $this->audit->failing_checks( $audit ),
        );
    }

    /**
     * One post of the find results.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<string, mixed> Row.
     */
    private function row( WP_Post $post ): array {
        $summary = $this->audit->summary( $post->ID );
        $fields  = $this->map->to_fields( $this->fields->read( $post->ID ) );

        return array(
            'post_id'        => $post->ID,
            'post_title'     => $post->post_title,
            'post_type'      => $post->post_type,
            'post_status'    => $post->post_status,
            'url'            => (string) get_permalink( $post ),
            'title'          => $fields['title'],
            'description'    => $fields['description'],
            'focus_keywords' => $fields['focus_keywords'],
            'noindex'        => in_array( 'noindex', $fields['robots'], true ),
            'score'          => $summary['score'],
            'audited_at'     => $summary['audited_at'],
            'failing_checks' => array_column( $this->audit->failing_checks( $this->audit->stored( $post->ID ) ?? array() ), 'id' ),
            'can_edit'       => PostAccess::can_edit( $post->ID ),
        );
    }

    /**
     * The SEO list filter keys of the flags set in the input.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input.
     *
     * @return string[] {@see SeoFilterQuery} keys.
     */
    private static function seo_filters( array $input ): array {
        $keys = array();
        foreach ( self::SEO_FILTER_FLAGS as $flag => $key ) {
            if ( self::flag( $input, $flag ) ) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * A boolean input, true for a true boolean or its string form.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input.
     * @param string               $key   Input key.
     *
     * @return bool The value, false when absent.
     */
    private static function flag( array $input, string $key ): bool {
        return isset( $input[ $key ] ) && true === rest_sanitize_boolean( (string) $input[ $key ] );
    }
}
