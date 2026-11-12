<?php
/**
 * In-memory user meta for tests.
 *
 * @package StatuteSeo\Tests\Services\KeywordResearch
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\KeywordResearch;

use Brain\Monkey\Functions;

/**
 * Stubs get_user_meta() and update_user_meta() so meta lives in `$user_meta`.
 *
 * @since 1.0.0
 */
trait StubsUserMeta {

    /**
     * Meta values keyed by user ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $user_meta = array();

    /**
     * Install the user meta stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function stub_user_meta(): void {
        $this->user_meta = array();

        Functions\when( 'get_user_meta' )->alias(
            function ( $user_id, $key ) {
                return $this->user_meta[ $user_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_user_meta' )->alias(
            function ( $user_id, $key, $value ) {
                $this->user_meta[ $user_id ][ $key ] = $value;
                return true;
            }
        );
    }
}
