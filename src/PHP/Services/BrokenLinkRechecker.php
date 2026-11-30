<?php
/**
 * Rechecks several broken links.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Rechecks broken links one by one, as the editor's Recheck button does for
 * one link, skipping the links the current user may not recheck.
 *
 * Used by the broken links recheck ability.
 *
 * @since 1.0.0
 */
class BrokenLinkRechecker {

    /**
     * Broken link service.
     *
     * @since 1.0.0
     *
     * @var BrokenLinkService
     */
    private BrokenLinkService $service;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param BrokenLinkService $service Broken link service.
     */
    public function __construct( BrokenLinkService $service ) {
        $this->service = $service;
    }

    /**
     * Recheck links now, without the URL cache.
     *
     * A link that is no longer broken is removed from the list. A link that
     * does not exist, or whose post the user may not edit, is skipped as
     * `not_found` either way, so the answer never tells which links exist.
     *
     * @since 1.0.0
     *
     * @param int[] $link_ids Broken link row IDs.
     *
     * @return array{rechecked: array<int, array{link_id: int, post_id: int, url: string, status_code: int|null, error_message: string|null, resolved: bool}>, skipped: array<int, array{link_id: int, reason: string}>} Rechecked links and skipped ones.
     */
    public function recheck( array $link_ids ): array {
        $result = array(
            'rechecked' => array(),
            'skipped'   => array(),
        );
        foreach ( array_values( array_unique( array_map( 'intval', $link_ids ) ) ) as $link_id ) {
            $checked = SiteHealthAccess::can_recheck_link( $link_id ) ? $this->service->recheck_link( $link_id ) : null;
            if ( null === $checked ) {
                $result['skipped'][] = array(
                    'link_id' => $link_id,
                    'reason'  => 'not_found',
                );
                continue;
            }

            $result['rechecked'][] = array(
                'link_id'       => $checked['link_id'],
                'post_id'       => $checked['post_id'],
                'url'           => $checked['url'],
                'status_code'   => null === $checked['status_code'] ? null : (int) $checked['status_code'],
                'error_message' => $checked['error_message'],
                'resolved'      => $checked['resolved'],
            );
        }

        return $result;
    }
}
