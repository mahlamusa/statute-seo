<?php
/**
 * What the redirect abilities do.
 *
 * @package StatuteSeo\Abilities\Redirects
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Redirects;

use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Services\RedirectionService;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, creates, updates and deletes redirect rules for the redirect
 * abilities through {@see RedirectionService}, the service the Redirections
 * screen uses, and shapes the rows for agents.
 *
 * Callers have already checked permission and, for an update, that the
 * rule exists.
 *
 * @since 1.0.0
 */
class RedirectAbilityService {

    /**
     * Statuses a rule can have.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const STATUSES = array( 'active', 'inactive' );

    /**
     * Fields an agent may set on a rule.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const FIELDS = array( 'source_url', 'target_url', 'header_code', 'status' );

    /**
     * Redirect rules.
     *
     * @since 1.0.0
     *
     * @var RedirectionService
     */
    private RedirectionService $redirects;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param RedirectionService $redirects Redirect rules.
     */
    public function __construct( RedirectionService $redirects ) {
        $this->redirects = $redirects;
    }

    /**
     * One page of the rules that match the filters.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input: page, per_page, search, status and header_code.
     *
     * @return array<string, mixed> Output of the list ability.
     */
    public function list( array $input ): array {
        $filters = array_filter(
            array(
                'search'      => (string) ( $input['search'] ?? '' ),
                'status'      => (string) ( $input['status'] ?? '' ),
                'header_code' => (int) ( $input['header_code'] ?? 0 ),
            )
        );

        $result = $this->redirects->list( $filters, (int) ( $input['page'] ?? 1 ), (int) ( $input['per_page'] ?? 20 ) );

        return array(
            'redirects'   => array_map( array( self::class, 'shape' ), $result['rows'] ),
            'total'       => $result['total'],
            'total_pages' => (int) ceil( $result['total'] / $result['per_page'] ),
            'page'        => $result['page'],
            'per_page'    => $result['per_page'],
        );
    }

    /**
     * One rule.
     *
     * @since 1.0.0
     *
     * @param int $id Rule ID.
     *
     * @return array<string, mixed>|null Shaped rule, or null when there is none.
     */
    public function get( int $id ): ?array {
        $row = $this->redirects->get( $id );

        return null === $row ? null : self::shape( $row );
    }

    /**
     * Create a rule, or answer the rule that already has the source URL.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input: source_url, target_url, header_code and status.
     *
     * @return array{redirect: array<string, mixed>, created: bool}|WP_Error The rule and whether it is new, or the error.
     */
    public function create( array $input ) {
        $data = array_intersect_key( $input, array_flip( self::FIELDS ) ) + array(
            'header_code' => 301,
            'status'      => 'active',
        );

        $id = $this->redirects->create( $data );
        if ( is_wp_error( $id ) ) {
            $existing = 'duplicate_source' === $id->get_error_code() ? $this->redirects->get_by_source( (string) $data['source_url'] ) : null;
            if ( null === $existing ) {
                return self::ability_error( $id );
            }

            return array(
                'redirect' => self::shape( $existing ),
                'created'  => false,
            );
        }

        $row = $this->redirects->get( $id );
        if ( null === $row ) {
            return new WP_Error( 'db_error', __( 'Could not insert redirect.', 'statute-seo' ), array( 'status' => 500 ) );
        }

        return array(
            'redirect' => self::shape( $row ),
            'created'  => true,
        );
    }

    /**
     * Change some fields of a rule.
     *
     * A rule deleted while the call runs answers `not_found`.
     *
     * @since 1.0.0
     *
     * @param int                  $id    Rule ID; the rule exists.
     * @param array<string, mixed> $input Ability input; only the keys in {@see self::FIELDS} change.
     *
     * @return array{previous: array<string, mixed>, current: array<string, mixed>}|WP_Error The rule before and after, or the error.
     */
    public function update( int $id, array $input ) {
        $previous = $this->get( $id );
        $result   = $this->redirects->update( $id, array_intersect_key( $input, array_flip( self::FIELDS ) ) );
        if ( is_wp_error( $result ) ) {
            return self::ability_error( $result );
        }

        $current = $this->get( $id );
        if ( null === $previous || null === $current ) {
            return AbilityError::create( 'not_found' );
        }

        return array(
            'previous' => $previous,
            'current'  => $current,
        );
    }

