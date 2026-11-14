<?php
/**
 * A stand-in for the parts of Elementor the Content AI controls use.
 *
 * Loaded only by tests that run in their own process, since a defined
 * Elementor class and version would make every later test see Elementor.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace Elementor;

if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
    define( 'ELEMENTOR_VERSION', '4.4.0' );
}

/**
 * The control types and tabs, as Elementor names them.
 *
 * @since 1.0.0
 */
class Controls_Manager {

    /**
     * Button control type.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const BUTTON = 'button';

    /**
     * Settings tab.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const TAB_SETTINGS = 'settings';
}
