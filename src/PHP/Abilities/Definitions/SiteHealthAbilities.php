<?php
/**
 * The site health and audit abilities.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\PostSeo\PostSeoAbilityService;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\InputSchemas;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Audit\SiteAuditRuns;
use StatuteSeo\Frontend\SchemaOutput;
use StatuteSeo\Frontend\SchemaPreview;
use StatuteSeo\Services\BrokenLinkQuery;
use StatuteSeo\Services\BrokenLinkRechecker;
use StatuteSeo\Services\BrokenLinkService;
use StatuteSeo\Services\BulkAuditService;
use StatuteSeo\Services\DrawerAccess;
use StatuteSeo\Services\PostAccess;
use StatuteSeo\Services\PostLinks;
use StatuteSeo\Services\SiteHealthAccess;
use StatuteSeo\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the abilities that run and read the Site Auditor, audit posts in
 * bulk, list and recheck broken links, and read a post's links and JSON-LD.
 *
 * - `start-site-audit` and `get-site-audit`, gated by the SEO Analysis
 *   module like the Site Auditor screen; start returns a `site_audit` job.
 * - `start-bulk-audit`, which returns a `bulk_audit` job.
 * - `list-broken-links` and `recheck-broken-links`.
 * - `get-post-links`, gated by the Link Counter module like its REST route.
 * - `get-schema-preview`.
 *
 * Each permission callback is the check of the matching REST route.
 *
 * @since 1.0.0
 */
class SiteHealthAbilities implements AbilityProvider {

    /**
     * Most posts one bulk audit call may queue.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BULK_POSTS = 500;

    /**
     * Most links one recheck call may recheck. Each recheck waits for the
     * linked site, up to 10 seconds, so two links stay within a 30 second
     * PHP time limit when both sites time out.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_RECHECK_LINKS = 2;

    /**
     * The abilities.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AbilityDefinition[] Definitions.
     */
    public function definitions( JobRegistry $jobs ): array {
        $runs = new SiteAuditRuns( new SiteAuditEngine() );

        return array(
            $this->start_site_audit( $jobs, $runs ),
            $this->get_site_audit( $runs ),
            $this->start_bulk_audit( $jobs ),
            $this->list_broken_links(),
            $this->recheck_broken_links(),
            $this->get_post_links(),
            $this->get_schema_preview(),
        );
    }

