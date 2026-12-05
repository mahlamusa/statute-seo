<?php
/**
 * The redirect and 404 abilities.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\Redirects\NotFoundAbilityService;
use StatuteSeo\Abilities\Redirects\RedirectAbilityService;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\InputSchemas;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Services\Monitor404Access;
use StatuteSeo\Services\Monitor404Service;
use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Services\SiteWideAccess;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the abilities that manage redirect rules and resolve the
 * entries of the 404 log.
 *
 * - `list-redirects`, `create-redirect`, `update-redirect` and
 *   `delete-redirects`, gated by the Redirections module and allowed to
 *   the users the Redirections REST routes allow ({@see SiteWideAccess}).
 * - `list-404s` and `resolve-404`, gated by the 404 Monitor module and
 *   allowed to the users the matching 404 monitor REST routes allow
 *   ({@see Monitor404Access}). Redirecting an entry also needs the
 *   Redirections module, as the monitor's promote action does.
 *
 * @since 1.0.0
 */
class RedirectAbilities implements AbilityProvider {

    /**
     * Most rules one delete call may delete.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_DELETE = 100;

    /**
     * Longest URL a rule stores.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_URL = 2048;

    /**
     * Actions resolve-404 runs.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const RESOLVE_ACTIONS = array( 'redirect', 'ignore' );

    /**
     * Redirect rules.
     *
     * @since 1.0.0
     *
     * @var RedirectAbilityService
     */
    private RedirectAbilityService $redirects;