    /**
     * Delete rules and their hit logs.
     *
     * @since 1.0.0
     *
     * @param int[] $ids Rule IDs.
     *
     * @return array{deleted: array<int, array<string, mixed>>, skipped: array<int, array{id: int, reason: string}>} The rules as they were, and the IDs that match no rule.
     */
    public function delete( array $ids ): array {
        $deleted = array_map( array( self::class, 'shape' ), $this->redirects->get_many( $ids ) );
        $found   = array_column( $deleted, 'id' );
        $skipped = array();
        foreach ( array_diff( array_map( 'intval', $ids ), $found ) as $id ) {
            $skipped[] = array(
                'id'     => $id,
                'reason' => 'not_found',
            );
        }

        if ( $found ) {
            $this->redirects->bulk_action( 'delete', $found );
        }

        return array(
            'deleted' => $deleted,
            'skipped' => $skipped,
        );
    }

    /**
     * A rule as the abilities answer it, with typed columns.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Row of the redirections table.
     *
     * @return array<string, mixed> Rule.
     */
    public static function shape( array $row ): array {
        return array(
            'id'            => (int) $row['id'],
            'source_url'    => (string) $row['source_url'],
            'target_url'    => (string) ( $row['target_url'] ?? '' ),
            'header_code'   => (int) $row['header_code'],
            'status'        => (string) $row['status'],
            'is_regex'      => ! empty( $row['is_regex'] ),
            'hits'          => (int) ( $row['hits'] ?? 0 ),
            'last_accessed' => isset( $row['last_accessed'] ) ? (string) $row['last_accessed'] : null,
            'created_at'    => (string) ( $row['created_at'] ?? '' ),
            'updated_at'    => (string) ( $row['updated_at'] ?? '' ),
        );
    }

    /**
     * Output schema of a rule.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> JSON Schema.
     */
    public static function schema(): array {
        return array(
            'type'       => 'object',
            'required'   => array( 'id', 'source_url', 'target_url', 'header_code', 'status' ),
            'properties' => array(
                'id'            => array( 'type' => 'integer' ),
                'source_url'    => array( 'type' => 'string' ),
                'target_url'    => array( 'type' => 'string' ),
                'header_code'   => array( 'type' => 'integer' ),
                'status'        => array( 'type' => 'string' ),
                'is_regex'      => array( 'type' => 'boolean' ),
                'hits'          => array( 'type' => 'integer' ),
                'last_accessed' => array( 'type' => array( 'string', 'null' ) ),
                'created_at'    => array( 'type' => 'string' ),
                'updated_at'    => array( 'type' => 'string' ),
            ),
        );
    }

    /**
     * The ability error of a redirect service error.
     *
     * Refused input (HTTP 400, or a source URL another rule has) becomes
     * `invalid_input` with the service message as the reason, a missing
     * item `not_found` and Redirections switched off `module_inactive`.
     * Other errors, such as a database failure, are returned as they are.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error of {@see RedirectionService} or of the 404 monitor service.
     *
     * @return WP_Error Ability error.
     */
    public static function ability_error( WP_Error $error ): WP_Error {
        $code = $error->get_error_code();
        $data = $error->get_error_data();
        if ( 'not_found' === $code ) {
            return AbilityError::create( 'not_found' );
        }
        if ( 'module_disabled' === $code ) {
            return AbilityError::create( 'module_inactive' );
        }
        if ( 'duplicate_source' === $code || ( is_array( $data ) && 400 === ( $data['status'] ?? null ) ) ) {
            return AbilityError::create( 'invalid_input', array( 'reason' => $error->get_error_message() ) );
        }

        return $error;
    }
}