    /**
     * `start-site-audit`.
     *
     * @since 1.0.0
     *
     * @param JobRegistry   $jobs Job registry.
     * @param SiteAuditRuns $runs Site audit runs.
     *
     * @return AbilityDefinition Definition.
     */
    private function start_site_audit( JobRegistry $jobs, SiteAuditRuns $runs ): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/start-site-audit',
            __( 'Start site audit', 'statute-seo' ),
            __( 'Starts the Statute SEO Site Auditor, which scores every published post and checks site-wide SEO issues in the background. Returns at once with a job_id: follow it with statute-seo/get-job-status until the status is complete, when its result holds the same report as statute-seo/get-site-audit. If an audit is already running, no new one starts and the job_id follows the running audit (already_running is true).', 'statute-seo' ),
            array( 'type' => 'object' ),
            array(
                'type'       => 'object',
                'required'   => array( 'job_id', 'started_at', 'already_running' ),
                'properties' => array(
                    'job_id'          => array( 'type' => 'string' ),
                    'started_at'      => array(
                        'type'   => 'string',
                        'format' => 'date-time',
                    ),
                    'already_running' => array( 'type' => 'boolean' ),
                ),
            ),
            AbilityDefinition::WRITE,
            array( SiteHealthAccess::class, 'can_audit_site' ),
            static function () use ( $jobs, $runs ) {
                $run = $runs->start();
                if ( null === $run ) {
                    // The last post was unpublished after the guard checked.
                    return self::nothing_to_audit();
                }

                $job_id = $jobs->create( 'site_audit', $run['started_at'], get_current_user_id() );

                return AbilityOutcome::of( array( 'job_id' => $job_id ) + $run )->with_job_id( $job_id );
            }
        ) )
            ->for_module( 'seo-analysis' )
            ->with_object_type( 'job' )
            ->with_guard(
                static function () use ( $runs ): ?WP_Error {
                    // Refused before the run, so a site with nothing to audit adds no agent log row.
                    return $runs->can_start() ? null : self::nothing_to_audit();
                }
            )
            ->with_job_type(
                'site_audit',
                static function ( array $job ) use ( $runs ): array {
                    return $runs->run_status( $job['ref'] );
                }
            );
    }

    /**
     * `get-site-audit`.
     *
     * @since 1.0.0
     *
     * @param SiteAuditRuns $runs Site audit runs.
     *
     * @return AbilityDefinition Definition.
     */
    private function get_site_audit( SiteAuditRuns $runs ): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/get-site-audit',
            __( 'Get site audit', 'statute-seo' ),
            __( 'Returns the latest Statute SEO Site Auditor report: the site health score (0 to 100), the average post score, the post score distribution, and the site issues by severity (critical, warning, info). Each issue lists the posts, users or terms it affects, one page at a time: page and per_page apply to the affected items of every issue, and total_items gives their number. state says whether an audit is idle, running, complete or cancelled; the report is empty until the first audit completes. Start an audit with statute-seo/start-site-audit.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(
                    'severity' => array(
                        'type'        => 'string',
                        'enum'        => SiteAuditRuns::SEVERITIES,
                        'description' => __( 'Only issues of this severity. Leave out for all.', 'statute-seo' ),
                    ),
                ) + InputSchemas::paging( SiteAuditRuns::PER_PAGE, __( 'Affected items listed per issue.', 'statute-seo' ) ),
            ),
            self::site_audit_schema(),
            AbilityDefinition::READ,
            array( SiteHealthAccess::class, 'can_audit_site' ),
            static function ( array $input ) use ( $runs ): AbilityOutcome {
                return AbilityOutcome::of(
                    $runs->report(
                        (string) ( $input['severity'] ?? '' ),
                        (int) ( $input['page'] ?? 1 ),
                        (int) ( $input['per_page'] ?? SiteAuditRuns::PER_PAGE )
                    )
                );
            }
        ) )->for_module( 'seo-analysis' );
    }

    /**
     * `start-bulk-audit`.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AbilityDefinition Definition.
     */
    private function start_bulk_audit( JobRegistry $jobs ): AbilityDefinition {
        $service = new BulkAuditService();

        return ( new AbilityDefinition(
            'statute-seo/start-bulk-audit',
            __( 'Start bulk SEO audit', 'statute-seo' ),
            __( 'Queues a fresh Statute SEO audit of up to 500 posts, which re-runs the SEO checks and stores each post\'s score in the background. Returns at once with a job_id: follow it with statute-seo/get-job-status until the status is complete, when its result lists each post\'s new score. A null score comes with a reason: not_audited (the post was not audited, for example its audit failed) or no_access (you cannot edit the post, or it no longer exists). Name the posts either by post_ids or by a filter, which takes the filters of statute-seo/find-posts and audits the first 500 posts it finds, in its order; matched then says how many posts the filter found and capped is true when there were more than 500. Posts you cannot edit, IDs that match no post (both not_editable) and posts of a type Statute SEO does not track (not_tracked) are listed in skipped and not audited.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(
                    'post_ids' => array(
                        'type'        => 'array',
                        'minItems'    => 1,
                        'maxItems'    => self::MAX_BULK_POSTS,
                        'items'       => array(
                            'type'    => 'integer',
                            'minimum' => 1,
                        ),
                        'description' => __( 'IDs of the posts to audit, at most 500. Leave out when you give a filter.', 'statute-seo' ),
                    ),
                    'filter'   => array(
                        'type'                 => 'object',
                        'properties'           => PostSeoAbilities::filter_properties(),
                        'additionalProperties' => false,
                        'description'          => __( 'Audit the posts statute-seo/find-posts finds with these filters, at most 500. Leave out when you give post_ids.', 'statute-seo' ),
                    ),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'job_id', 'queued', 'skipped' ),
                'properties' => array(
                    'job_id'  => array( 'type' => 'string' ),
                    'queued'  => array(
                        'type'  => 'array',
                        'items' => array( 'type' => 'integer' ),
                    ),
                    'skipped' => self::skipped_schema( 'post_id', array( 'not_editable', 'not_tracked' ) ),
                    'matched' => array( 'type' => 'integer' ),
                    'capped'  => array( 'type' => 'boolean' ),
                ),
            ),
            AbilityDefinition::WRITE,
            static function ( array $input ): bool {
                if ( ! self::names_posts_once( $input ) ) {
                    // Neither or both: the guard refuses the input as invalid.
                    return true;
                }
                if ( isset( $input['filter'] ) ) {
                    // Finding posts is the find posts check; each found post is then checked for edit_post.
                    return DrawerAccess::can_optimize();
                }

                return BulkAuditService::can_queue_any( (array) $input['post_ids'] );
            },
            static function ( array $input ) use ( $jobs, $service ): AbilityOutcome {
                $found = array();
                if ( isset( $input['filter'] ) ) {
                    $matched  = PostSeoAbilityService::find_ids( (array) $input['filter'], self::MAX_BULK_POSTS );
                    $found    = array(
                        'matched' => $matched['total'],
                        'capped'  => $matched['total'] > self::MAX_BULK_POSTS,
                    );
                    $post_ids = $matched['post_ids'];
                } else {
                    $post_ids = (array) $input['post_ids'];
                }

                $queued_at = microtime( true );
                $result    = $service->queue_tracked_in_background( $post_ids );
                $job_id    = $jobs->create(
                    'bulk_audit',
                    (string) wp_json_encode(
                        array(
                            'post_ids'  => $result['queued'],
                            'queued_at' => $queued_at,
                        )
                    ),
                    get_current_user_id()
                );

                $outcome = AbilityOutcome::of( array( 'job_id' => $job_id ) + $result + $found )
                    ->with_object_ids( $result['queued'] )
                    ->with_job_id( $job_id );

                return $result['skipped'] ? $outcome->partial() : $outcome;
            }
        ) )
            ->with_object_type( 'post' )
            ->with_guard( array( self::class, 'one_post_selection' ) )
            ->with_job_type(
                'bulk_audit',
                static function ( array $job ) use ( $service ): array {
                    $ref      = json_decode( $job['ref'], true );
                    $progress = $service->progress( (array) ( $ref['post_ids'] ?? array() ), (float) ( $ref['queued_at'] ?? 0 ) );
                    $status   = array(
                        'status'   => 'complete',
                        'progress' => array(
                            'done'  => $progress['done'],
                            'total' => $progress['total'],
                        ),
                    );

                    if ( $progress['done'] < $progress['total'] ) {
                        $status['status'] = 0 === $progress['done'] ? 'queued' : 'running';
                    } else {
                        $status['result'] = array( 'posts' => self::editable_scores( $progress['scores'] ) );
                    }

                    return $status;
                }
            );
    }

    /**
     * `list-broken-links`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function list_broken_links(): AbilityDefinition {
        $query = new BrokenLinkQuery();

        return new AbilityDefinition(
            'statute-seo/list-broken-links',
            __( 'List broken links', 'statute-seo' ),
            __( 'Lists the broken links Statute SEO found in the content of posts you can read, most recently checked first, with the post they are in, the HTTP status they answered (null when the link gave no answer, such as a timeout or DNS error) and the error. Filter by post_id or status_code (0 for links that gave no answer). enabled is false when broken link detection is switched off in the settings, so the list is not kept up to date. Recheck links after fixing them with statute-seo/recheck-broken-links.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(
                    'post_id'     => array(
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'description' => __( 'Only links found in this post.', 'statute-seo' ),
                    ),
                    'status_code' => array(
                        'type'        => 'integer',
                        'minimum'     => 0,
                        'maximum'     => 599,
                        'description' => __( 'Only links that answered this HTTP status, such as 404, or 0 for links that gave no answer.', 'statute-seo' ),
                    ),
                ) + InputSchemas::paging( 20, __( 'Links per page.', 'statute-seo' ) ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'enabled', 'total', 'total_pages', 'page', 'per_page', 'links' ),
                'properties' => array(
                    'enabled'     => array( 'type' => 'boolean' ),
                    'total'       => array( 'type' => 'integer' ),
                    'total_pages' => array( 'type' => 'integer' ),
                    'page'        => array( 'type' => 'integer' ),
                    'per_page'    => array( 'type' => 'integer' ),
                    'links'       => array(
                        'type'  => 'array',
                        'items' => array(
                            'type'       => 'object',
                            'properties' => array(
                                'id'             => array( 'type' => 'integer' ),
                                'post_id'        => array( 'type' => 'integer' ),
                                'url'            => array( 'type' => 'string' ),
                                'status_code'    => array( 'type' => array( 'integer', 'null' ) ),
                                'error_message'  => array( 'type' => array( 'string', 'null' ) ),
                                'first_detected' => array( 'type' => 'string' ),
                                'last_checked'   => array( 'type' => 'string' ),
                            ),
                        ),
                    ),
                ),
            ),
            AbilityDefinition::READ,
            array( SiteHealthAccess::class, 'can_view_broken_links' ),
            static function ( array $input ) use ( $query ): AbilityOutcome {
                $page     = (int) ( $input['page'] ?? 1 );
                $per_page = (int) ( $input['per_page'] ?? 20 );
                $result   = $query->page(
                    (int) ( $input['post_id'] ?? 0 ),
                    isset( $input['status_code'] ) ? (int) $input['status_code'] : null,
                    $page,
                    $per_page
                );

                return AbilityOutcome::of(
                    array(
                        'enabled'     => (bool) Settings::get( 'broken_links', 'enabled', true ),
                        'total'       => $result['total'],
                        'total_pages' => (int) ceil( $result['total'] / $per_page ),
                        'page'        => $page,
                        'per_page'    => $per_page,
                        'links'       => $result['links'],
                    )
                );
            }
        );
    }

    /**
     * `recheck-broken-links`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function recheck_broken_links(): AbilityDefinition {
        $rechecker = new BrokenLinkRechecker( new BrokenLinkService() );

        return ( new AbilityDefinition(
            'statute-seo/recheck-broken-links',
            __( 'Recheck broken links', 'statute-seo' ),
            __( 'Checks up to 2 broken links again now, by the id statute-seo/list-broken-links returned, for example after fixing them. A link that works again is resolved and removed from the list. Each check can wait up to 10 seconds for the linked site. Links that do not exist, or whose post you cannot edit, are listed in skipped as not_found.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'link_ids' ),
                'properties' => array(
                    'link_ids' => array(
                        'type'        => 'array',
                        'minItems'    => 1,
                        'maxItems'    => self::MAX_RECHECK_LINKS,
                        'items'       => array(
                            'type'    => 'integer',
                            'minimum' => 1,
                        ),
                        'description' => __( 'IDs of the broken links to recheck, at most 2.', 'statute-seo' ),
                    ),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'rechecked', 'skipped' ),
                'properties' => array(
                    'rechecked' => array(
                        'type'  => 'array',
                        'items' => array(
                            'type'       => 'object',
                            'properties' => array(
                                'link_id'       => array( 'type' => 'integer' ),
                                'post_id'       => array( 'type' => 'integer' ),
                                'url'           => array( 'type' => 'string' ),
                                'status_code'   => array( 'type' => array( 'integer', 'null' ) ),
                                'error_message' => array( 'type' => array( 'string', 'null' ) ),
                                'resolved'      => array( 'type' => 'boolean' ),
                            ),
                        ),
                    ),
                    'skipped'   => self::skipped_schema( 'link_id', array( 'not_found' ) ),
                ),
            ),
            AbilityDefinition::WRITE,
            static function ( array $input ): bool {
                foreach ( (array) ( $input['link_ids'] ?? array() ) as $link_id ) {
                    if ( SiteHealthAccess::can_recheck_link( (int) $link_id ) ) {
                        return true;
                    }
                }

                return false;
            },
            static function ( array $input ) use ( $rechecker ): AbilityOutcome {
                $result  = $rechecker->recheck( (array) $input['link_ids'] );
                $outcome = AbilityOutcome::of( $result )->with_object_ids( array_values( array_unique( array_column( $result['rechecked'], 'post_id' ) ) ) );

                return $result['skipped'] ? $outcome->partial() : $outcome;
            }
        ) )->with_object_type( 'post' );
    }

    /**
     * `get-post-links`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function get_post_links(): AbilityDefinition {
        $links = new PostLinks();
        $link  = array(
            'type'       => 'object',
            'properties' => array(
                'url'            => array( 'type' => 'string' ),
                'type'           => array( 'type' => 'string' ),
                'text'           => array( 'type' => 'string' ),
                'target_post_id' => array( 'type' => array( 'integer', 'null' ) ),
            ),
        );
        $group = array(
            'type'       => 'object',
            'required'   => array( 'count', 'urls' ),
            'properties' => array(
                'count' => array( 'type' => 'integer' ),
                'urls'  => array(
                    'type'  => 'array',
                    'items' => $link,
                ),
            ),
        );

        return ( new AbilityDefinition(
            'statute-seo/get-post-links',
            __( 'Get post links', 'statute-seo' ),
            __( 'Lists the links in a post\'s content, split into internal links (to this site, with the ID of the linked post when it is one) and external links, with their anchor text and counts.', 'statute-seo' ),
            self::post_input(),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id', 'internal', 'external', 'total' ),
                'properties' => array(
                    'post_id'  => array( 'type' => 'integer' ),
                    'internal' => $group,
                    'external' => $group,
                    'total'    => array( 'type' => 'integer' ),
                ),
            ),
            AbilityDefinition::READ,
            static function ( array $input ): bool {
                return DrawerAccess::can_read_post( (int) ( $input['post_id'] ?? 0 ) );
            },
            static function ( array $input ) use ( $links ): AbilityOutcome {
                $post_id = (int) $input['post_id'];

                return AbilityOutcome::of( array( 'post_id' => $post_id ) + $links->of( get_post( $post_id ), true ) );
            }
        ) )
            ->for_module( 'link-counter' )
            ->with_guard( array( PostSeoAbilities::class, 'post_exists' ) );
    }

    /**
     * `get-schema-preview`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function get_schema_preview(): AbilityDefinition {
        $preview = new SchemaPreview( new SchemaOutput() );

        return ( new AbilityDefinition(
            'statute-seo/get-schema-preview',
            __( 'Get schema preview', 'statute-seo' ),
            __( 'Returns the JSON-LD structured data (schema.org) Statute SEO prints on a post\'s page: the @context and the @graph of entities, such as WebSite, Organization, WebPage, Article, BreadcrumbList and the schema type chosen for the post. Types that need a module, such as Rich Snippet, appear only while that module is on, as on the page.', 'statute-seo' ),
            self::post_input(),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id', 'json_ld' ),
                'properties' => array(
                    'post_id' => array( 'type' => 'integer' ),
                    'json_ld' => array(
                        'type'       => 'object',
                        'required'   => array( '@context', '@graph' ),
                        'properties' => array(
                            '@context' => array( 'type' => 'string' ),
                            '@graph'   => array(
                                'type'  => 'array',
                                'items' => array( 'type' => 'object' ),
                            ),
                        ),
                    ),
                ),
            ),
            AbilityDefinition::READ,
            static function ( array $input ): bool {
                return PostAccess::can_edit( (int) ( $input['post_id'] ?? 0 ) );
            },
            static function ( array $input ) use ( $preview ): AbilityOutcome {
                $post_id = (int) $input['post_id'];

                return AbilityOutcome::of(
                    array(
                        'post_id' => $post_id,
                        'json_ld' => $preview->of( get_post( $post_id ) ),
                    )
                );
            }
        ) )->with_guard( array( PostSeoAbilities::class, 'post_exists' ) );
    }

    /**
     * The refusal of a site audit on a site with no published post.
     *
     * @since 1.0.0
     *
     * @return WP_Error `invalid_input` with the reason.
     */
    private static function nothing_to_audit(): WP_Error {
        return AbilityError::create( 'invalid_input', array( 'reason' => __( 'there are no published posts to audit', 'statute-seo' ) ) );
    }

    /**
     * Guard: the bulk audit input names its posts once, by post_ids or by a filter.
     *
     * A filter's post type must be one Statute SEO tracks, as for the find
     * posts ability, since the query would otherwise find every type.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input.
     *
     * @return WP_Error|null `invalid_input` with the reason, or null to go on.
     */
    public static function one_post_selection( array $input ): ?WP_Error {
        if ( ! self::names_posts_once( $input ) ) {
            $reason = isset( $input['post_ids'] )
                ? __( 'give either post_ids or filter, not both', 'statute-seo' )
                : __( 'give post_ids or filter to name the posts to audit', 'statute-seo' );

            return AbilityError::create( 'invalid_input', array( 'reason' => $reason ) );
        }

        return isset( $input['filter'] ) ? PostSeoAbilities::tracked_post_type( (array) $input['filter'] ) : null;
    }

    /**
     * Whether the bulk audit input has exactly one of post_ids and filter.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input.
     *
     * @return bool True when exactly one is given.
     */
    private static function names_posts_once( array $input ): bool {
        return isset( $input['post_ids'] ) !== isset( $input['filter'] );
    }

    /**
     * Bulk audit scores, with the score of each post the reader can no longer edit left out, and the reason of each null score.
     *
     * The job status re-checks only that the reader may still start the
     * audit, which one editable post is enough for, so access to each post
     * is checked again here. A post the reader cannot edit reads `no_access`
     * whether or not it was audited, so the answer never tells that.
     *
     * @since 1.0.0
     *
     * @param array<int, array{post_id: int, score: int|null}> $scores Score of each queued post, null when it was not audited.
     *
     * @return array<int, array{post_id: int, score: int|null, reason?: string}> The scores; a null score has the reason
     *                                                                           `no_access` (the reader cannot edit the post)
     *                                                                           or `not_audited`.
     */
    private static function editable_scores( array $scores ): array {
        _prime_post_caches( array_column( $scores, 'post_id' ), false, false );

        foreach ( $scores as $index => $score ) {
            if ( ! PostAccess::can_edit( $score['post_id'] ) ) {
                $scores[ $index ]['score']  = null;
                $scores[ $index ]['reason'] = 'no_access';
            } elseif ( null === $score['score'] ) {
                $scores[ $index ]['reason'] = 'not_audited';
            }
        }

        return $scores;
    }

    /**
     * Input schema of an ability about one post.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> JSON Schema.
     */
    private static function post_input(): array {
        return array(
            'type'       => 'object',
            'required'   => array( 'post_id' ),
            'properties' => array(
                'post_id' => InputSchemas::post_id(),
            ),
        );
    }

    /**
     * Output schema of the items a bulk call skipped, also used by the AI fix abilities.
     *
     * @since 1.0.0
     *
     * @param string   $id_key  Key of the item ID.
     * @param string[] $reasons Reasons an item can be skipped for.
     *
     * @return array<string, mixed> JSON Schema.
     */
    public static function skipped_schema( string $id_key, array $reasons ): array {
        return array(
            'type'  => 'array',
            'items' => array(
                'type'       => 'object',
                'required'   => array( $id_key, 'reason' ),
                'properties' => array(
                    $id_key  => array( 'type' => 'integer' ),
                    'reason' => array(
                        'type' => 'string',
                        'enum' => $reasons,
                    ),
                ),
            ),
        );
    }

    /**
     * Output schema of the site audit report.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> JSON Schema.
     */
    private static function site_audit_schema(): array {
        $count = array( 'type' => 'integer' );

        return array(
            'type'       => 'object',
            'required'   => array( 'state', 'health_score', 'avg_post_score', 'total_posts', 'distribution', 'started_at', 'completed_at', 'counts', 'page', 'per_page', 'issues' ),
            'properties' => array(
                'state'          => array( 'type' => 'string' ),
                'health_score'   => array( 'type' => array( 'integer', 'null' ) ),
                'avg_post_score' => array( 'type' => array( 'integer', 'null' ) ),
                'total_posts'    => $count,
                'distribution'   => array(
                    'type'       => 'object',
                    'properties' => array(
                        'good' => $count,
                        'ok'   => $count,
                        'poor' => $count,
                    ),
                ),
                'started_at'     => array( 'type' => array( 'string', 'null' ) ),
                'completed_at'   => array( 'type' => array( 'string', 'null' ) ),
                'counts'         => array(
                    'type'       => 'object',
                    'properties' => array(
                        'critical' => $count,
                        'warning'  => $count,
                        'info'     => $count,
                    ),
                ),
                'page'           => $count,
                'per_page'       => $count,
                'issues'         => array(
                    'type'  => 'array',
                    'items' => array(
                        'type'       => 'object',
                        'properties' => array(
                            'severity'    => array(
                                'type' => 'string',
                                'enum' => SiteAuditRuns::SEVERITIES,
                            ),
                            'type'        => array( 'type' => 'string' ),
                            'title'       => array( 'type' => 'string' ),
                            'message'     => array( 'type' => 'string' ),
                            'object_type' => array(
                                'type' => 'string',
                                'enum' => array( 'post', 'user', 'term', 'site' ),
                            ),
                            'total_items' => $count,
                            'items'       => array(
                                'type'  => 'array',
                                'items' => array(
                                    'type'       => 'object',
                                    'properties' => array(
                                        'id'     => $count,
                                        'title'  => array( 'type' => 'string' ),
                                        'detail' => array( 'type' => 'string' ),
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        );
    }
}
