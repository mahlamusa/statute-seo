<?php
/**
 * The post SEO abilities.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\PostSeo\PostSeoAbilityService;
use StatuteSeo\Abilities\PostSeo\PostSeoFieldMap;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\InputSchemas;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Services\DrawerAccess;
use StatuteSeo\Services\PostAccess;
use StatuteSeo\Services\PostAudit;
use StatuteSeo\Services\PostSeoFields;
use StatuteSeo\TrackedPostTypes;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the abilities of the loop agents run most: find weak posts
 * (`find-posts`), read their SEO (`get-post-seo`), fix the fields
 * (`update-post-seo`) and score them again (`audit-post`).
 *
 * Each runs the permission check of the Statute SEO route it matches:
 * reading a post as the posts list does, finding posts as the posts list,
 * updating as the SEO drawer and auditing as the posts list's audit action.
 * A post ID that does not exist is refused before anything runs.
 *
 * @since 1.0.0
 */
class PostSeoAbilities implements AbilityProvider {

    /**
     * What the abilities do.
     *
     * @since 1.0.0
     *
     * @var PostSeoAbilityService
     */
    private PostSeoAbilityService $service;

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
     * @param PostSeoAbilityService|null $service What the abilities do; built from the plugin's services when null.
     */
    public function __construct( ?PostSeoAbilityService $service = null ) {
        $this->map     = new PostSeoFieldMap();
        $this->service = $service ?? new PostSeoAbilityService( new PostSeoFields(), new PostAudit(), $this->map );
    }

    /**
     * The abilities.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry (unused: these abilities start no job).
     *
     * @return AbilityDefinition[] Definitions.
     */
    public function definitions( JobRegistry $jobs ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Provider signature.
        return array(
            $this->get_post_seo(),
            $this->find_posts(),
            $this->update_post_seo(),
            $this->audit_post(),
        );
    }

