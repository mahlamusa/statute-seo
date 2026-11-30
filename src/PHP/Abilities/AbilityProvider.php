<?php
/**
 * Contract of the classes that describe Statute SEO abilities.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use StatuteSeo\Abilities\Support\JobRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * A class in `src/PHP/Abilities/Definitions/` that returns ability definitions.
 *
 * {@see AbilityRegistrar} finds every class in that folder that implements
 * this interface and builds it without constructor arguments, so a provider
 * builds the services its callbacks call itself. Adding abilities means
 * adding a provider file there; no shared file changes.
 *
 * @since 1.0.0
 */
interface AbilityProvider {

    /**
     * The abilities this provider describes.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry shared by the start abilities and `get-job-status`.
     *
     * @return AbilityDefinition[] Definitions.
     */
    public function definitions( JobRegistry $jobs ): array;
}
