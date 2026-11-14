<?php
/**
 * Fake admin screen for the writing tests.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

/**
 * The bit of WP_Screen the loader reads.
 *
 * @since 1.0.0
 */
class FakeScreen {

    /**
     * Whether the screen is the block editor.
     *
     * @var bool
     */
    private bool $block;

    /**
     * Constructor.
     *
     * @param bool $block Whether the screen is the block editor.
     */
    public function __construct( bool $block ) {
        $this->block = $block;
    }

    /**
     * Whether the screen is the block editor.
     *
     * @return bool
     */
    public function is_block_editor(): bool {
        return $this->block;
    }
}