    /**
     * `statute-seo/get-post-seo`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function get_post_seo(): AbilityDefinition {
        $service = $this->service;

        return ( new AbilityDefinition(
            'statute-seo/get-post-seo',
            __( 'Get post SEO', 'statute-seo' ),
            __( 'Returns the SEO of one post: its SEO title, meta description, focus keywords (up to 5), canonical URL, robots directives, schema type and social (Facebook and X) fields, its SEO score from 0 to 100, when it was last audited, and the audit checks it fails or warns on, each with an id. Empty fields fall back to the title and description templates. Fix the fields with statute-seo/update-post-seo, then score the post again with statute-seo/audit-post.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id' ),
                'properties' => array(
                    'post_id' => InputSchemas::post_id(),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id', 'post_title', 'post_type', 'post_status', 'url', 'fields', 'score', 'audited_at', 'failing_checks' ),
                'properties' => array(
                    'post_id'        => array( 'type' => 'integer' ),
                    'post_title'     => array( 'type' => 'string' ),
                    'post_type'      => array( 'type' => 'string' ),
                    'post_status'    => array( 'type' => 'string' ),
                    'url'            => array( 'type' => 'string' ),
                    'fields'         => $this->map->schema( false ),
                    'score'          => array( 'type' => 'integer' ),
                    'audited_at'     => array(
                        'type'        => 'integer',
                        'description' => __( 'Unix timestamp of the last audit, 0 when the post was never audited.', 'statute-seo' ),
                    ),
                    'failing_checks' => self::checks_schema(),
                ),
            ),
            AbilityDefinition::READ,
            static function ( array $input ): bool {
                return DrawerAccess::can_read_post( (int) ( $input['post_id'] ?? 0 ) );
            },
            static function ( array $input ) use ( $service ): AbilityOutcome {
                return AbilityOutcome::of( $service->get( get_post( (int) $input['post_id'] ) ) );
            }
        ) )->with_guard( array( self::class, 'post_exists' ) );
    }

    /**
     * `statute-seo/find-posts`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function find_posts(): AbilityDefinition {
        $service = $this->service;

        return ( new AbilityDefinition(
            'statute-seo/find-posts',
            __( 'Find posts by SEO', 'statute-seo' ),
            __( 'Finds posts of the post types Statute SEO tracks by their SEO: score range, missing SEO title, meta description or focus keyword, noindex, or an audit check they fail or warn on (the check ids statute-seo/get-post-seo returns). Filters combine with AND. Returns one page of up to 100 posts with their score, SEO title, description and failing check ids, and the total number of matching posts. Published posts only unless status says otherwise. Password protected posts the user may not read are left out, as in the Statute SEO posts list.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => self::filter_properties() + InputSchemas::paging( 20, __( 'Posts per page.', 'statute-seo' ) ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'posts', 'total', 'total_pages', 'page', 'per_page' ),
                'properties' => array(
                    'posts'       => array(
                        'type'  => 'array',
                        'items' => array(
                            'type'       => 'object',
                            'required'   => array( 'post_id', 'post_title', 'post_type', 'post_status', 'url', 'title', 'description', 'focus_keywords', 'noindex', 'score', 'audited_at', 'failing_checks', 'can_edit' ),
                            'properties' => array(
                                'post_id'        => array( 'type' => 'integer' ),
                                'post_title'     => array( 'type' => 'string' ),
                                'post_type'      => array( 'type' => 'string' ),
                                'post_status'    => array( 'type' => 'string' ),
                                'url'            => array( 'type' => 'string' ),
                                'title'          => array( 'type' => 'string' ),
                                'description'    => array( 'type' => 'string' ),
                                'focus_keywords' => array(
                                    'type'  => 'array',
                                    'items' => array( 'type' => 'string' ),
                                ),
                                'noindex'        => array( 'type' => 'boolean' ),
                                'score'          => array( 'type' => 'integer' ),
                                'audited_at'     => array( 'type' => 'integer' ),
                                'failing_checks' => array(
                                    'type'  => 'array',
                                    'items' => array( 'type' => 'string' ),
                                ),
                                'can_edit'       => array( 'type' => 'boolean' ),
                            ),
                        ),
                    ),
                    'total'       => array( 'type' => 'integer' ),
                    'total_pages' => array( 'type' => 'integer' ),
                    'page'        => array( 'type' => 'integer' ),
                    'per_page'    => array( 'type' => 'integer' ),
                ),
            ),
            AbilityDefinition::READ,
            static function (): bool {
                return DrawerAccess::can_optimize();
            },
            static function ( array $input ) use ( $service ): AbilityOutcome {
                return AbilityOutcome::of( $service->find( $input ) );
            }
        ) )->with_guard( array( self::class, 'tracked_post_type' ) );
    }

    /**
     * Input properties of the find posts filters, without paging.
     *
     * Shared by the find posts ability and the filter of the bulk audit
     * ability, so both take the same filters.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> Property schemas by name.
     */
    public static function filter_properties(): array {
        $flag = static function ( string $description ): array {
            return array(
                'type'        => 'boolean',
                'default'     => false,
                'description' => $description,
            );
        };

        return array(
            'post_type'             => array(
                'type'        => 'string',
                'maxLength'   => 20,
                'description' => __( 'One post type, such as post or page. All tracked post types when left out.', 'statute-seo' ),
            ),
            'status'                => array(
                'type'        => 'string',
                'enum'        => array_merge( PostSeoAbilityService::STATUSES, array( 'any' ) ),
                'default'     => 'publish',
                'description' => __( 'Post status; any means every status but trash.', 'statute-seo' ),
            ),
            'search'                => array(
                'type'        => 'string',
                'maxLength'   => 200,
                'description' => __( 'Text to search the posts for.', 'statute-seo' ),
            ),
            'score_min'             => array(
                'type'        => 'integer',
                'minimum'     => 0,
                'maximum'     => 100,
                'description' => __( 'Lowest SEO score. Posts never audited have no score and are left out by a score filter.', 'statute-seo' ),
            ),
            'score_max'             => array(
                'type'        => 'integer',
                'minimum'     => 0,
                'maximum'     => 100,
                'description' => __( 'Highest SEO score.', 'statute-seo' ),
            ),
            'missing_title'         => $flag( __( 'Only posts without an SEO title of their own.', 'statute-seo' ) ),
            'missing_description'   => $flag( __( 'Only posts without a meta description of their own.', 'statute-seo' ) ),
            'missing_focus_keyword' => $flag( __( 'Only posts without a focus keyword.', 'statute-seo' ) ),
            'noindex'               => $flag( __( 'Only posts whose own robots directives say noindex.', 'statute-seo' ) ),
            'failing_check'         => array(
                'type'        => 'string',
                'pattern'     => '^[a-z0-9_-]+$',
                'maxLength'   => 64,
                'description' => __( 'Only posts whose last audit fails or warns on this check id, such as seo_title_length.', 'statute-seo' ),
            ),
            'orderby'               => array(
                'type'        => 'string',
                'enum'        => array( 'date', 'title', 'score' ),
                'default'     => 'date',
                'description' => __( 'Sort by post date, post title or SEO score.', 'statute-seo' ),
            ),
            'order'                 => array(
                'type'        => 'string',
                'enum'        => array( 'asc', 'desc' ),
                'default'     => 'desc',
                'description' => __( 'Sort direction: asc for ascending, desc for descending.', 'statute-seo' ),
            ),
        );
    }

