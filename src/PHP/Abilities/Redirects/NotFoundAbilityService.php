<?php
/**
 * What the 404 abilities do.
 *
 * @package StatuteSeo\Abilities\Redirects
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Redirects;

use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Services\Monitor404Service;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the 404 log and resolves its entries for the 404 abilities through
 * {@see Monitor404Service}, the service the 404 Monitor screen uses, and
 * shapes the entries for agents.
 *
 * Callers have already checked permission, that the entry exists and, to
 * redirect, that the Redirections module is on.
 *
 * @since 1.0.0
 */
class NotFoundAbilityService {

    /**
     * 404 log.
     *
     * @since 1.0.0
     *
     * @var Monitor404Service
     */
    private Monitor404Service $monitor;

    /**
     * Redirect rules.
     *
     * @since 1.0.0
     *
     * @var RedirectAbilityService
     */
    private RedirectAbilityService $redirects;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param Monitor404Service      $monitor   404 log.
     * @param RedirectAbilityService $redirects Redirect rules.
     */
    public function __construct( Monitor404Service $monitor, RedirectAbilityService $redirects ) {
        $this->monitor   = $monitor;
        $this->redirects = $redirects;
    }

    /**
     * One page of the log.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input: status, search, orderby, order, page and per_page.
     *
     * @return array<string, mixed> Output of the list ability.
     */
    public function list( array $input ): array {
        $page = $this->monitor->logs(
            (string) ( $input['status'] ?? '' ),
            sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
            (int) ( $input['page'] ?? 1 ),
            (int) ( $input['per_page'] ?? 20 ),
            (string) ( $input['orderby'] ?? 'hits' ),
            (string) ( $input['order'] ?? 'desc' )
        );

        $page['entries'] = array_map( array( self::class, 'shape' ), $page['logs'] );
        unset( $page['logs'] );

        return $page;
    }

    /**
     * Whether a log entry exists.
     *
     * @since 1.0.0
     *
     * @param int $id Log entry ID.
     *
     * @return bool True when it exists.
     */
    public function exists( int $id ): bool {
        return null !== $this->monitor->find( $id );
    }

    /**
     * Redirect a log entry with a new redirect rule, or ignore it.
     *
     * Redirecting promotes the entry to a rule of the Redirections module,
     * as the monitor's promote action does, and marks it redirected. An
     * entry deleted while the call runs answers `not_found`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input: id, action, target_url and redirect_type.
     *
     * @return array{entry: array<string, mixed>, redirect: array<string, mixed>|null}|WP_Error The entry after the change and the new rule, or the error.
     */
    public function resolve( array $input ) {
        $id       = (int) $input['id'];
        $redirect = null;

        if ( 'redirect' === $input['action'] ) {
            $redirect_id = $this->monitor->promote( $id, esc_url_raw( (string) ( $input['target_url'] ?? '' ) ), (int) ( $input['redirect_type'] ?? 301 ) );
            if ( is_wp_error( $redirect_id ) ) {
                return RedirectAbilityService::ability_error( $redirect_id );
            }
            $redirect = $this->redirects->get( $redirect_id );
        } else {
            $this->monitor->ignore( $id );
        }

        $entry = $this->monitor->find( $id );
        if ( null === $entry ) {
            return AbilityError::create( 'not_found' );
        }

        return array(
            'entry'    => self::shape( $entry ),
            'redirect' => $redirect,
        );
    }

    /**
     * A log entry as the abilities answer it, with typed columns.
     *
     * The referrer and user agent are left out: they are text any visitor
     * can send.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Row of the 404 logs table.
     *
     * @return array<string, mixed> Entry.
     */
    public static function shape( array $row ): array {
        return array(
            'id'            => (int) $row['id'],
            'uri'           => (string) $row['uri'],
            'hits'          => (int) $row['hits'],
            'status'        => (string) $row['status'],
            'redirect_to'   => isset( $row['redirect_to'] ) && '' !== $row['redirect_to'] ? (string) $row['redirect_to'] : null,
            'redirect_type' => isset( $row['redirect_type'] ) ? (int) $row['redirect_type'] : null,
            'first_seen'    => (string) $row['created_at'],
            'last_seen'     => (string) $row['updated_at'],
        );
    }

    /**
     * Output schema of a log entry.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> JSON Schema.
     */
    public static function schema(): array {
        return array(
            'type'       => 'object',
            'required'   => array( 'id', 'uri', 'hits', 'status', 'redirect_to', 'redirect_type' ),
            'properties' => array(
                'id'            => array( 'type' => 'integer' ),
                'uri'           => array( 'type' => 'string' ),
                'hits'          => array( 'type' => 'integer' ),
                'status'        => array( 'type' => 'string' ),
                'redirect_to'   => array( 'type' => array( 'string', 'null' ) ),
                'redirect_type' => array( 'type' => array( 'integer', 'null' ) ),
                'first_seen'    => array( 'type' => 'string' ),
                'last_seen'     => array( 'type' => 'string' ),
            ),
        );
    }
}