    /**
     * 404 log.
     *
     * @since 1.0.0
     *
     * @var NotFoundAbilityService
     */
    private NotFoundAbilityService $not_found;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param RedirectionService|null $redirects Redirect rules; the plugin's service when left out.
     * @param Monitor404Service|null  $monitor   404 log; the plugin's service when left out.
     */
    public function __construct( ?RedirectionService $redirects = null, ?Monitor404Service $monitor = null ) {
        $this->redirects = new RedirectAbilityService( $redirects ?? new RedirectionService() );
        $this->not_found = new NotFoundAbilityService( $monitor ?? new Monitor404Service(), $this->redirects );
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
    public function definitions( JobRegistry $jobs ): array {
        unset( $jobs );

        return array(
            $this->list_redirects(),
            $this->create_redirect(),
            $this->update_redirect(),
            $this->delete_redirects(),
            $this->list_404s(),
            $this->resolve_404(),
        );
    }

    /**
     * `list-redirects`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function list_redirects(): AbilityDefinition {
        $redirects = $this->redirects;

        return ( new AbilityDefinition(
            'statute-seo/list-redirects',
            __( 'List redirects', 'statute-seo' ),
            __( 'Lists the redirect rules of the Statute SEO Redirections module, in their order of priority, with the source path, target URL, HTTP code (301, 302 or 307 redirect, 410 gone, 451 unavailable for legal reasons), status and hit count. Search the source and target, or filter by status or code.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(
                    'search'      => array(
                        'type'        => 'string',
                        'maxLength'   => 200,
                        'description' => __( 'Only rules whose source path or target URL contains this text.', 'statute-seo' ),
                    ),
                    'status'      => array(
                        'type'        => 'string',
                        'enum'        => RedirectAbilityService::STATUSES,
                        'description' => __( 'Only active or only inactive rules. Leave out for both.', 'statute-seo' ),
                    ),
                    'header_code' => array(
                        'type'        => 'integer',
                        'enum'        => RedirectionService::VALID_CODES,
                        'description' => __( 'Only rules with this HTTP code.', 'statute-seo' ),
                    ),
                ) + InputSchemas::paging( 20, __( 'Rules per page.', 'statute-seo' ) ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'redirects', 'total', 'total_pages', 'page', 'per_page' ),
                'properties' => array(
                    'redirects'   => array(
                        'type'  => 'array',
                        'items' => RedirectAbilityService::schema(),
                    ),
                    'total'       => array( 'type' => 'integer' ),
                    'total_pages' => array( 'type' => 'integer' ),
                    'page'        => array( 'type' => 'integer' ),
                    'per_page'    => array( 'type' => 'integer' ),
                ),
            ),
            AbilityDefinition::READ,
            array( SiteWideAccess::class, 'can_manage' ),
            static function ( array $input ) use ( $redirects ): AbilityOutcome {
                return AbilityOutcome::of( $redirects->list( $input ) );
            }
        ) )->for_module( 'redirections' );
    }

    /**
     * `create-redirect`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function create_redirect(): AbilityDefinition {
        $redirects = $this->redirects;

        return ( new AbilityDefinition(
            'statute-seo/create-redirect',
            __( 'Create redirect', 'statute-seo' ),
            __( 'Adds a redirect rule to the Statute SEO Redirections module: visitors to source_url are sent to target_url with the HTTP code, or answered 410 gone or 451 unavailable for legal reasons, which need no target. If a rule for source_url already exists, nothing changes and the answer is that rule with created false; change it with statute-seo/update-redirect.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'source_url' ),
                'properties' => array(
                    'source_url' => array(
                        'type'        => 'string',
                        'minLength'   => 1,
                        'maxLength'   => self::MAX_URL,
                        'pattern'     => '^/',
                        'description' => __( 'Path to redirect from, starting with /, such as /old-page/.', 'statute-seo' ),
                    ),
                ) + self::rule_properties(),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'redirect', 'created' ),
                'properties' => array(
                    'redirect' => RedirectAbilityService::schema(),
                    'created'  => array( 'type' => 'boolean' ),
                ),
            ),
            AbilityDefinition::WRITE,
            array( SiteWideAccess::class, 'can_manage' ),
            static function ( array $input ) use ( $redirects ) {
                $result = $redirects->create( $input );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }

                $outcome = AbilityOutcome::of( $result );

                // A duplicate source writes nothing: the existing rule is answered, and the run is logged as failed.
                return $result['created'] ? $outcome->with_object_ids( array( $result['redirect']['id'] ) ) : $outcome->failed( 'duplicate_source' );
            }
        ) )
            ->for_module( 'redirections' )
            ->with_object_type( 'redirect' )
            ->with_guard( array( self::class, 'target_given' ) );
    }

    /**
     * `update-redirect`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function update_redirect(): AbilityDefinition {
        $redirects = $this->redirects;

        return ( new AbilityDefinition(
            'statute-seo/update-redirect',
            __( 'Update redirect', 'statute-seo' ),
            __( 'Changes some fields of a redirect rule, by the id statute-seo/list-redirects returned. Fields you leave out keep their value. Answers the rule before (previous) and after (current) the change.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'id' ),
                'properties' => array(
                    'id'         => array(
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'description' => __( 'ID of the redirect rule.', 'statute-seo' ),
                    ),
                    'source_url' => array(
                        'type'        => 'string',
                        'minLength'   => 1,
                        'maxLength'   => self::MAX_URL,
                        'pattern'     => '^/',
                        'description' => __( 'New path to redirect from, starting with /.', 'statute-seo' ),
                    ),
                ) + array_map(
                    static function ( array $property ): array {
                        unset( $property['default'] );

                        return $property;
                    },
                    self::rule_properties()
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'previous', 'current' ),
                'properties' => array(
                    'previous' => RedirectAbilityService::schema(),
                    'current'  => RedirectAbilityService::schema(),
                ),
            ),
            AbilityDefinition::WRITE,
            array( SiteWideAccess::class, 'can_manage' ),
            static function ( array $input ) use ( $redirects ) {
                $id     = (int) $input['id'];
                $result = $redirects->update( $id, $input );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }

                return AbilityOutcome::of( $result )->with_object_ids( array( $id ) );
            }
        ) )
            ->for_module( 'redirections' )
            ->with_object_type( 'redirect' )
            ->with_guard(
                static function ( array $input ) use ( $redirects ): ?WP_Error {
                    if ( null === $redirects->get( (int) $input['id'] ) ) {
                        return AbilityError::create( 'not_found' );
                    }
                    if ( array() === array_intersect_key( $input, array_flip( RedirectAbilityService::FIELDS ) ) ) {
                        return AbilityError::create( 'invalid_input', array( 'reason' => __( 'give at least one field to change', 'statute-seo' ) ) );
                    }

                    return null;
                }
            );
    }

    /**
     * `delete-redirects`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function delete_redirects(): AbilityDefinition {
        $redirects = $this->redirects;

        return ( new AbilityDefinition(
            'statute-seo/delete-redirects',
            __( 'Delete redirects', 'statute-seo' ),
            __( 'Deletes up to 100 redirect rules and their hit logs, by the ids statute-seo/list-redirects returned. This cannot be undone: the answer lists each deleted rule as it was, so it can be created again with statute-seo/create-redirect. IDs that match no rule are listed in skipped as not_found.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'ids' ),
                'properties' => array(
                    'ids' => array(
                        'type'        => 'array',
                        'minItems'    => 1,
                        'maxItems'    => self::MAX_DELETE,
                        'uniqueItems' => true,
                        'items'       => array(
                            'type'    => 'integer',
                            'minimum' => 1,
                        ),
                        'description' => __( 'IDs of the redirect rules to delete, at most 100.', 'statute-seo' ),
                    ),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'deleted', 'skipped' ),
                'properties' => array(
                    'deleted' => array(
                        'type'  => 'array',
                        'items' => RedirectAbilityService::schema(),
                    ),
                    'skipped' => SiteHealthAbilities::skipped_schema( 'id', array( 'not_found' ) ),
                ),
            ),
            AbilityDefinition::DESTRUCTIVE,
            array( SiteWideAccess::class, 'can_manage' ),
            static function ( array $input ) use ( $redirects ): AbilityOutcome {
                $result  = $redirects->delete( (array) $input['ids'] );
                $outcome = AbilityOutcome::of( $result )->with_object_ids( array_column( $result['deleted'], 'id' ) );

                return $result['skipped'] ? $outcome->partial() : $outcome;
            }
        ) )
            ->for_module( 'redirections' )
            ->with_object_type( 'redirect' );
    }

    /**
     * `list-404s`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function list_404s(): AbilityDefinition {
        $not_found = $this->not_found;

        return ( new AbilityDefinition(
            'statute-seo/list-404s',
            __( 'List 404s', 'statute-seo' ),
            __( 'Lists the URLs the Statute SEO 404 Monitor logged as not found, most hit first, with their hit count, when they were first and last seen, and whether they are still active, redirected or ignored. Fix one with statute-seo/resolve-404.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(
                    'status'  => array(
                        'type'        => 'string',
                        'enum'        => Monitor404Service::STATUSES,
                        'description' => __( 'Only entries with this status: active (still answering 404), redirected or ignored. Leave out for all.', 'statute-seo' ),
                    ),
                    'search'  => array(
                        'type'        => 'string',
                        'maxLength'   => 200,
                        'description' => __( 'Only entries whose URL contains this text.', 'statute-seo' ),
                    ),
                    'orderby' => array(
                        'type'        => 'string',
                        'enum'        => Monitor404Service::ORDERBY,
                        'default'     => 'hits',
                        'description' => __( 'Sort by: hits (the default), uri, status, created_at (first seen) or updated_at (last seen).', 'statute-seo' ),
                    ),
                    'order'   => array(
                        'type'        => 'string',
                        'enum'        => array( 'asc', 'desc' ),
                        'default'     => 'desc',
                        'description' => __( 'Sort order, desc by default.', 'statute-seo' ),
                    ),
                ) + InputSchemas::paging( 20, __( 'Entries per page.', 'statute-seo' ) ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'entries', 'total', 'total_pages', 'page', 'per_page' ),
                'properties' => array(
                    'entries'     => array(
                        'type'  => 'array',
                        'items' => NotFoundAbilityService::schema(),
                    ),
                    'total'       => array( 'type' => 'integer' ),
                    'total_pages' => array( 'type' => 'integer' ),
                    'page'        => array( 'type' => 'integer' ),
                    'per_page'    => array( 'type' => 'integer' ),
                ),
            ),
            AbilityDefinition::READ,
            array( Monitor404Access::class, 'can_view' ),
            static function ( array $input ) use ( $not_found ): AbilityOutcome {
                return AbilityOutcome::of( $not_found->list( $input ) );
            }
        ) )->for_module( '404-monitor' );
    }

    /**
     * `resolve-404`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function resolve_404(): AbilityDefinition {
        $not_found = $this->not_found;

        return ( new AbilityDefinition(
            'statute-seo/resolve-404',
            __( 'Resolve 404', 'statute-seo' ),
            __( 'Resolves an entry of the 404 log, by the id statute-seo/list-404s returned. action redirect adds a redirect rule from its URL to target_url (301 permanent by default, or 302 temporary) and marks it redirected; it needs the Redirections module on, and fails when a rule for that URL already exists. action ignore stops listing the entry as active; ignoring a redirected entry also stops its monitor redirect. Answers the entry after the change and, for a redirect, the new rule.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'id', 'action' ),
                'properties' => array(
                    'id'            => array(
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'description' => __( 'ID of the 404 log entry.', 'statute-seo' ),
                    ),
                    'action'        => array(
                        'type'        => 'string',
                        'enum'        => self::RESOLVE_ACTIONS,
                        'description' => __( 'redirect to send visitors to target_url, or ignore.', 'statute-seo' ),
                    ),
                    'target_url'    => array(
                        'type'        => 'string',
                        'maxLength'   => self::MAX_URL,
                        'description' => __( 'Where to redirect, an absolute URL or a path starting with /. Required for redirect.', 'statute-seo' ),
                    ),
                    'redirect_type' => array(
                        'type'        => 'integer',
                        'enum'        => Monitor404Service::REDIRECT_TYPES,
                        'default'     => 301,
                        'description' => __( '301 permanent (the default) or 302 temporary.', 'statute-seo' ),
                    ),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'entry', 'redirect' ),
                'properties' => array(
                    'entry'    => NotFoundAbilityService::schema(),
                    'redirect' => array(
                        'anyOf' => array(
                            RedirectAbilityService::schema(),
                            array( 'type' => 'null' ),
                        ),
                    ),
                ),
            ),
            AbilityDefinition::WRITE,
            static function ( array $input ): bool {
                if ( 'ignore' === ( $input['action'] ?? '' ) ) {
                    return Monitor404Access::can_write_entries( array( $input['id'] ?? 0 ) );
                }

                // Redirect, or an action this check does not know: the redirect permission, as the bulk route.
                return Monitor404Access::can_redirect();
            },
            static function ( array $input ) use ( $not_found ) {
                $result = $not_found->resolve( $input );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }

                $outcome = AbilityOutcome::of( $result );
                if ( 'redirect' !== $input['action'] ) {
                    return $outcome->with_object_ids( array( $result['entry']['id'] ) );
                }

                // A redirect logs the rule it created, which is what an undo would remove.
                return $outcome->with_object_type( 'redirect' )->with_object_ids( null === $result['redirect'] ? array() : array( $result['redirect']['id'] ) );
            }
        ) )
            ->for_module( '404-monitor' )
            ->with_object_type( '404_entry' )
            ->with_guard(
                static function ( array $input ) use ( $not_found ): ?WP_Error {
                    if ( ! in_array( $input['action'] ?? '', self::RESOLVE_ACTIONS, true ) ) {
                        return AbilityError::create( 'invalid_input', array( 'reason' => __( 'action must be redirect or ignore', 'statute-seo' ) ) );
                    }
                    if ( ! $not_found->exists( (int) $input['id'] ) ) {
                        return AbilityError::create( 'not_found' );
                    }
                    if ( 'redirect' !== $input['action'] ) {
                        return null;
                    }
                    if ( ! ModuleRegistry::is_enabled( 'redirections' ) ) {
                        return AbilityError::create( 'module_inactive' );
                    }

                    return self::target_given( $input );
                }
            );
    }

    /**
     * Guard: a rule that redirects has a target URL.
     *
     * Codes that do not redirect, 410 and 451, answer the visitor directly
     * and need none; the codes come from the redirect service. A URL that
     * sanitizes to nothing, such as one with a refused protocol, counts as
     * missing.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input: target_url and header_code or redirect_type.
     *
     * @return WP_Error|null `invalid_input` with the reason, or null to go on.
     */
    public static function target_given( array $input ): ?WP_Error {
        $code = (int) ( $input['header_code'] ?? $input['redirect_type'] ?? 301 );
        if ( ! in_array( $code, RedirectionService::REDIRECT_CODES, true ) || '' !== esc_url_raw( (string) ( $input['target_url'] ?? '' ) ) ) {
            return null;
        }

        return AbilityError::create( 'invalid_input', array( 'reason' => __( 'target_url is required to redirect, as an absolute URL or a path starting with /', 'statute-seo' ) ) );
    }

    /**
     * Input properties of the target, code and status of a rule.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> Property schemas by name.
     */
    private static function rule_properties(): array {
        return array(
            'target_url'  => array(
                'type'        => 'string',
                'maxLength'   => self::MAX_URL,
                'description' => __( 'Where to send visitors, an absolute URL or a path starting with /. Required unless header_code is 410 or 451.', 'statute-seo' ),
            ),
            'header_code' => array(
                'type'        => 'integer',
                'enum'        => RedirectionService::VALID_CODES,
                'default'     => 301,
                'description' => __( 'HTTP code: 301 permanent (the default), 302 or 307 temporary, 410 gone or 451 unavailable for legal reasons.', 'statute-seo' ),
            ),
            'status'      => array(
                'type'        => 'string',
                'enum'        => RedirectAbilityService::STATUSES,
                'default'     => 'active',
                'description' => __( 'active (the default) to apply the rule, or inactive to keep it switched off.', 'statute-seo' ),
            ),
        );
    }
}