    /**
     * `statute-seo/update-post-seo`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function update_post_seo(): AbilityDefinition {
        $service = $this->service;
        $fields  = $this->map->schema( true );
        $values  = $this->map->schema( false );
        unset( $values['required'] );
        $fields['description'] = __( 'The fields to change. Fields left out keep their value.', 'statute-seo' );

        return ( new AbilityDefinition(
            'statute-seo/update-post-seo',
            __( 'Update post SEO', 'statute-seo' ),
            __( 'Changes SEO fields of one post, as an edit in the Statute SEO drawer: only the fields sent change, each cleaned as the drawer cleans it, and the values sent overwrite the saved ones. Then the post is audited again. Returns the previous and current value of each field sent, and the new score. Run statute-seo/audit-post for the checks.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id', 'fields' ),
                'properties' => array(
                    'post_id' => InputSchemas::post_id(),
                    'fields'  => $fields,
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id', 'previous', 'current', 'score' ),
                'properties' => array(
                    'post_id'  => array( 'type' => 'integer' ),
                    'previous' => $values,
                    'current'  => $values,
                    'score'    => array(
                        'type'        => array( 'integer', 'null' ),
                        'description' => __( 'The new SEO score, or null when the audit could not run.', 'statute-seo' ),
                    ),
                ),
            ),
            AbilityDefinition::WRITE,
            static function ( array $input ): bool {
                return PostAccess::can_edit( (int) ( $input['post_id'] ?? 0 ) );
            },
            static function ( array $input ) use ( $service ): AbilityOutcome {
                $post_id = (int) $input['post_id'];

                return AbilityOutcome::of( $service->update( $post_id, (array) $input['fields'] ) )->with_object_ids( array( $post_id ) );
            }
        ) )->with_object_type( 'post' )->with_guard( array( self::class, 'post_exists' ) );
    }

    /**
     * `statute-seo/audit-post`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function audit_post(): AbilityDefinition {
        $service = $this->service;

        return ( new AbilityDefinition(
            'statute-seo/audit-post',
            __( 'Audit post', 'statute-seo' ),
            __( 'Runs the Statute SEO audit of one post again, stores its new SEO score and returns the score and every check with its status (pass, warning, fail, info or na), plus the failing and warning ones on their own. Running it again without changes gives the same result.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id' ),
                'properties' => array(
                    'post_id' => InputSchemas::post_id(),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id', 'score', 'audited_at', 'checks', 'failing_checks' ),
                'properties' => array(
                    'post_id'        => array( 'type' => 'integer' ),
                    'score'          => array( 'type' => 'integer' ),
                    'audited_at'     => array( 'type' => 'integer' ),
                    'checks'         => self::checks_schema(),
                    'failing_checks' => self::checks_schema(),
                ),
            ),
            array(
                'readonly'    => false,
                'destructive' => false,
                'idempotent'  => true,
            ),
            static function ( array $input ): bool {
                return DrawerAccess::can_open_post( (int) ( $input['post_id'] ?? 0 ) );
            },
            static function ( array $input ) use ( $service ): AbilityOutcome {
                $post_id = (int) $input['post_id'];

                return AbilityOutcome::of( $service->audit( $post_id ) )->with_object_ids( array( $post_id ) );
            }
        ) )->with_object_type( 'post' )->with_guard( array( self::class, 'post_exists' ) );
    }

    /**
     * Guard: the post in the input exists.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input.
     *
     * @return WP_Error|null `not_found`, or null to go on.
     */
    public static function post_exists( array $input ): ?WP_Error {
        return get_post( (int) ( $input['post_id'] ?? 0 ) ) instanceof WP_Post ? null : AbilityError::create( 'not_found' );
    }

    /**
     * Guard: the post type in the input, if any, is one Statute SEO tracks.
     *
     * The posts list query ignores a post type it does not track, which
     * would answer posts of every type.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input.
     *
     * @return WP_Error|null `invalid_input` with the reason, or null to go on.
     */
    public static function tracked_post_type( array $input ): ?WP_Error {
        $type    = (string) ( $input['post_type'] ?? '' );
        $tracked = TrackedPostTypes::get();
        if ( '' === $type || in_array( $type, $tracked, true ) ) {
            return null;
        }

        return AbilityError::create(
            'invalid_input',
            array(
                /* translators: %s: comma separated post type names, such as post, page. */
                'reason' => sprintf( __( 'post_type is not a post type Statute SEO tracks; use one of %s', 'statute-seo' ), implode( ', ', $tracked ) ),
            )
        );
    }

    /**
     * Schema of a list of audit checks.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Array schema.
     */
    private static function checks_schema(): array {
        return array(
            'type'  => 'array',
            'items' => array(
                'type'       => 'object',
                'required'   => array( 'id', 'section', 'status', 'message' ),
                'properties' => array(
                    'id'      => array( 'type' => 'string' ),
                    'section' => array( 'type' => 'string' ),
                    'status'  => array(
                        'type' => 'string',
                        'enum' => array( 'pass', 'warning', 'fail', 'info', 'na' ),
                    ),
                    'message' => array( 'type' => 'string' ),
                ),
            ),
        );
    }
}
